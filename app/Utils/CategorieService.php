<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

class CategorieService
{
    public const PAR_PAGE = 8;

    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    public function lister(int $page = 1, int $parPage = self::PAR_PAGE): array
    {
        $parPage = max(1, $parPage);

        $total = (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM categories WHERE deleted_at IS NULL'
        );

        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $parPage;

        $items = $this->db->fetchAll(
            'SELECT c.id, c.nom,
                    (SELECT COUNT(*) FROM jouets j WHERE j.categorie_id = c.id AND j.deleted_at IS NULL) AS nombre_jouets
             FROM categories c
             WHERE c.deleted_at IS NULL
             ORDER BY c.nom
             LIMIT ' . $parPage . ' OFFSET ' . $offset
        );

        return [
            'items' => $items,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ];
    }

    public function trouver(int $id): ?array
    {
        $categorie = $this->db->fetchRow(
            'SELECT c.id, c.nom,
                    (SELECT COUNT(*) FROM jouets j WHERE j.categorie_id = c.id AND j.deleted_at IS NULL) AS nombre_jouets
             FROM categories c
             WHERE c.id = ? AND c.deleted_at IS NULL',
            [$id]
        );

        return $categorie === null ? null : [
            'id' => (int) $categorie['id'],
            'nom' => (string) $categorie['nom'],
            'nombre_jouets' => (int) $categorie['nombre_jouets'],
        ];
    }

    public function valider(array $data, ?int $id = null): array
    {
        $errors = [];

        $nom = trim((string) ($data['nom'] ?? ''));

        if ($nom === '') {
            $errors['nom'] = 'Le nom de la catégorie est obligatoire.';
        } elseif (mb_strlen($nom) > 100) {
            $errors['nom'] = 'Le nom ne doit pas dépasser 100 caractères.';
        } elseif ($this->nomExiste($nom, $id)) {
            $errors['nom'] = 'Cette catégorie existe déjà.';
        }

        return $errors;
    }

    public function creer(array $data): int
    {
        return (int) $this->db->insert('categories', [
            'nom' => trim((string) $data['nom']),
        ]);
    }

    public function modifier(int $id, array $data): void
    {
        $this->db->update(
            'categories',
            ['nom' => trim((string) $data['nom'])],
            'id = ?',
            [$id]
        );
    }

    public function supprimer(int $id): bool
    {
        if ($this->contientDesJouets($id)) {
            return false;
        }

        return $this->db->update('categories', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ? AND deleted_at IS NULL', [$id]) > 0;
    }

    public function listerSupprimees(): array
    {
        return $this->db->fetchAll(
            'SELECT id, nom, deleted_at FROM categories
             WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC'
        );
    }

    public function restaurer(int $id): bool
    {
        return $this->db->update(
            'categories',
            ['deleted_at' => null],
            'id = ? AND deleted_at IS NOT NULL',
            [$id]
        ) > 0;
    }

    public function supprimerDefinitivement(int $id): bool
    {
        $jouetsLies = (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM jouets WHERE categorie_id = ?',
            [$id]
        );

        if ($jouetsLies > 0) {
            return false;
        }

        return $this->db->delete(
            'categories',
            'id = ? AND deleted_at IS NOT NULL',
            [$id]
        ) > 0;
    }

    public function contientDesJouets(int $id): bool
    {
        return (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM jouets WHERE categorie_id = ? AND deleted_at IS NULL',
            [$id]
        ) > 0;
    }

    private function nomExiste(string $nom, ?int $id): bool
    {
        return (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM categories
             WHERE LOWER(nom) = LOWER(?) AND id <> ?',
            [trim($nom), $id ?? 0]
        ) > 0;
    }
}
