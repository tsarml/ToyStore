<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;
use InvalidArgumentException;
use RuntimeException;

class PanierService
{
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * Récupère le panier actif du client ou le crée.
     */
    public function obtenirOuCreer(int $clientId): int
    {
        $panier = $this->db->fetchRow(
            "SELECT id FROM paniers
             WHERE client_id = ? AND statut = 'en_cours'
             ORDER BY id DESC LIMIT 1",
            [$clientId]
        );

        if ($panier !== null) {
            return (int) $panier['id'];
        }

        return (int) $this->db->insert('paniers', [
            'client_id' => $clientId,
            'statut' => 'en_cours',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Ajoute un jouet au panier.
     */
    public function ajouter(int $clientId, int $jouetId, int $quantite = 1): void
    {
        if ($quantite <= 0) {
            throw new InvalidArgumentException('La quantité doit être supérieure à zéro.');
        }

        $this->db->transaction(function ($db) use ($clientId, $jouetId, $quantite) {
            $panierId = $this->obtenirOuCreer($clientId);

            $jouet = $db->fetchRow(
                'SELECT id, stock FROM jouets WHERE id = ? AND deleted_at IS NULL',
                [$jouetId]
            );

            if ($jouet === null) {
                throw new RuntimeException('Ce jouet n’existe pas.');
            }

            $detail = $db->fetchRow(
                'SELECT id, quantite FROM detail_panier
                 WHERE panier_id = ? AND jouet_id = ?',
                [$panierId, $jouetId]
            );

            $quantiteActuelle = $detail !== null
                ? (int) $detail['quantite']
                : 0;

            $nouvelleQuantite = $quantiteActuelle + $quantite;

            if ($nouvelleQuantite > (int) $jouet['stock']) {
                throw new RuntimeException('Stock insuffisant.');
            }

            if ($detail !== null) {
                $db->update(
                    'detail_panier',
                    ['quantite' => $nouvelleQuantite],
                    'id = ?',
                    [(int) $detail['id']]
                );
            } else {
                $db->insert('detail_panier', [
                    'panier_id' => $panierId,
                    'jouet_id' => $jouetId,
                    'quantite' => $quantite,
                ]);
            }
        });
    }

    /**
     * Modifie la quantité d'un jouet dans le panier.
     */
    public function modifierQuantite(int $clientId, int $jouetId, int $quantite): void
    {
        if ($quantite <= 0) {
            throw new InvalidArgumentException('La quantité doit être supérieure à zéro.');
        }

        $panier = $this->db->fetchRow(
            "SELECT id FROM paniers
             WHERE client_id = ? AND statut = 'en_cours'
             ORDER BY id DESC LIMIT 1",
            [$clientId]
        );

        if ($panier === null) {
            throw new RuntimeException('Aucun panier actif.');
        }

        $detail = $this->db->fetchRow(
            'SELECT dp.id, j.stock
             FROM detail_panier dp
             JOIN jouets j ON j.id = dp.jouet_id AND j.deleted_at IS NULL
             WHERE dp.panier_id = ? AND dp.jouet_id = ?',
            [(int) $panier['id'], $jouetId]
        );

        if ($detail === null) {
            throw new RuntimeException('Ce jouet ne figure pas dans le panier.');
        }

        if ($quantite > (int) $detail['stock']) {
            throw new RuntimeException('Stock insuffisant.');
        }

        $this->db->update(
            'detail_panier',
            ['quantite' => $quantite],
            'id = ?',
            [(int) $detail['id']]
        );
    }

    /**
     * Retire un jouet du panier.
     */
    public function retirer(int $clientId, int $jouetId): bool
    {
        $panier = $this->db->fetchRow(
            "SELECT id FROM paniers
             WHERE client_id = ? AND statut = 'en_cours'
             ORDER BY id DESC LIMIT 1",
            [$clientId]
        );

        if ($panier === null) {
            return false;
        }

        return $this->db->delete(
            'detail_panier',
            'panier_id = ? AND jouet_id = ?',
            [(int) $panier['id'], $jouetId]
        ) > 0;
    }

    /**
     * Retourne les articles du panier avec leurs prix.
     */
    public function contenu(int $clientId): array
    {
        $panier = $this->db->fetchRow(
            "SELECT id FROM paniers
             WHERE client_id = ? AND statut = 'en_cours'
             ORDER BY id DESC LIMIT 1",
            [$clientId]
        );

        if ($panier === null) {
            return [];
        }

        return $this->db->fetchAll(
            'SELECT dp.id, dp.jouet_id, dp.quantite,
                    j.nom, j.prix, j.stock, j.image,
                    (dp.quantite * j.prix) AS sous_total
             FROM detail_panier dp
             JOIN jouets j ON j.id = dp.jouet_id AND j.deleted_at IS NULL
             WHERE dp.panier_id = ?
             ORDER BY j.nom',
            [(int) $panier['id']]
        );
    }

    /**
     * Calcule le total du panier.
     */
    public function total(int $clientId): float
    {
        $panier = $this->db->fetchRow(
            "SELECT id FROM paniers
         WHERE client_id = ? AND statut = 'en_cours'
         ORDER BY id DESC LIMIT 1",
            [$clientId]
        );

        if ($panier === null) {
            return 0.0;
        }

        return (float) $this->db->fetchField(
            'SELECT COALESCE(SUM(dp.quantite * j.prix), 0)
         FROM detail_panier dp
         JOIN jouets j ON j.id = dp.jouet_id AND j.deleted_at IS NULL
         WHERE dp.panier_id = ?',
            [(int) $panier['id']]
        );
    }
}