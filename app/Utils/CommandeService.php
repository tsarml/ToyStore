<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;
use InvalidArgumentException;
use RuntimeException;

class CommandeService
{
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    public function modesPaiement(): array
    {
        return $this->db->fetchAll(
            'SELECT id, libelle FROM modes_paiement ORDER BY libelle'
        );
    }

    public function creer(int $clientId, int $modePaiementId): int
    {
        return $this->db->transaction(function ($db) use ($clientId, $modePaiementId) {
            $mode = $db->fetchRow(
                'SELECT id FROM modes_paiement WHERE id = ?',
                [$modePaiementId]
            );

            if ($mode === null) {
                throw new InvalidArgumentException('Mode de paiement invalide.');
            }

            $panier = $db->fetchRow(
                "SELECT id FROM paniers
                 WHERE client_id = ? AND statut = 'en_cours'
                 ORDER BY id DESC LIMIT 1",
                [$clientId]
            );

            if ($panier === null) {
                throw new RuntimeException('Aucun panier actif.');
            }

            $panierId = (int) $panier['id'];

            $articles = $db->fetchAll(
                'SELECT dp.jouet_id, dp.quantite, j.nom, j.prix, j.stock
                 FROM detail_panier dp
                 JOIN jouets j ON j.id = dp.jouet_id
                 WHERE dp.panier_id = ?',
                [$panierId]
            );

            if ($articles === []) {
                throw new RuntimeException('Votre panier est vide.');
            }

            $total = 0.0;

            foreach ($articles as $article) {
                if ((int) $article['quantite'] > (int) $article['stock']) {
                    throw new RuntimeException(
                        'Stock insuffisant pour le jouet : ' . $article['nom']
                    );
                }

                $total += (float) $article['prix'] * (int) $article['quantite'];
            }

            $commandeId = (int) $db->insert('commandes', [
                'panier_id' => $panierId,
                'mode_paiement_id' => $modePaiementId,
                'total' => $total,
                'created_at' => date('Y-m-d H:i:s'),
                'statut' => 'validated',
            ]);

            foreach ($articles as $article) {
                $quantite = (int) $article['quantite'];

                $db->insert('detail_commande', [
                    'commande_id' => $commandeId,
                    'jouet_id' => (int) $article['jouet_id'],
                    'quantite' => $quantite,
                    'prix_unitaire' => (float) $article['prix'],
                ]);

                $db->update(
                    'jouets',
                    ['stock' => (int) $article['stock'] - $quantite],
                    'id = ?',
                    [(int) $article['jouet_id']]
                );
            }

            $db->update(
                'paniers',
                ['statut' => 'commande'],
                'id = ?',
                [$panierId]
            );

            return $commandeId;
        });
    }

    // Liste blanche : clé autorisée dans l'URL => vraie colonne SQL
    public const TRIS = [
        'id'     => 'c.id',
        'date'   => 'c.created_at',
        'total'  => 'c.total',
        'statut' => 'c.statut',
    ];

    public const STATUTS = ['draft', 'validated', 'delivered', 'cancelled'];

    // Commandes comptées dans le chiffre d'affaires (même règle pour le tableau de bord et les listes)
    public const STATUTS_CA = ['validated', 'delivered'];

