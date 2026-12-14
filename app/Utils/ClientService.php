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
            'SELECT id, nom, email, telephone, adresse, role FROM clients WHERE id = ? AND deleted_at IS NULL',
            [$id]
        );

        return $client === null ? null : [
            'id' => (int) $client['id'],
            'nom' => (string) $client['nom'],
            'email' => (string) $client['email'],
            'telephone' => (string) $client['telephone'],
            'adresse' => (string) $client['adresse'],
            'role' => (string) $client['role'],
        ];
    }


    /**
     * Valide la modification du profil.
     *
     * @param array<string,mixed> $data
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

        $client = $this->db->fetchRow(
            'SELECT mot_de_passe_hash FROM clients
         WHERE id = ? AND deleted_at IS NULL',
            [$id]
        );

        if (
            $client === null
            || !password_verify(
                (string) ($data['mot_de_passe_actuel'] ?? ''),
                (string) $client['mot_de_passe_hash']
            )
        ) {
            $errors['mot_de_passe_actuel'] = 'Mot de passe actuel incorrect.';
        }

        return $errors;
    }

    /**
     * Met à jour le nom du profil.
     * L'adresse e-mail sera modifiée uniquement après vérification.
     *
     * @param array<string,mixed> $data
     */
    public function modifierProfil(int $id, array $data): void
    {
        $this->db->update(
            'clients',
            ['nom' => trim((string) $data['nom'])],
            'id = ? AND deleted_at IS NULL',
            [$id]
        );
    }

    /**
     * Valide le changement de mot de passe.
     *
     * @param array<string,mixed> $data
     * @return array<string,string>
     */
    public function validerChangementMotDePasse(int $id, array $data): array
    {
        $errors = [];

        $client = $this->db->fetchRow(
            'SELECT mot_de_passe_hash FROM clients
         WHERE id = ? AND deleted_at IS NULL',
            [$id]
        );

        if (
            $client === null
            || !password_verify(
                (string) ($data['ancien_mot_de_passe'] ?? ''),
                (string) $client['mot_de_passe_hash']
            )
        ) {
            $errors['ancien_mot_de_passe'] = 'Ancien mot de passe incorrect.';
        }

        $nouveau = (string) ($data['nouveau_mot_de_passe'] ?? '');

        if (strlen($nouveau) < 8) {
            $errors['nouveau_mot_de_passe'] =
                'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        } elseif ($nouveau !== (string) ($data['confirmation'] ?? '')) {
            $errors['confirmation'] = 'Les mots de passe ne correspondent pas.';
        }

        return $errors;
    }

    public function changerMotDePasse(int $id, string $nouveau): void
    {
        $this->db->update(
            'clients',
            [
                'mot_de_passe_hash' => password_hash(
                    $nouveau,
                    PASSWORD_DEFAULT
                ),
            ],
            'id = ? AND deleted_at IS NULL',
            [$id]
        );
    }
    // -----------------------------------------------------------------
    // Gestion (CRUD) des clients par un administrateur
    // -----------------------------------------------------------------

    public const PAR_PAGE = 8;
    public const ROLES = ['client', 'admin'];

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

    /**
     * Met à jour un client. Le mot de passe n'est changé que s'il est rempli.
     *
     * @param array<string,mixed> $data Données déjà validées
     */
    public function modifier(int $id, array $data): void
    {
        $colonnes = [
            'nom' => trim((string) $data['nom']),
            'email' => strtolower(trim((string) $data['email'])),
            'telephone' => trim((string) ($data['telephone'] ?? '')),
            'adresse' => trim((string) ($data['adresse'] ?? '')),
            'role' => (string) $data['role'],
        ];

        $mdp = (string) ($data['mot_de_passe'] ?? '');
        if ($mdp !== '') {
            $colonnes['mot_de_passe_hash'] = password_hash($mdp, PASSWORD_DEFAULT);
        }

        $this->db->update('clients', $colonnes, 'id = ?', [$id]);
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
            'SELECT id, nom, email, deleted_at FROM clients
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
