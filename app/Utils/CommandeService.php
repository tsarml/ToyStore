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

    /**
     * Crée la commande avec son premier paiement. Même partiel, ce premier paiement confirme la commande :
     * elle est « validated » si le total est payé, sinon « draft » (En cours de paiement).
     * Sans montant, la totalité est payée.
     */
    public function creer(int $clientId, int $modePaiementId, ?float $montant = null): int
    {
        return $this->db->transaction(function ($db) use ($clientId, $modePaiementId, $montant) {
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

            $montant = $montant === null ? $total : round($montant, 2);

            if ($montant <= 0) {
                throw new InvalidArgumentException('Le montant payé doit être supérieur à 0.');
            }

            if ($montant > $total + 0.005) {
                throw new InvalidArgumentException('Le montant dépasse le total de la commande.');
            }

            $maintenant = date('Y-m-d H:i:s');

            $commandeId = (int) $db->insert('commandes', [
                'panier_id' => $panierId,
                'mode_paiement_id' => $modePaiementId,
                'total' => $total,
                'created_at' => $maintenant,
                'statut' => ($montant + 0.005 >= $total) ? 'validated' : 'draft',
            ]);

            $db->insert('historique_statuts_commandes', [
                'commande_id' => $commandeId,
                'ancien_statut' => null,
                'nouveau_statut' => ($montant + 0.005 >= $total) ? 'validated' : 'draft',
                'utilisateur_id' => $clientId,
                'created_at' => $maintenant,
            ]);

            $db->insert('paiements', [
                'commande_id' => $commandeId,
                'mode_paiement_id' => $modePaiementId,
                'montant' => $montant,
                'created_at' => $maintenant,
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

    // Une commande validée (payée) et non livrée depuis plus de ce nombre de jours est en retard
    public const DELAI_RETARD_JOURS = 3;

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
        if (($f['retard'] ?? '') === '1') {
            $cond[] = "c.statut = 'validated' AND date(c.created_at) <= ?";
            $params[] = $this->dateLimiteRetard();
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
                    CASE WHEN (SELECT COUNT(DISTINCT pa.mode_paiement_id) FROM paiements pa WHERE pa.commande_id = c.id) > 1
                         THEN \'Plusieurs modes\' ELSE mp.libelle END AS mode_paiement,
                    cl.nom AS client,
                    COALESCE((SELECT SUM(pa.montant) FROM paiements pa WHERE pa.commande_id = c.id), 0) AS montant_paye,
                    (SELECT MAX(pa.created_at) FROM paiements pa WHERE pa.commande_id = c.id) AS date_paiement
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
     * Date (AAAA-MM-JJ) au plus tard de création d'une commande validée pour être en retard.
     */
    private function dateLimiteRetard(): string
    {
        return date('Y-m-d', strtotime('-' . self::DELAI_RETARD_JOURS . ' days'));
    }

    /**
     * Nombre de commandes en retard : validées, non livrées, créées il y a plus de DELAI_RETARD_JOURS jours.
     */
    public function compterEnRetard(): int
    {
        return (int) $this->db->fetchField(
            "SELECT COUNT(*) FROM commandes WHERE statut = 'validated' AND date(created_at) <= ?",
            [$this->dateLimiteRetard()]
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
                mp.libelle AS mode_paiement, cl.nom AS client
         FROM commandes c
         JOIN paniers p ON p.id = c.panier_id
         JOIN clients cl ON cl.id = p.client_id
         JOIN modes_paiement mp ON mp.id = c.mode_paiement_id
         WHERE c.id = ? AND p.client_id = ?',
            [$commandeId, $clientId]
        );

        if ($commande === null) {
            return null;
        }

        $articles = $this->db->fetchAll(
            'SELECT dc.id AS ligne_id, j.nom, dc.quantite, dc.prix_unitaire,
                (dc.quantite * dc.prix_unitaire) AS sous_total
         FROM detail_commande dc
         JOIN jouets j ON j.id = dc.jouet_id
         WHERE dc.commande_id = ?',
            [$commandeId]
        );

        $paiements = $this->paiementsDe($commandeId);
        $paye = array_sum(array_map(static fn($p) => (float) $p['montant'], $paiements));

        return [
            'commande' => $commande,
            'articles' => $articles,
            'paiements' => $paiements,
            'paye' => $paye,
            'reste' => max(0.0, (float) $commande['total'] - $paye),
            'historique' => $this->historiqueStatutsDe($commandeId),
        ];
    }


    /**
     * Les paiements d'une commande, du plus ancien au plus récent.
     *
     * @return array<int,mixed>
     */
    public function paiementsDe(int $commandeId): array
    {
        return $this->db->fetchAll(
            'SELECT pa.id, pa.montant, pa.created_at, mp.libelle AS mode_paiement
             FROM paiements pa
             JOIN modes_paiement mp ON mp.id = pa.mode_paiement_id
             WHERE pa.commande_id = ?
             ORDER BY pa.id',
            [$commandeId]
        );
    }

    /**
     * Enregistre un paiement (partiel ou du reste) sur une commande du client.
     * Quand la somme payée atteint le total, la commande passe à « validated ».
     */
    public function payer(int $commandeId, int $clientId, int $modePaiementId, float $montant): void
    {
        $this->db->transaction(function ($db) use ($commandeId, $clientId, $modePaiementId, $montant) {
            $commande = $db->fetchRow(
                'SELECT c.id, c.total, c.statut
                 FROM commandes c
                 JOIN paniers p ON p.id = c.panier_id
                 WHERE c.id = ? AND p.client_id = ?',
                [$commandeId, $clientId]
            );

            if ($commande === null) {
                throw new RuntimeException('Commande introuvable.');
            }

            if ($commande['statut'] !== 'draft') {
                throw new RuntimeException('Cette commande n\'attend plus de paiement.');
            }

            if ($db->fetchRow('SELECT id FROM modes_paiement WHERE id = ?', [$modePaiementId]) === null) {
                throw new InvalidArgumentException('Mode de paiement invalide.');
            }

            $paye = (float) $db->fetchField(
                'SELECT COALESCE(SUM(montant), 0) FROM paiements WHERE commande_id = ?',
                [$commandeId]
            );
            $reste = (float) $commande['total'] - $paye;
            $montant = round($montant, 2);

            if ($montant <= 0) {
                throw new InvalidArgumentException('Le montant doit être supérieur à 0.');
            }

            if ($montant > $reste + 0.005) {
                throw new InvalidArgumentException(
                    'Le montant dépasse le reste à payer (' . number_format($reste, 0, ',', ' ') . ' Ar).'
                );
            }

            $db->insert('paiements', [
                'commande_id' => $commandeId,
                'mode_paiement_id' => $modePaiementId,
                'montant' => $montant,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            if ($montant + 0.005 >= $reste) {
                $this->transitionnerStatut($db, $commandeId, 'validated', $clientId);
            }
        });
    }

    /**
     * Change la quantité d'une ligne d'une commande « En cours de paiement » (0 = retirer la ligne).
     * Le prix unitaire copié dans la ligne ne change pas, le stock est ajusté et le total est
     * recalculé à partir de toutes les lignes. Refusé si le nouveau total tombe sous ce qui est déjà payé ;
     * s'il est exactement égal, la commande est entièrement payée et passe à « validated ».
     */
    public function modifierLigne(int $commandeId, int $clientId, int $ligneId, int $quantite): void
    {
        $this->db->transaction(function ($db) use ($commandeId, $clientId, $ligneId, $quantite) {
            $commande = $db->fetchRow(
                'SELECT c.id, c.statut
                 FROM commandes c
                 JOIN paniers p ON p.id = c.panier_id
                 WHERE c.id = ? AND p.client_id = ?',
                [$commandeId, $clientId]
            );

            if ($commande === null) {
                throw new RuntimeException('Commande introuvable.');
            }

            if ($commande['statut'] !== 'draft') {
                throw new RuntimeException('Seule une commande en cours de paiement peut être modifiée.');
            }

            $ligne = $db->fetchRow(
                'SELECT id, jouet_id, quantite FROM detail_commande WHERE id = ? AND commande_id = ?',
                [$ligneId, $commandeId]
            );

            if ($ligne === null) {
                throw new RuntimeException('Ligne de commande introuvable.');
            }

            if ($quantite < 0) {
                throw new InvalidArgumentException('Quantité invalide.');
            }

            if ($quantite === 0) {
                $nbLignes = (int) $db->fetchField(
                    'SELECT COUNT(*) FROM detail_commande WHERE commande_id = ?',
                    [$commandeId]
                );

                if ($nbLignes <= 1) {
                    throw new RuntimeException('Une commande doit garder au moins une ligne.');
                }
            }

            // Différence positive : on prend du stock en plus ; négative : on en rend
            $difference = $quantite - (int) $ligne['quantite'];
            $stock = (int) $db->fetchField('SELECT stock FROM jouets WHERE id = ?', [(int) $ligne['jouet_id']]);

            if ($difference > $stock) {
                throw new RuntimeException('Stock insuffisant pour augmenter cette quantité.');
            }

            $db->update('jouets', ['stock' => $stock - $difference], 'id = ?', [(int) $ligne['jouet_id']]);

            if ($quantite === 0) {
                $db->delete('detail_commande', 'id = ?', [$ligneId]);
            } else {
                $db->update('detail_commande', ['quantite' => $quantite], 'id = ?', [$ligneId]);
            }

            // Total recalculé à partir des lignes (avec le prix unitaire copié dans chacune)
            $total = (float) $db->fetchField(
                'SELECT COALESCE(SUM(quantite * prix_unitaire), 0) FROM detail_commande WHERE commande_id = ?',
                [$commandeId]
            );
            $paye = (float) $db->fetchField(
                'SELECT COALESCE(SUM(montant), 0) FROM paiements WHERE commande_id = ?',
                [$commandeId]
            );

            if ($total + 0.005 < $paye) {
                // L'exception annule toute la transaction : stock, ligne et total reviennent comme avant
                throw new RuntimeException(
                    'Modification refusée : le nouveau total (' . number_format($total, 0, ',', ' ')
                        . ' Ar) serait inférieur à ce que vous avez déjà payé ('
                        . number_format($paye, 0, ',', ' ') . ' Ar).'
                );
            }

            $db->update('commandes', ['total' => $total], 'id = ?', [$commandeId]);

            if ($paye + 0.005 >= $total) {
                $this->transitionnerStatut($db, $commandeId, 'validated', $clientId);
            }
        });
    }

    public function annuler(int $commandeId, int $utilisateurId): void
    {
        $this->db->transaction(function ($db) use ($commandeId, $utilisateurId) {
            $commande = $db->fetchRow(
                'SELECT statut FROM commandes WHERE id = ?',
                [$commandeId]
            );

            if ($commande === null) {
                throw new RuntimeException('Commande introuvable.');
            }

            if (!in_array($commande['statut'], ['draft', 'validated'], true)) {
                throw new RuntimeException(
                    'Seules les commandes en cours de paiement ou validées peuvent être annulées.'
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

            $this->transitionnerStatut($db, $commandeId, 'cancelled', $utilisateurId);
        });
    }


    public function marquerLivree(int $commandeId, int $utilisateurId): void
    {
        $this->db->transaction(function ($db) use ($commandeId, $utilisateurId) {
            $this->transitionnerStatut($db, $commandeId, 'delivered', $utilisateurId);
        });
    }

    public function listerToutes(): array
    {
        return $this->lister(null);
    }


    public function detailsAdmin(int $commandeId): ?array
    {
        $commande = $this->db->fetchRow(
            'SELECT c.id, c.total, c.statut, c.created_at,
            mp.libelle AS mode_paiement, cl.nom AS client
         FROM commandes c
         JOIN paniers p ON p.id = c.panier_id
         JOIN clients cl ON cl.id = p.client_id
         JOIN modes_paiement mp ON mp.id = c.mode_paiement_id
         WHERE c.id = ?',
            [$commandeId]
        );

        if ($commande === null) {
            return null;
        }

        $articles = $this->db->fetchAll(
            'SELECT dc.id AS ligne_id, j.nom, dc.quantite, dc.prix_unitaire,
            (dc.quantite * dc.prix_unitaire) AS sous_total
         FROM detail_commande dc
         JOIN jouets j ON j.id = dc.jouet_id
         WHERE dc.commande_id = ?',
            [$commandeId]
        );

        $paiements = $this->paiementsDe($commandeId);
        $paye = array_sum(array_map(static fn($p) => (float) $p['montant'], $paiements));

        return [
            'commande' => $commande,
            'articles' => $articles,
            'paiements' => $paiements,
            'paye' => $paye,
            'reste' => max(0.0, (float) $commande['total'] - $paye),
            'historique' => $this->historiqueStatutsDe($commandeId),
        ];
    }
    /**
     * Effectue une transition autorisée et enregistre son historique.
     */
    private function transitionnerStatut($db, int $commandeId, string $nouveauStatut, int $utilisateurId): void
    {
        $commande = $db->fetchRow(
            'SELECT statut FROM commandes WHERE id = ?',
            [$commandeId]
        );

        if ($commande === null) {
            throw new RuntimeException('Commande introuvable.');
        }

        $ancienStatut = (string) $commande['statut'];

        $transitions = [
            'draft' => ['validated', 'cancelled'],
            'validated' => ['cancelled', 'delivered'],
            'delivered' => [],
            'cancelled' => [],
        ];

        if (!isset($transitions[$ancienStatut]) ||
            !in_array($nouveauStatut, $transitions[$ancienStatut], true)) {
            throw new RuntimeException(
                'Transition de statut interdite : ' . $ancienStatut . ' vers ' . $nouveauStatut . '.'
            );
        }

        $maintenant = date('Y-m-d H:i:s');

        $db->update(
            'commandes',
            ['statut' => $nouveauStatut],
            'id = ?',
            [$commandeId]
        );

        $db->insert('historique_statuts_commandes', [
            'commande_id' => $commandeId,
            'ancien_statut' => $ancienStatut,
            'nouveau_statut' => $nouveauStatut,
            'utilisateur_id' => $utilisateurId,
            'created_at' => $maintenant,
        ]);
    }

    /**
     * Retourne les changements de statut du plus ancien au plus récent.
     */
    public function historiqueStatutsDe(int $commandeId): array
    {
        return $this->db->fetchAll(
            'SELECT h.id, h.ancien_statut, h.nouveau_statut, h.created_at,
                    h.utilisateur_id, cl.nom AS utilisateur
             FROM historique_statuts_commandes h
             LEFT JOIN clients cl ON cl.id = h.utilisateur_id
             WHERE h.commande_id = ?
             ORDER BY h.created_at ASC, h.id ASC',
            [$commandeId]
        );
    }

}
