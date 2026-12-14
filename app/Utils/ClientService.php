<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

/**
 * Logique métier des clients : validation, inscription, authentification.
 * Aucune dépendance au web : testable seule.
 */
class ClientService
{
    /** Statuts de commande : « payé » = validée ou livrée, « livré » = livrée */
    private const STATUTS_NON_PAYES = ['draft', 'cancelled'];
    private const STATUTS_LIVRES = ['delivered'];

    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @param array<string,mixed> $data nom, email, telephone, adresse, mot_de_passe, confirmation
     * @return array<string,string> Erreurs par champ (vide si tout est valide)
     */
    public function validerInscription(array $data): array
    {
        $errors = [];

        $nom = trim((string) ($data['nom'] ?? ''));
        if ($nom === '' || mb_strlen($nom) > 100) {
            $errors['nom'] = 'Le nom est obligatoire (100 caractères maximum).';
        }

        $email = trim((string) ($data['email'] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Adresse e-mail invalide.';
        } elseif ($this->emailExiste($email)) {
            $errors['email'] = 'Cette adresse e-mail est déjà utilisée.';
        }

        $telephone = trim((string) ($data['telephone'] ?? ''));
        if ($telephone !== '' && preg_match('/^[0-9+\s().-]{6,20}$/', $telephone) !== 1) {
            $errors['telephone'] = 'Numéro de téléphone invalide.';
        }

        $adresse = trim((string) ($data['adresse'] ?? ''));

        if (mb_strlen($adresse) > 255) {
            $errors['adresse'] = "L'adresse ne doit pas dépasser 255 caractères.";
        }

        $mdp = (string) ($data['mot_de_passe'] ?? '');
        if (strlen($mdp) < 8) {
            $errors['mot_de_passe'] = 'Le mot de passe doit contenir au moins 8 caractères.';
        } elseif ($mdp !== (string) ($data['confirmation'] ?? '')) {
            $errors['confirmation'] = 'Les mots de passe ne correspondent pas.';
        }

        return $errors;
    }

    public function emailExiste(string $email): bool
    {
        return (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM clients WHERE email = ?',
            [strtolower(trim($email))]
        ) > 0;
    }

    /**
     * Crée un client (rôle "client") et retourne son id.
     * Valider avant avec validerInscription().
     *
     * @param array<string,mixed> $data
     */
    public function inscrire(array $data): int
    {
        $id = $this->db->insert('clients', [
            'nom' => trim((string) $data['nom']),
            'email' => strtolower(trim((string) $data['email'])),
            'telephone' => trim((string) ($data['telephone'] ?? '')),
            'adresse' => trim((string) ($data['adresse'] ?? '')),
            'mot_de_passe_hash' => password_hash((string) $data['mot_de_passe'], PASSWORD_DEFAULT),
            'role' => 'client',
            'email_verified_at' => null,
        ]);

        return (int) $id;
    }

    /**
     * Id du compte (hors corbeille) qui porte cette adresse, ou null. Sert au journal des connexions échouées.
     */
    public function idParEmail(string $email): ?int
    {
        $id = $this->db->fetchField(
            'SELECT id FROM clients WHERE email = ? AND deleted_at IS NULL',
            [strtolower(trim($email))]
        );

        return $id === null || $id === false ? null : (int) $id;
    }

    /**
     * Vérifie l'e-mail et le mot de passe. Retourne le client ou null.
     *
     * @return array<string,mixed>|null id, nom, email, role
     */
    public function authentifier(string $email, string $motDePasse): ?array
    {
        $client = $this->db->fetchRow(
            'SELECT id, nom, email, role, mot_de_passe_hash, email_verified_at
            FROM clients
            WHERE email = ? AND deleted_at IS NULL',
            [strtolower(trim($email))]
        );

        // Hash factice : même durée de calcul que l'e-mail existe ou non
        $hash = $client !== null
            ? (string) $client['mot_de_passe_hash']
            : '$2y$10$usesomesillystringforsalt.abcdefghijklmnopqrstuvwxyz012';

        if (!password_verify($motDePasse, $hash) || $client === null) {
            return null;
        }

        return [
            'id' => (int) $client['id'],
            'nom' => (string) $client['nom'],
            'email' => (string) $client['email'],
            'role' => (string) $client['role'],
            'email_verified_at' => $client['email_verified_at'],
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function trouver(int $id): ?array
    {
        $client = $this->db->fetchRow(
            'SELECT id, nom, email, telephone, adresse, role, email_secours, photo, mode_paiement_prefere_id
             FROM clients WHERE id = ? AND deleted_at IS NULL',
            [$id]
        );

        return $client === null ? null : [
            'id' => (int) $client['id'],
            'nom' => (string) $client['nom'],
            'email' => (string) $client['email'],
            'telephone' => (string) $client['telephone'],
            'adresse' => (string) $client['adresse'],
            'role' => (string) $client['role'],
            'email_secours' => (string) $client['email_secours'],
            'photo' => (string) $client['photo'],
            'mode_paiement_prefere_id' => $client['mode_paiement_prefere_id'] === null ? null : (int) $client['mode_paiement_prefere_id'],
        ];
    }
    // -----------------------------------------------------------------
    // Page « Mon compte » du client
    // -----------------------------------------------------------------

    /** Modes de paiement proposés, dans l'ordre d'affichage. Aucun numéro de carte ni code PIN n'est jamais demandé. */
    public const MODES_PROPOSES = ['MVola', 'Orange Money', 'Airtel Money', 'Espèces à la livraison'];
    public const PHOTO_TAILLE_MAX = 2097152; // 2 Mo
    private const PHOTO_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /**
     * Valide le formulaire « Mes informations ».
     * Le mot de passe actuel est exigé si l'e-mail ou l'e-mail de secours change.
     *
     * @param array<string,mixed> $data nom, telephone, adresse, email, email_secours, mot_de_passe_actuel
     * @return array<string,string>
     */
    public function validerProfil(int $id, array $data): array
    {
        $errors = [];

        $nom = trim((string) ($data['nom'] ?? ''));
        if ($nom === '' || mb_strlen($nom) > 100) {
            $errors['nom'] = 'Le nom est obligatoire (100 caractères maximum).';
        }

        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Adresse e-mail invalide.';
        } elseif ($this->emailPrisParAutre($email, $id)) {
            $errors['email'] = 'Cette adresse e-mail est déjà utilisée.';
        }

        if (!isset($errors['email']) && $email !== self::SUPER_ADMIN_EMAIL && $this->estSuperAdmin($id)) {
            $errors['email'] = "L'adresse de l'administrateur principal ne peut pas être changée.";
        }

        $secours = strtolower(trim((string) ($data['email_secours'] ?? '')));
        if ($secours !== '') {
            if (filter_var($secours, FILTER_VALIDATE_EMAIL) === false) {
                $errors['email_secours'] = 'Adresse e-mail de secours invalide.';
            } elseif ($secours === $email) {
                $errors['email_secours'] = "L'e-mail de secours doit être différent de l'e-mail principal.";
            }
        }

        $telephone = trim((string) ($data['telephone'] ?? ''));
        if ($telephone !== '' && preg_match('/^[0-9+\\s().-]{6,20}$/', $telephone) !== 1) {
            $errors['telephone'] = 'Numéro de téléphone invalide.';
        }

        if (mb_strlen(trim((string) ($data['adresse'] ?? ''))) > 255) {
            $errors['adresse'] = "L'adresse ne doit pas dépasser 255 caractères.";
        }

        $actuel = $this->db->fetchRow(
            'SELECT email, email_secours, mot_de_passe_hash FROM clients WHERE id = ?',
            [$id]
        );
        if ($actuel !== null && !isset($errors['email']) && !isset($errors['email_secours'])) {
            $change = $email !== strtolower((string) $actuel['email'])
                || $secours !== strtolower(trim((string) ($actuel['email_secours'] ?? '')));
            if ($change) {
                $mdp = (string) ($data['mot_de_passe_actuel'] ?? '');
                if ($mdp === '') {
                    $errors['mot_de_passe_actuel'] = "Saisissez votre mot de passe actuel pour changer d'e-mail.";
                } elseif (!password_verify($mdp, (string) $actuel['mot_de_passe_hash'])) {
                    $errors['mot_de_passe_actuel'] = 'Mot de passe actuel incorrect.';
                }
            }
        }

        return $errors;
    }

    /**
     * Seules ces colonnes sont modifiables (jamais le rôle). Données déjà validées.
     *
     * @param array<string,mixed> $data
     * @return string|null La nouvelle adresse à confirmer si l'e-mail a changé, sinon null
     */
    public function modifierProfil(int $id, array $data): ?string
    {
        $secours = strtolower(trim((string) ($data['email_secours'] ?? '')));
        $nouveau = strtolower(trim((string) $data['email']));
        $actuel = strtolower((string) $this->db->fetchField('SELECT email FROM clients WHERE id = ?', [$id]));

        $colonnes = [
            'nom' => trim((string) $data['nom']),
            'telephone' => trim((string) ($data['telephone'] ?? '')),
            'adresse' => trim((string) ($data['adresse'] ?? '')),
            'email_secours' => $secours === '' ? null : $secours,
        ];

        // L'adresse en usage ne change qu'après confirmation du lien envoyé à la nouvelle :
        // en attendant, la nouvelle est seulement notée dans email_en_attente.
        $enAttente = null;
        if ($nouveau !== $actuel) {
            $enAttente = $nouveau;
            $colonnes['email_en_attente'] = $enAttente;
        }

        $this->db->update('clients', $colonnes, 'id = ?', [$id]);

        return $enAttente;
    }

    /**
     * @param array<string,mixed> $data ancien_mot_de_passe, nouveau_mot_de_passe, confirmation
     * @return array<string,string>
     */
    public function validerChangementMotDePasse(int $id, array $data): array
    {
        $errors = [];
        $hash = (string) $this->db->fetchField('SELECT mot_de_passe_hash FROM clients WHERE id = ?', [$id]);

        $ancien = (string) ($data['ancien_mot_de_passe'] ?? '');
        if ($ancien === '') {
            $errors['ancien_mot_de_passe'] = 'Saisissez votre mot de passe actuel.';
        } elseif (!password_verify($ancien, $hash)) {
            $errors['ancien_mot_de_passe'] = 'Mot de passe actuel incorrect.';
        }

        $nouveau = (string) ($data['nouveau_mot_de_passe'] ?? '');
        if (strlen($nouveau) < 8) {
            $errors['nouveau_mot_de_passe'] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        } elseif ($nouveau === $ancien) {
            $errors['nouveau_mot_de_passe'] = "Le nouveau mot de passe doit être différent de l'ancien.";
        } elseif ($nouveau !== (string) ($data['confirmation'] ?? '')) {
            $errors['confirmation'] = 'Les mots de passe ne correspondent pas.';
        }

        return $errors;
    }

    public function changerMotDePasse(int $id, string $nouveau): void
    {
        $this->db->update('clients', ['mot_de_passe_hash' => password_hash($nouveau, PASSWORD_DEFAULT)], 'id = ?', [$id]);
    }

    /**
     * Contrôle une photo envoyée (entrée de $_FILES) : JPG, PNG ou WebP, 2 Mo maximum.
     * Le type est lu dans le contenu du fichier, pas dans son nom.
     *
     * @param array<string,mixed> $fichier
     * @return string|null Message d'erreur, ou null si la photo est valide
     */
    public function validerPhoto(array $fichier): ?string
    {
        $code = (int) ($fichier['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            return 'La photo dépasse 2 Mo.';
        }
        if ($code !== UPLOAD_ERR_OK) {
            return "L'envoi de la photo a échoué. Réessayez.";
        }

        $tmp = (string) ($fichier['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp)) {
            return "L'envoi de la photo a échoué. Réessayez.";
        }
        if (filesize($tmp) > self::PHOTO_TAILLE_MAX) {
            return 'La photo dépasse 2 Mo.';
        }
        if ($this->typePhoto($tmp) === null) {
            return 'Format non accepté : choisissez une image JPG, PNG ou WebP.';
        }

        return null;
    }

    /**
     * Range une photo déjà validée sous un nom aléatoire, supprime l'ancienne et retourne le nom du fichier.
     *
     * @param array<string,mixed> $fichier
     */
    public function enregistrerPhoto(int $id, array $fichier, string $dossier): string
    {
        $tmp = (string) $fichier['tmp_name'];
        $extension = self::PHOTO_TYPES[(string) $this->typePhoto($tmp)];

        if (!is_dir($dossier)) {
            mkdir($dossier, 0775, true);
        }
        $nom = bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file($tmp, rtrim($dossier, '/\\') . DIRECTORY_SEPARATOR . $nom)) {
            throw new \RuntimeException("Impossible d'enregistrer la photo.");
        }

        $ancienne = (string) $this->db->fetchField('SELECT photo FROM clients WHERE id = ?', [$id]);
        if (preg_match('/^[a-f0-9]{32}\\.(jpg|png|webp)$/', $ancienne) === 1) {
            @unlink(rtrim($dossier, '/\\') . DIRECTORY_SEPARATOR . $ancienne);
        }
        $this->db->update('clients', ['photo' => $nom], 'id = ?', [$id]);

        return $nom;
    }

    private function typePhoto(string $chemin): ?string
    {
        $info = @getimagesize($chemin);
        $mime = $info === false ? '' : (string) ($info['mime'] ?? '');

        return isset(self::PHOTO_TYPES[$mime]) ? $mime : null;
    }

    /**
     * Les quatre modes de paiement proposés, avec leur id.
     *
     * @return array<int,array{id:int,libelle:string}>
     */
    public function modesPaiementProposes(): array
    {
        $rows = $this->db->fetchAll(
            'SELECT id, libelle FROM modes_paiement WHERE libelle IN (' . implode(',', array_fill(0, count(self::MODES_PROPOSES), '?')) . ')',
            self::MODES_PROPOSES
        );
        usort($rows, static function ($a, $b) {
            return array_search($a['libelle'], self::MODES_PROPOSES, true) <=> array_search($b['libelle'], self::MODES_PROPOSES, true);
        });

        return array_map(static function ($r) {
            return ['id' => (int) $r['id'], 'libelle' => (string) $r['libelle']];
        }, $rows);
    }

    /** Retourne false si le mode n'est pas dans la liste proposée. */
    public function definirModePaiementPrefere(int $clientId, int $modeId): bool
    {
        foreach ($this->modesPaiementProposes() as $mode) {
            if ($mode['id'] === $modeId) {
                $this->db->update('clients', ['mode_paiement_prefere_id' => $modeId], 'id = ?', [$clientId]);
                return true;
            }
        }

        return false;
    }

    /**
     * Modes avec lesquels le client a réellement payé quelque chose.
     *
     * @return array<int,string>
     */
    public function modesPaiementUtilises(int $clientId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT DISTINCT mp.libelle
             FROM paiements pa
             JOIN commandes co ON co.id = pa.commande_id
             JOIN paniers p ON p.id = co.panier_id
             JOIN modes_paiement mp ON mp.id = pa.mode_paiement_id
             WHERE p.client_id = ?
             ORDER BY mp.libelle',
            [$clientId]
        );

        return array_map(static function ($r) {
            return (string) $r['libelle'];
        }, $rows);
    }

    /**
     * Commandes du client avec montant payé et reste à payer (0 si annulée).
     *
     * @return array<int,array<string,mixed>>
     */
    public function commandesPourCompte(int $clientId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT co.id, co.total, co.statut, co.created_at,
                    COALESCE((SELECT SUM(pa.montant) FROM paiements pa WHERE pa.commande_id = co.id), 0) AS montant_paye
             FROM commandes co
             JOIN paniers p ON p.id = co.panier_id
             WHERE p.client_id = ?
             ORDER BY co.created_at DESC, co.id DESC',
            [$clientId]
        );

        return array_map(static function ($r) {
            $r['reste'] = $r['statut'] === 'cancelled' ? 0.0 : max(0.0, (float) $r['total'] - (float) $r['montant_paye']);
            return $r;
        }, $rows);
    }

    // -----------------------------------------------------------------
    // Gestion (CRUD) des clients par un administrateur
    // -----------------------------------------------------------------

    public const PAR_PAGE = 8;
    public const ROLES = ['client', 'admin'];

    /** Seul ce compte peut supprimer les autres administrateurs. Son adresse ne peut pas être changée. */
    public const SUPER_ADMIN_EMAIL = 'admin@toystore.com';

    /**
     * Liste filtrée : nom, période d'achat, total dépensé.
     * Les clients dans la corbeille (deleted_at) sont exclus.
     * Le total dépensé ne compte que les commandes validées ou livrées (entièrement payées).
     *
     * @param array<string,string> $f nom, date_debut, date_fin, prix_min, prix_max
     * @return array{items: array<int,array<string,mixed>>, page: int, pages: int, total: int}
     */
    public function listerFiltres(array $f, int $page, int $parPage = self::PAR_PAGE): array
    {
        $params = [];
        $onDates = " AND co.statut IN ('validated', 'delivered')";
        $having = [];
        $dateUtilisee = false;

        // Filtre date d'achat (dans la jointure : on ne compte que les commandes de la période)
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['date_debut'] ?? '') === 1) {
            $onDates .= ' AND co.created_at >= ?';
            $params[] = $f['date_debut'] . ' 00:00:00';
            $dateUtilisee = true;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['date_fin'] ?? '') === 1) {
            $onDates .= ' AND co.created_at <= ?';
            $params[] = $f['date_fin'] . ' 23:59:59';
            $dateUtilisee = true;
        }

        // Seulement les vrais clients, hors corbeille + filtre nom
        $where = "cl.role = 'client' AND cl.deleted_at IS NULL";
        if (($f['nom'] ?? '') !== '') {
            $where .= ' AND cl.nom LIKE ?';
            $params[] = '%' . $f['nom'] . '%';
        }

        // Filtre prix (total dépensé)
        if (is_numeric($f['prix_min'] ?? '')) {
            $having[] = 'COALESCE(SUM(co.total), 0) >= ?';
            $params[] = (float) $f['prix_min'];
        }
        if (is_numeric($f['prix_max'] ?? '')) {
            $having[] = 'COALESCE(SUM(co.total), 0) <= ?';
            $params[] = (float) $f['prix_max'];
        }
        if ($dateUtilisee) {
            $having[] = 'COUNT(co.id) > 0'; // période choisie : seulement ceux qui ont acheté
        }

        $sql = 'SELECT cl.id, cl.nom, cl.email, cl.telephone,
                       COUNT(co.id) AS nb_commandes,
                       COALESCE(SUM(co.total), 0) AS total_depense,
                       MAX(co.created_at) AS derniere_commande
                FROM clients cl
                LEFT JOIN paniers p ON p.client_id = cl.id
                LEFT JOIN commandes co ON co.panier_id = p.id' . $onDates . '
                WHERE ' . $where . '
                GROUP BY cl.id'
            . ($having !== [] ? ' HAVING ' . implode(' AND ', $having) : '');

        $total = (int) $this->db->fetchField('SELECT COUNT(*) FROM (' . $sql . ') t', $params);
        $parPage = max(1, $parPage);
        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $parPage;

        $items = $this->db->fetchAll(
            $sql . ' ORDER BY cl.nom, cl.id LIMIT ' . (int) $parPage . ' OFFSET ' . (int) $offset,
            $params
        );

        return ['items' => $items, 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function commandesDuClient(int $clientId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT co.id, co.total, co.created_at, co.statut, mp.libelle AS mode_paiement
             FROM commandes co
             JOIN paniers p ON p.id = co.panier_id
             LEFT JOIN modes_paiement mp ON mp.id = co.mode_paiement_id
             WHERE p.client_id = ?
             ORDER BY co.created_at DESC, co.id DESC',
            [$clientId]
        );

        return array_map(static function ($r) {
            $s = mb_strtolower((string) ($r['statut'] ?? ''));
            $r['paye'] = !in_array($s, self::STATUTS_NON_PAYES, true);
            $r['livre'] = in_array($s, self::STATUTS_LIVRES, true);
            return $r;
        }, $rows);
    }

    /**
     * Modes de paiement déjà utilisés par le client.
     *
     * @return array<int,string>
     */
    public function modesPaiementDuClient(int $clientId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT DISTINCT mp.libelle
             FROM commandes co
             JOIN paniers p ON p.id = co.panier_id
             JOIN modes_paiement mp ON mp.id = co.mode_paiement_id
             WHERE p.client_id = ?
             ORDER BY mp.libelle',
            [$clientId]
        );

        return array_map(static function ($r) {
            return (string) $r['libelle'];
        }, $rows);
    }

    /**
     * Lignes (jouets) de chaque commande du client, groupées par id de commande.
     * Le prix est celui copié dans la commande (prix_unitaire), pas le prix actuel du jouet.
     *
     * @return array<int,array<int,array<string,mixed>>>
     */
    public function lignesDesCommandes(int $clientId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT dc.commande_id, j.nom, dc.prix_unitaire AS prix, dc.quantite
             FROM detail_commande dc
             JOIN commandes co ON co.id = dc.commande_id
             JOIN paniers p ON p.id = co.panier_id
             JOIN jouets j ON j.id = dc.jouet_id
             WHERE p.client_id = ?
             ORDER BY dc.commande_id, j.nom',
            [$clientId]
        );

        $groupes = [];
        foreach ($rows as $r) {
            $groupes[(int) $r['commande_id']][] = $r;
        }

        return $groupes;
    }

    /**
     * Liste simple paginée (sans filtres), hors corbeille.
     *
     * @return array{items: array<int,array<string,mixed>>, page: int, pages: int, total: int}
     */
    public function lister(int $page, int $parPage = self::PAR_PAGE): array
    {
        $parPage = max(1, $parPage);
        $total = (int) $this->db->fetchField('SELECT COUNT(*) FROM clients WHERE deleted_at IS NULL');
        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $parPage;

        // LIMIT / OFFSET : entiers déjà castés, donc sans risque d'injection
        $rows = $this->db->fetchAll(
            'SELECT id, nom, email, telephone, role FROM clients WHERE deleted_at IS NULL ORDER BY nom, id LIMIT '
            . (int) $parPage . ' OFFSET ' . (int) $offset
        );

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'nom' => (string) $row['nom'],
                'email' => (string) $row['email'],
                'telephone' => (string) $row['telephone'],
                'role' => (string) $row['role'],
            ];
        }

        return ['items' => $items, 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    /**
     * Valide le formulaire de création (id = null) ou de modification.
     * Le mot de passe est obligatoire à la création, facultatif ensuite.
     *
     * @param array<string,mixed> $data nom, email, telephone, adresse, role, mot_de_passe
     * @return array<string,string>
     */
    public function validerGestion(array $data, ?int $id = null): array
    {
        $errors = [];

        $nom = trim((string) ($data['nom'] ?? ''));
        if ($nom === '' || mb_strlen($nom) > 100) {
            $errors['nom'] = 'Le nom est obligatoire (100 caractères maximum).';
        }

        $email = strtolower(trim((string) ($data['email'] ?? '')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Adresse e-mail invalide.';
        } elseif ($this->emailPrisParAutre($email, $id)) {
            $errors['email'] = 'Cette adresse e-mail est déjà utilisée.';
        }

        $telephone = trim((string) ($data['telephone'] ?? ''));
        if ($telephone !== '' && preg_match('/^[0-9+\s().-]{6,20}$/', $telephone) !== 1) {
            $errors['telephone'] = 'Numéro de téléphone invalide.';
        }

        if (mb_strlen(trim((string) ($data['adresse'] ?? ''))) > 255) {
            $errors['adresse'] = "L'adresse ne doit pas dépasser 255 caractères.";
        }

        if (!in_array((string) ($data['role'] ?? ''), self::ROLES, true)) {
            $errors['role'] = 'Rôle invalide.';
        }

        $mdp = (string) ($data['mot_de_passe'] ?? '');
        if ($id === null && $mdp === '') {
            $errors['mot_de_passe'] = 'Le mot de passe est obligatoire.';
        } elseif ($mdp !== '' && strlen($mdp) < 8) {
            $errors['mot_de_passe'] = 'Le mot de passe doit contenir au moins 8 caractères.';
        }

        return $errors;
    }

    /**
     * Comptes administrateurs (hors corbeille).
     *
     * @return array<int,array<string,mixed>>
     */
    public function listerAdmins(): array
    {
        return $this->db->fetchAll(
            "SELECT id, nom, email, telephone FROM clients
             WHERE role = 'admin' AND deleted_at IS NULL ORDER BY nom, id"
        );
    }

    /**
     * Création d'un administrateur : mêmes règles que pour un client (nom, e-mail, téléphone,
     * mot de passe d'au moins 8 caractères), plus la confirmation du mot de passe choisi et le
     * mot de passe de l'administrateur qui crée le compte.
     *
     * @param array<string,string> $data
     * @return array<string,string>
     */
    public function validerNouvelAdmin(array $data, int $acteurId): array
    {
        $errors = $this->validerGestion(['role' => 'admin', 'adresse' => ''] + $data);

        if (!isset($errors['mot_de_passe'])
            && (string) ($data['mot_de_passe'] ?? '') !== (string) ($data['mot_de_passe_confirmation'] ?? '')) {
            $errors['mot_de_passe_confirmation'] = 'Les deux mots de passe ne sont pas identiques.';
        }

        $actuel = (string) ($data['mot_de_passe_actuel'] ?? '');
        $hash = (string) $this->db->fetchField('SELECT mot_de_passe_hash FROM clients WHERE id = ?', [$acteurId]);
        if ($actuel === '' || $hash === '' || !password_verify($actuel, $hash)) {
            $errors['mot_de_passe_actuel'] = 'Votre mot de passe est incorrect.';
        }

        return $errors;
    }

    /**
     * @param array<string,mixed> $data Données déjà validées
     */
    public function creerGestion(array $data): int
    {
        return (int) $this->db->insert('clients', [
            'nom' => trim((string) $data['nom']),
            'email' => strtolower(trim((string) $data['email'])),
            'telephone' => trim((string) ($data['telephone'] ?? '')),
            'adresse' => trim((string) ($data['adresse'] ?? '')),
            'mot_de_passe_hash' => password_hash((string) $data['mot_de_passe'], PASSWORD_DEFAULT),
            'role' => (string) $data['role'],
        ]);
    }

    /** Vrai si ce compte est l'administrateur principal, actif. */
    public function estSuperAdmin(int $id): bool
    {
        $client = $this->trouver($id);

        return $client !== null
            && $client['role'] === 'admin'
            && strtolower($client['email']) === self::SUPER_ADMIN_EMAIL;
    }

    /**
     * Un compte administrateur (même dans la corbeille) ne peut être supprimé que par
     * l'administrateur principal. Les comptes clients restent gérés par tous les administrateurs.
     */
    public function peutSupprimer(int $acteurId, int $cibleId): bool
    {
        $role = $this->db->fetchField('SELECT role FROM clients WHERE id = ?', [$cibleId]);

        return $role !== 'admin' || $this->estSuperAdmin($acteurId);
    }

    /**
     * Met le client dans la corbeille (suppression logique).
     * Retourne false s'il a des paniers.
     */
    public function supprimer(int $id): bool
    {
        if ($this->aDesPaniers($id)) {
            return false;
        }

        return $this->db->update('clients', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ? AND deleted_at IS NULL', [$id]) > 0;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listerSupprimes(): array
    {
        return $this->db->fetchAll(
            'SELECT id, nom, email, role, deleted_at FROM clients
             WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC'
        );
    }

    public function restaurer(int $id): bool
    {
        return $this->db->update(
            'clients',
            ['deleted_at' => null],
            'id = ? AND deleted_at IS NOT NULL',
            [$id]
        ) > 0;
    }

    public function supprimerDefinitivement(int $id): bool
    {
        if ($this->aDesPaniers($id)) {
            return false;
        }

        return $this->db->delete(
            'clients',
            'id = ? AND deleted_at IS NOT NULL',
            [$id]
        ) > 0;
    }

    public function aDesPaniers(int $id): bool
    {
        return (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM paniers WHERE client_id = ?',
            [$id]
        ) > 0;
    }

    private function emailPrisParAutre(string $email, ?int $id): bool
    {
        return (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM clients WHERE email = ? AND id <> ?',
            [strtolower(trim($email)), $id ?? 0]
        ) > 0;
    }
}
