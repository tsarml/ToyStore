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
    // Seuil d'alerte : un jouet est en stock bas quand son stock est inférieur ou égal à cette valeur
    public const SEUIL_STOCK_BAS = 5;

    public const PAR_PAGE = 12;

    // Tranches d'âge du filtre : clé dans l'URL => [âge minimum, âge maximum]
    public const TRANCHES_AGE = [
        '0-2' => [0, 2],
        '3-5' => [3, 5],
        '6-8' => [6, 8],
        '9-12' => [9, 12],
        '13+' => [13, 200],
    ];

    // Liste blanche : clé autorisée dans l'URL => vraie colonne SQL
    public const TRIS = [
        'nom' => 'j.nom',
        'prix' => 'j.prix',
        'stock' => 'j.stock',
        'categorie' => 'c.nom',
    ];

    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * Construit le WHERE à partir des filtres (tout en paramètres ?).
     *
     * @param array<string,mixed> $f
     * @return array{0: string, 1: array<int,mixed>}
     */
    private function construireWhere(array $f): array
    {
        $cond = [];
        $params = [];

        if (($f['q'] ?? '') !== '') {
            $cond[] = '(j.nom LIKE ? OR j.reference LIKE ?)'; // parenthèses : sinon le OR casse les AND
            $params[] = '%' . $f['q'] . '%';
            $params[] = '%' . $f['q'] . '%';
        }
        if (!empty($f['categories'])) {
            $cond[] = 'j.categorie_id IN (' . implode(',', array_fill(0, count($f['categories']), '?')) . ')';
            array_push($params, ...$f['categories']);
        }
        // Âge : un jouet correspond si son âge minimum tombe dans l'une des tranches cochées
        if (!empty($f['ages'])) {
            $ou = [];
            foreach ($f['ages'] as $cle) {
                if (isset(self::TRANCHES_AGE[$cle])) {
                    [$min, $max] = self::TRANCHES_AGE[$cle];
                    $ou[] = '(j.age_min BETWEEN ? AND ?)';
                    array_push($params, $min, $max);
                }
            }
            if ($ou) {
                $cond[] = '(' . implode(' OR ', $ou) . ')';
            }
        }
        if (($f['prix_min'] ?? null) !== null) {
            $cond[] = 'j.prix >= ?';
            $params[] = $f['prix_min'];
        }
        if (($f['prix_max'] ?? null) !== null) {
            $cond[] = 'j.prix <= ?';
            $params[] = $f['prix_max'];
        }
        // Alerte de stock bas : stock inférieur ou égal au seuil donné
        if (($f['stock_max'] ?? null) !== null) {
            $cond[] = 'j.stock <= ?';
            $params[] = (int) $f['stock_max'];
        }
        // Une seule case cochée => on filtre. Les deux (ou aucune) => pas de filtre.
        $dispo = $f['dispo'] ?? [];
        if (in_array('stock', $dispo, true) xor in_array('rupture', $dispo, true)) {
            $cond[] = in_array('stock', $dispo, true) ? 'j.stock > 0' : 'j.stock = 0';
        }

        return [$cond ? 'WHERE ' . implode(' AND ', $cond) : '', $params];
    }

    /**
     * @param array<string,mixed> $filtres q, categories, ages, prix_min, prix_max, dispo
     * @return array{items: array<int,mixed>, page: int, pages: int, total: int}
     */
    public function lister(
        int $page,
        int $parPage = self::PAR_PAGE,
        string $tri = 'nom',
        string $ordre = 'asc',
        array $filtres = []
    ): array {
        if (!isset(self::TRIS[$tri])) {
            $tri = 'nom';
        }
        $ordre = strtolower($ordre) === 'desc' ? 'DESC' : 'ASC';

        [$where, $params] = $this->construireWhere($filtres);

        $parPage = max(1, $parPage);

        $where .= ($where === '' ? 'WHERE ' : ' AND ') . 'j.deleted_at IS NULL';

        $total = (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM jouets j ' . $where,
            $params
        );

        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $parPage;

        $items = $this->db->fetchAll(
            'SELECT j.id, j.nom, j.prix, j.stock, j.image, c.nom AS categorie
     FROM jouets j
     LEFT JOIN categories c ON c.id = j.categorie_id AND c.deleted_at IS NULL
     ' . $where . '
     ORDER BY ' . self::TRIS[$tri] . ' ' . $ordre . ', j.id
     LIMIT ' . (int) $parPage . ' OFFSET ' . (int) $offset,
            $params
        );

        return ['items' => $items, 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    /**
     * Noms de jouets qui contiennent $q (liste déroulante de la recherche).
     *
     * @return array<int,string>
     */
    public function suggestions(string $q, int $limite = 6): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $lignes = $this->db->fetchAll(
            'SELECT DISTINCT nom FROM jouets WHERE nom LIKE ? ORDER BY nom LIMIT ' . max(1, $limite),
            ['%' . $q . '%']
        );

        return array_column($lignes, 'nom');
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
             LEFT JOIN categories c ON c.id = j.categorie_id AND c.deleted_at IS NULL
             WHERE j.deleted_at IS NULL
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
             LEFT JOIN categories c ON c.id = j.categorie_id AND c.deleted_at IS NULL
             WHERE j.id = ? AND j.deleted_at IS NULL',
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
        // image : celle d'un jouet de la catégorie, pour l'illustrer sur l'accueil
        $rows = $this->db->fetchAll(
            "SELECT c.id, c.nom,
                    (SELECT j.image FROM jouets j
                      WHERE j.categorie_id = c.id AND j.deleted_at IS NULL AND j.image <> ''
                      ORDER BY j.id LIMIT 1) AS image
             FROM categories c WHERE c.deleted_at IS NULL ORDER BY c.nom"
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = ['id' => (int) $row['id'], 'nom' => (string) $row['nom'], 'image' => (string) ($row['image'] ?? '')];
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
        return $this->db->update('jouets', ['deleted_at' => date('Y-m-d H:i:s')], 'id = ? AND deleted_at IS NULL', [$id]) > 0;
    }

    public function listerSupprimes(): array
    {
        return $this->db->fetchAll(
            'SELECT id, nom, reference, deleted_at FROM jouets
             WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC'
        );
    }

    /**
     * Nombre de jouets en stock bas (hors corbeille). Le calcul est fait par la base.
     */
    public function compterStockBas(): int
    {
        return (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM jouets WHERE deleted_at IS NULL AND stock <= ?',
            [self::SEUIL_STOCK_BAS]
        );
    }

    public function categorieEnCorbeille(int $id): bool
    {
        return (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM jouets j
             JOIN categories c ON c.id = j.categorie_id
             WHERE j.id = ? AND c.deleted_at IS NOT NULL',
            [$id]
        ) > 0;
    }

    public function restaurer(int $id): bool
    {
        return $this->db->update(
            'jouets',
            ['deleted_at' => null],
            'id = ? AND deleted_at IS NOT NULL',
            [$id]
        ) > 0;
    }

    public function supprimerDefinitivement(int $id): bool
    {
        if ($this->estDansUnPanier($id)) {
            return false;
        }

        $dansCommande = (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM detail_commande WHERE jouet_id = ?',
            [$id]
        ) > 0;

        if ($dansCommande) {
            return false;
        }

        return $this->db->delete(
            'jouets',
            'id = ? AND deleted_at IS NOT NULL',
            [$id]
        ) > 0;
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
        return (int) $this->db->fetchField('SELECT COUNT(*) FROM categories WHERE id = ? AND deleted_at IS NULL', [$id]) > 0;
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
