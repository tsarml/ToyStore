<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

class ClientService
{

    public const PAR_PAGE = 8;

    public const ROLES = ['client', 'admin'];

    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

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

    public function authentifier(string $email, string $motDePasse): ?array
    {
        $client = $this->db->fetchRow(
            'SELECT id, nom, email, role, mot_de_passe_hash FROM clients WHERE email = ? AND deleted_at IS NULL',
            [strtolower(trim($email))]
        );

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

    public function trouver(int $id): ?array
    {
        $client = $this->db->fetchRow(
            'SELECT id, nom, email, telephone, adresse, role FROM clients WHERE id = ? AND deleted_at IS NULL',
            [$id]
        );

        if ($client === null) {
            return null;
        }

        return [
            'id' => (int) $client['id'],
            'nom' => (string) $client['nom'],
            'email' => (string) $client['email'],
            'telephone' => (string) $client['telephone'],
            'adresse' => (string) $client['adresse'],
            'role' => (string) $client['role'],
        ];
    }

    /**
     * Règles du formulaire de profil. L'ancien mot de passe n'est demandé
     * que si l'adresse e-mail change (modification sensible).
     *
     * @param array<string,string> $data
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
        $actuel = $this->trouver($id);

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Adresse e-mail invalide.';
        } elseif ($this->emailPrisParAutre($email, $id)) {
            $errors['email'] = 'Cette adresse e-mail est déjà utilisée.';
        } elseif (
            $actuel !== null
            && $email !== strtolower($actuel['email'])
            && !$this->motDePasseCorrect($id, (string) ($data['mot_de_passe_actuel'] ?? ''))
        ) {
            $errors['mot_de_passe_actuel'] = "Saisissez votre mot de passe actuel pour changer d'adresse e-mail.";
        }

        return $errors;
    }

    /**
     * Seuls le nom et l'e-mail sont écrits : les colonnes sont fixées ici,
     * un champ « role » présent dans $data n'est jamais lu.
     *
     * @param array<string,string> $data
     */
    public function modifierProfil(int $id, array $data): void
    {
        $this->db->update('clients', [
            'nom' => trim((string) $data['nom']),
            'email' => strtolower(trim((string) $data['email'])),
        ], 'id = ?', [$id]);
    }

    /**
     * @param array<string,string> $data
     * @return array<string,string>
     */
    public function validerChangementMotDePasse(int $id, array $data): array
    {
        $errors = [];

        if (!$this->motDePasseCorrect($id, (string) ($data['ancien_mot_de_passe'] ?? ''))) {
            $errors['ancien_mot_de_passe'] = 'Ancien mot de passe incorrect.';
        }

        $nouveau = (string) ($data['nouveau_mot_de_passe'] ?? '');

        if (strlen($nouveau) < 8) {
            $errors['nouveau_mot_de_passe'] = 'Le mot de passe doit contenir au moins 8 caractères.';
        } elseif ($nouveau !== (string) ($data['confirmation'] ?? '')) {
            $errors['confirmation'] = 'Les mots de passe ne correspondent pas.';
        }

        return $errors;
    }

    public function changerMotDePasse(int $id, string $nouveau): void
    {
        $this->db->update('clients', [
            'mot_de_passe_hash' => password_hash($nouveau, PASSWORD_DEFAULT),
        ], 'id = ?', [$id]);
    }

    private function motDePasseCorrect(int $id, string $motDePasse): bool
    {
        $hash = $this->db->fetchField('SELECT mot_de_passe_hash FROM clients WHERE id = ?', [$id]);

        return is_string($hash) && password_verify($motDePasse, $hash);
    }

    public function lister(int $page = 1, int $parPage = self::PAR_PAGE): array
    {
        $parPage = max(1, $parPage);

        $total = (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM clients WHERE deleted_at IS NULL'
        );

        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $parPage;

        $items = $this->db->fetchAll(
            'SELECT id, nom, email, telephone, adresse, role
             FROM clients
             WHERE deleted_at IS NULL
             ORDER BY nom, id
             LIMIT ' . $parPage . ' OFFSET ' . $offset
        );

        return [
            'items' => $items,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ];
    }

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

        $role = (string) ($data['role'] ?? '');

        if (!in_array($role, self::ROLES, true)) {
            $errors['role'] = 'Rôle invalide.';
        }

        $mdp = (string) ($data['mot_de_passe'] ?? '');

        if ($id === null && strlen($mdp) < 8) {
            $errors['mot_de_passe'] = 'Le mot de passe doit contenir au moins 8 caractères.';
        } elseif ($mdp !== '' && strlen($mdp) < 8) {
            $errors['mot_de_passe'] = 'Le mot de passe doit contenir au moins 8 caractères.';
        }

        return $errors;
    }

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

    public function supprimer(int $id): bool
    {
        if ($this->aDesPaniers($id)) {
            return false;
        }

        return $this->db->update('clients', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ? AND deleted_at IS NULL', [$id]) > 0;
    }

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
