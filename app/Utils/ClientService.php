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

    public const ROLES = ['client', 'admin'];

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
            'SELECT id, nom, email, role, mot_de_passe_hash FROM clients WHERE email = ?',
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
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function trouver(int $id): ?array
    {
        $client = $this->db->fetchRow(
            'SELECT id, nom, email, telephone, adresse, role FROM clients WHERE id = ?',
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

<<<<<<< HEAD

    public function lister(int $page = 1): array
    {
        $parPage = 10;
        $page = max(1, $page);

        $total = (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM clients'
        );

        $pages = max(1, (int) ceil($total / $parPage));

        $page = min($page, $pages);
        $decalage = ($page - 1) * $parPage;

        $items = $this->db->fetchAll(
            'SELECT id, nom, email, telephone, adresse, role
         FROM clients
         ORDER BY id DESC
         LIMIT ? OFFSET ?',
            [$parPage, $decalage]
        );

        return [
            'items' => $items,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ];
    }

    public function validerGestion(array $data, ?int $idExclu = null): array
=======
    // -----------------------------------------------------------------
    // Gestion (CRUD) des clients par un administrateur
    // -----------------------------------------------------------------

    public const PAR_PAGE = 8;
    public const ROLES = ['client', 'admin'];

    /**
     * @return array{items: array<int,array<string,mixed>>, page: int, pages: int, total: int}
     */
    public function lister(int $page, int $parPage = self::PAR_PAGE): array
    {
        $parPage = max(1, $parPage);
        $total = (int) $this->db->fetchField('SELECT COUNT(*) FROM clients');
        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $parPage;

        // LIMIT / OFFSET : entiers déjà castés, donc sans risque d'injection
        $rows = $this->db->fetchAll(
            'SELECT id, nom, email, telephone, role FROM clients ORDER BY nom, id LIMIT '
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
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
    {
        $errors = [];

        $nom = trim((string) ($data['nom'] ?? ''));
        if ($nom === '' || mb_strlen($nom) > 100) {
            $errors['nom'] = 'Le nom est obligatoire (100 caractères maximum).';
        }

        $email = strtolower(trim((string) ($data['email'] ?? '')));
<<<<<<< HEAD

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Adresse e-mail invalide.';
        } else {
            $sql = 'SELECT COUNT(*) FROM clients WHERE email = ?';
            $params = [$email];

            if ($idExclu !== null) {
                $sql .= ' AND id != ?';
                $params[] = $idExclu;
            }

            if ((int) $this->db->fetchField($sql, $params) > 0) {
                $errors['email'] = 'Cette adresse e-mail est déjà utilisée.';
            }
        }

        $telephone = trim((string) ($data['telephone'] ?? ''));

=======
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Adresse e-mail invalide.';
        } elseif ($this->emailPrisParAutre($email, $id)) {
            $errors['email'] = 'Cette adresse e-mail est déjà utilisée.';
        }

        $telephone = trim((string) ($data['telephone'] ?? ''));
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
        if ($telephone !== '' && preg_match('/^[0-9+\s().-]{6,20}$/', $telephone) !== 1) {
            $errors['telephone'] = 'Numéro de téléphone invalide.';
        }

<<<<<<< HEAD
        $role = (string) ($data['role'] ?? '');

        if (!in_array($role, self::ROLES, true)) {
            $errors['role'] = 'Rôle invalide.';
        }

        $motDePasse = (string) ($data['mot_de_passe'] ?? '');

        if ($idExclu === null && strlen($motDePasse) < 8) {
            $errors['mot_de_passe'] = 'Le mot de passe doit contenir au moins 8 caractères.';
        } elseif ($motDePasse !== '' && strlen($motDePasse) < 8) {
=======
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
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
            $errors['mot_de_passe'] = 'Le mot de passe doit contenir au moins 8 caractères.';
        }

        return $errors;
    }

<<<<<<< HEAD
    public function creerGestion(array $data): int
    {
        $id = $this->db->insert('clients', [
=======
    /**
     * @param array<string,mixed> $data Données déjà validées
     */
    public function creerGestion(array $data): int
    {
        return (int) $this->db->insert('clients', [
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
            'nom' => trim((string) $data['nom']),
            'email' => strtolower(trim((string) $data['email'])),
            'telephone' => trim((string) ($data['telephone'] ?? '')),
            'adresse' => trim((string) ($data['adresse'] ?? '')),
<<<<<<< HEAD
            'mot_de_passe_hash' => password_hash(
                (string) $data['mot_de_passe'],
                PASSWORD_DEFAULT
            ),
            'role' => (string) $data['role'],
        ]);

        return (int) $id;
    }

    public function modifier(int $id, array $data): void
    {
        $champs = [
=======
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
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
            'nom' => trim((string) $data['nom']),
            'email' => strtolower(trim((string) $data['email'])),
            'telephone' => trim((string) ($data['telephone'] ?? '')),
            'adresse' => trim((string) ($data['adresse'] ?? '')),
            'role' => (string) $data['role'],
        ];

<<<<<<< HEAD
        $motDePasse = (string) ($data['mot_de_passe'] ?? '');

        if ($motDePasse !== '') {
            $champs['mot_de_passe_hash'] = password_hash(
                $motDePasse,
                PASSWORD_DEFAULT
            );
        }

        $this->db->update(
            'clients',
            $champs,
            'id = ?',
            [$id]
        );
=======
        $mdp = (string) ($data['mot_de_passe'] ?? '');
        if ($mdp !== '') {
            $colonnes['mot_de_passe_hash'] = password_hash($mdp, PASSWORD_DEFAULT);
        }

        $this->db->update('clients', $colonnes, 'id = ?', [$id]);
    }

    /**
     * Supprime le client. Retourne false s'il a des paniers.
     */
    public function supprimer(int $id): bool
    {
        if ($this->aDesPaniers($id)) {
            return false;
        }
        $this->db->delete('clients', 'id = ?', [$id]);
        return true;
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
    }

    public function aDesPaniers(int $id): bool
    {
<<<<<<< HEAD
        $total = $this->db->fetchField(
            'SELECT COUNT(*) FROM paniers WHERE client_id = ?',
            [$id]
        );

        return (int) $total > 0;
    }

    public function supprimer(int $id): bool
    {
        return $this->db->delete('clients', 'id = ?', [$id]) > 0;
=======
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
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
    }
}