    /**
     * Liste filtrée et triée côté SQL. $clientId = null pour l'administrateur (toutes les commandes).
     *
     * @param array<string,mixed> $f statut, date_debut, date_fin, q
     * @return array<int,mixed>
     */
    public function lister(?int $clientId, array $f = [], string $tri = 'id', string $ordre = 'desc'): array
    {
        if (!isset(self::TRIS[$tri])) {
            $tri = 'id';
        }
        $ordre = strtolower($ordre) === 'asc' ? 'ASC' : 'DESC';

        $cond = [];
        $params = [];

        if ($clientId !== null) {
            $cond[] = 'p.client_id = ?';
            $params[] = $clientId;
        }
        if (($f['statut'] ?? '') !== '' && in_array($f['statut'], self::STATUTS, true)) {
            $cond[] = 'c.statut = ?';
            $params[] = $f['statut'];
        }
        if (($f['date_debut'] ?? '') !== '') {
            $cond[] = 'date(c.created_at) >= ?';
            $params[] = $f['date_debut'];
        }
        if (($f['date_fin'] ?? '') !== '') {
            $cond[] = 'date(c.created_at) <= ?';
            $params[] = $f['date_fin'];
        }
        if (($f['q'] ?? '') !== '') {
            $cond[] = '(CAST(c.id AS TEXT) LIKE ? OR cl.nom LIKE ?)';
            $params[] = '%' . $f['q'] . '%';
            $params[] = '%' . $f['q'] . '%';
        }

        return $this->db->fetchAll(
            'SELECT c.id, c.total, c.statut, c.created_at,
                    mp.libelle AS mode_paiement, cl.nom AS client
             FROM commandes c
             JOIN paniers p ON p.id = c.panier_id
             JOIN clients cl ON cl.id = p.client_id
             JOIN modes_paiement mp ON mp.id = c.mode_paiement_id
             ' . ($cond ? 'WHERE ' . implode(' AND ', $cond) : '') . '
             ORDER BY ' . self::TRIS[$tri] . ' ' . $ordre . ', c.id DESC',
            $params
        );
    }

    /**
     * Chiffres du tableau de bord sur une période (dates AAAA-MM-JJ incluses).
     *
     * @return array{aujourdhui: int, en_attente: int, nb_commandes: int, ca: float, par_jour: array<string,array{nb:int,ca:float}>}
     */
    public function statistiques(string $debut, string $fin): array
    {
        $enCa = "'" . implode("','", self::STATUTS_CA) . "'";

        // Requête principale : une ligne par jour, uniquement les commandes qui comptent dans le CA
        $lignes = $this->db->fetchAll(
            "SELECT date(created_at) AS jour, COUNT(*) AS nb, SUM(total) AS ca
             FROM commandes
             WHERE statut IN ($enCa) AND date(created_at) BETWEEN ? AND ?
             GROUP BY date(created_at)
             ORDER BY jour",
            [$debut, $fin]
        );

        $parJour = [];
        $ca = 0.0;
        foreach ($lignes as $l) {
            $parJour[(string) $l['jour']] = ['nb' => (int) $l['nb'], 'ca' => (float) $l['ca']];
            $ca += (float) $l['ca'];
        }

        $jointures = "FROM detail_commande dc
             JOIN commandes c ON c.id = dc.commande_id
             JOIN jouets j ON j.id = dc.jouet_id
             JOIN categories cat ON cat.id = j.categorie_id
             WHERE c.statut IN ($enCa) AND date(c.created_at) BETWEEN ? AND ?";

        $parStatut = [];
        foreach (
            $this->db->fetchAll(
                'SELECT statut, COUNT(*) AS nb FROM commandes WHERE date(created_at) BETWEEN ? AND ? GROUP BY statut',
                [$debut, $fin]
            ) as $l
        ) {
            $parStatut[(string) $l['statut']] = (int) $l['nb'];
        }

        return [
            // Répartition de toutes les commandes de la période par statut
            'par_statut' => $parStatut,
            // Les 5 jouets les plus vendus (en quantité) sur la période
            'top_jouets' => $this->db->fetchAll(
                "SELECT j.nom AS nom, SUM(dc.quantite) AS quantite, SUM(dc.quantite * dc.prix_unitaire) AS ca
                 $jointures
                 GROUP BY j.id, j.nom
                 ORDER BY quantite DESC, ca DESC
                 LIMIT 5",
                [$debut, $fin]
            ),
            // Chiffre d'affaires par catégorie de jouets
            'par_categorie' => $this->db->fetchAll(
                "SELECT cat.nom AS nom, SUM(dc.quantite * dc.prix_unitaire) AS ca
                 $jointures
                 GROUP BY cat.id, cat.nom
                 ORDER BY ca DESC",
                [$debut, $fin]
            ),
            // Toutes les commandes créées aujourd'hui (même chose que la liste filtrée sur aujourd'hui)
            'aujourdhui' => (int) $this->db->fetchField(
                'SELECT COUNT(*) FROM commandes WHERE date(created_at) = ?',
                [date('Y-m-d')]
            ),
            'en_attente' => (int) $this->db->fetchField(
                "SELECT COUNT(*) FROM commandes WHERE statut = 'validated' AND date(created_at) BETWEEN ? AND ?",
                [$debut, $fin]
            ),
            'nb_commandes' => array_sum(array_column($parJour, 'nb')),
            'ca' => $ca,
            'par_jour' => $parJour,
        ];
    }

