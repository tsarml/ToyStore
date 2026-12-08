<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

/**
 * Logique métier des jouets : pagination, validation, création,
 * modification, suppression. Aucune dépendance au web.
 */
class JouetService
{
    public const PAR_PAGE = 6;

    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{items: array<int,mixed>, page: int, pages: int, total: int}
     */
    public function lister(int $page, int $parPage = self::PAR_PAGE): array
    {
        $parPage = max(1, $parPage);
        $total = (int) $this->db->fetchField('SELECT COUNT(*) FROM jouets');
        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $parPage;

        // LIMIT / OFFSET : entiers déjà castés, donc sans risque d'injection
        $items = $this->db->fetchAll(
            'SELECT j.id, j.nom, j.prix, j.stock, c.nom AS categorie
             FROM jouets j
             LEFT JOIN categories c ON c.id = j.categorie_id
             ORDER BY j.nom, j.id
             LIMIT ' . (int) $parPage . ' OFFSET ' . (int) $offset
        );

        return ['items' => $items, 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    /**
     * Jouets mis en avant sur la page d'accueil (les plus récents en premier).
     *
     * @return array<int,mixed>
     */
    public function populaires(int $limite = 4): array
    {
        return $this->db->fetchAll(
            'SELECT j.id, j.nom, j.description, j.prix, j.stock, j.image, c.nom AS categorie
             FROM jouets j
             LEFT JOIN categories c ON c.id = j.categorie_id
             ORDER BY j.id DESC
             LIMIT ' . max(1, $limite)
        );
    }

    /**
     * @return array<string,mixed>|null
     */
    public function trouver(int $id): ?array
    {
        $row = $this->db->fetchRow(
            'SELECT j.id, j.nom, j.reference, j.description, j.prix, j.stock, j.image,
                    j.categorie_id, c.nom AS categorie
             FROM jouets j
             LEFT JOIN categories c ON c.id = j.categorie_id
             WHERE j.id = ?',
            [$id]
        );

        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'nom' => (string) $row['nom'],
            'reference' => (string) $row['reference'],
            'description' => (string) $row['description'],
            'prix' => (float) $row['prix'],
            'stock' => (int) $row['stock'],
            'image' => (string) $row['image'],
            'categorie_id' => (int) $row['categorie_id'],
            'categorie' => (string) $row['categorie'],
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function categories(): array
    {
        $rows = $this->db->fetchAll('SELECT id, nom FROM categories ORDER BY nom');
        $out = [];
        foreach ($rows as $row) {
            $out[] = ['id' => (int) $row['id'], 'nom' => (string) $row['nom']];
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $data nom, reference, description, prix, stock, image, categorie_id
     * @return array<string,string> Erreurs par champ (vide si valide)
     */
    public function valider(array $data): array
    {
        $errors = [];

        $nom = trim((string) ($data['nom'] ?? ''));
        if ($nom === '' || mb_strlen($nom) > 150) {
            $errors['nom'] = 'Le nom est obligatoire (150 caractères maximum).';
        }

        if (mb_strlen(trim((string) ($data['reference'] ?? ''))) > 50) {
            $errors['reference'] = 'La référence ne doit pas dépasser 50 caractères.';
        }

        if (mb_strlen(trim((string) ($data['description'] ?? ''))) > 2000) {
            $errors['description'] = 'La description ne doit pas dépasser 2000 caractères.';
        }

        $prix = str_replace(',', '.', trim((string) ($data['prix'] ?? '')));
        if ($prix === '' || !is_numeric($prix) || (float) $prix < 0) {
            $errors['prix'] = 'Le prix doit être un nombre positif ou nul.';
        }

        $stock = trim((string) ($data['stock'] ?? ''));
        if ($stock === '' || filter_var($stock, FILTER_VALIDATE_INT) === false || (int) $stock < 0) {
            $errors['stock'] = 'Le stock doit être un entier positif ou nul.';
        }

        if (mb_strlen(trim((string) ($data['image'] ?? ''))) > 255) {
            $errors['image'] = "Le nom de l'image ne doit pas dépasser 255 caractères.";
        }

        $categorieId = filter_var($data['categorie_id'] ?? '', FILTER_VALIDATE_INT);
        if ($categorieId === false || !$this->categorieExiste((int) $categorieId)) {
            $errors['categorie_id'] = 'Choisissez une catégorie valide.';
        }

        return $errors;
    }

    /**
     * @param array<string,mixed> $data Données déjà validées
     */
    public function creer(array $data): int
    {
        return (int) $this->db->insert('jouets', $this->colonnes($data));
    }

    /**
     * @param array<string,mixed> $data Données déjà validées
     */
    public function modifier(int $id, array $data): void
    {
        $this->db->update('jouets', $this->colonnes($data), 'id = ?', [$id]);
    }

    /**
     * Supprime le jouet. Retourne false s'il est présent dans un panier.
     */
    public function supprimer(int $id): bool
    {
        if ($this->estDansUnPanier($id)) {
            return false;
        }
        $this->db->delete('jouets', 'id = ?', [$id]);
        return true;
    }

    public function estDansUnPanier(int $id): bool
    {
        return (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM detail_panier WHERE jouet_id = ?',
            [$id]
        ) > 0;
    }

    private function categorieExiste(int $id): bool
    {
        return (int) $this->db->fetchField('SELECT COUNT(*) FROM categories WHERE id = ?', [$id]) > 0;
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function colonnes(array $data): array
    {
        return [
            'nom' => trim((string) $data['nom']),
            'reference' => trim((string) ($data['reference'] ?? '')),
            'description' => trim((string) ($data['description'] ?? '')),
            'prix' => (float) str_replace(',', '.', trim((string) $data['prix'])),
            'stock' => (int) $data['stock'],
            'image' => trim((string) ($data['image'] ?? '')),
            'categorie_id' => (int) $data['categorie_id'],
        ];
    }
}