    public function listerPourClient(int $clientId): array
    {
        return $this->lister($clientId);
    }

    public function details(int $commandeId, int $clientId): ?array
    {
        $commande = $this->db->fetchRow(
            'SELECT c.id, c.total, c.statut, c.created_at,
                mp.libelle AS mode_paiement
         FROM commandes c
         JOIN paniers p ON p.id = c.panier_id
         JOIN modes_paiement mp ON mp.id = c.mode_paiement_id
         WHERE c.id = ? AND p.client_id = ?',
            [$commandeId, $clientId]
        );

        if ($commande === null) {
            return null;
        }

        $articles = $this->db->fetchAll(
            'SELECT j.nom, dc.quantite, dc.prix_unitaire,
                (dc.quantite * dc.prix_unitaire) AS sous_total
         FROM detail_commande dc
         JOIN jouets j ON j.id = dc.jouet_id
         WHERE dc.commande_id = ?',
            [$commandeId]
        );

        return [
            'commande' => $commande,
            'articles' => $articles,
        ];
    }


    public function annuler(int $commandeId): void
    {
        $this->db->transaction(function ($db) use ($commandeId) {
            $commande = $db->fetchRow(
                'SELECT statut FROM commandes WHERE id = ?',
                [$commandeId]
            );

            if ($commande === null) {
                throw new RuntimeException('Commande introuvable.');
            }

            if ($commande['statut'] !== 'validated') {
                throw new RuntimeException(
                    'Seules les commandes validées peuvent être annulées.'
                );
            }

            $articles = $db->fetchAll(
                'SELECT jouet_id, quantite FROM detail_commande WHERE commande_id = ?',
                [$commandeId]
            );

            foreach ($articles as $article) {
                $jouet = $db->fetchRow(
                    'SELECT stock FROM jouets WHERE id = ?',
                    [(int) $article['jouet_id']]
                );

                if ($jouet !== null) {
                    $db->update(
                        'jouets',
                        [
                            'stock' => (int) $jouet['stock'] + (int) $article['quantite'],
                        ],
                        'id = ?',
                        [(int) $article['jouet_id']]
                    );
                }
            }

            $db->update(
                'commandes',
                ['statut' => 'cancelled'],
                'id = ?',
                [$commandeId]
            );
        });
    }


    public function marquerLivree(int $commandeId): void
    {
        $commande = $this->db->fetchRow(
            'SELECT statut FROM commandes WHERE id = ?',
            [$commandeId]
        );

        if ($commande === null) {
            throw new RuntimeException('Commande introuvable.');
        }

        if ($commande['statut'] !== 'validated') {
            throw new RuntimeException(
                'Seules les commandes validées peuvent être marquées comme livrées.'
            );
        }

        $this->db->update(
            'commandes',
            ['statut' => 'delivered'],
            'id = ?',
            [$commandeId]
        );
    }


    public function listerToutes(): array
    {
        return $this->lister(null);
    }


    public function detailsAdmin(int $commandeId): ?array
    {
        $commande = $this->db->fetchRow(
            'SELECT c.id, c.total, c.statut, c.created_at,
            mp.libelle AS mode_paiement
         FROM commandes c
         JOIN modes_paiement mp ON mp.id = c.mode_paiement_id
         WHERE c.id = ?',
            [$commandeId]
        );

        if ($commande === null) {
            return null;
        }

        $articles = $this->db->fetchAll(
            'SELECT j.nom, dc.quantite, dc.prix_unitaire,
            (dc.quantite * dc.prix_unitaire) AS sous_total
         FROM detail_commande dc
         JOIN jouets j ON j.id = dc.jouet_id
         WHERE dc.commande_id = ?',
            [$commandeId]
        );

        return [
            'commande' => $commande,
            'articles' => $articles,
        ];
    }
}
