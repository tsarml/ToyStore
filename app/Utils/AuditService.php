<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;
use InvalidArgumentException;
use Throwable;

/**
 * Journal des actions sensibles (table audit_log).
 *
 * On note QUI a fait QUOI, sur QUELLE cible et QUAND. Les actions possibles sont
 * une liste fermée (ACTIONS) et le champ « detail » est écrit par le code avec des
 * phrases fixes : on n'y met jamais de mot de passe, de jeton, ni ce que la personne
 * a tapé dans un formulaire. L'adresse IP n'est conservée que sous forme d'empreinte.
 */
class AuditService
{
    public const PAR_PAGE = 20;

    /** Actions journalisées et leur libellé affiché dans /admin/journal. */
    public const ACTIONS = [
        'connexion_echec' => 'Connexion échouée',
        'client_supprime' => 'Client déplacé dans la corbeille',
        'client_restaure' => 'Client restauré',
        'client_supprime_definitivement' => 'Client supprimé définitivement',
        'jouet_supprime' => 'Jouet déplacé dans la corbeille',
        'jouet_restaure' => 'Jouet restauré',
        'jouet_supprime_definitivement' => 'Jouet supprimé définitivement',
        'categorie_supprimee' => 'Catégorie déplacée dans la corbeille',
        'categorie_restauree' => 'Catégorie restaurée',
        'categorie_supprimee_definitivement' => 'Catégorie supprimée définitivement',
        'commande_annulee' => 'Commande annulée',
        'role_modifie' => 'Rôle administrateur attribué',
    ];

    private SimplePdo $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * Écrit une ligne dans le journal. Une panne d'écriture ne doit jamais bloquer
     * l'action elle-même : elle est seulement signalée dans le journal d'erreurs PHP.
     *
     * @param int|null    $acteurId  Qui a agi (null : personne n'était connecté, ex. connexion échouée)
     * @param string|null $cibleType client, jouet, categorie ou commande
     */
    public function enregistrer(
        string $action,
        ?int $acteurId,
        ?string $cibleType = null,
        ?int $cibleId = null,
        string $detail = ''
    ): void {
        if (!isset(self::ACTIONS[$action])) {
            throw new InvalidArgumentException('Action de journal inconnue : ' . $action);
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

        try {
            $this->db->insert('audit_log', [
                'created_at' => date('Y-m-d H:i:s'),
                'action' => $action,
                'acteur_id' => $acteurId,
                'cible_type' => $cibleType,
                'cible_id' => $cibleId,
                'detail' => $detail === '' ? null : mb_substr($detail, 0, 200),
                'ip_hash' => $ip === '' ? null : hash('sha256', $ip),
            ]);
        } catch (Throwable $e) {
            error_log('Journal : écriture impossible pour l’action ' . $action . '.');
        }
    }

    /**
     * Liste paginée, la plus récente d'abord.
     *
     * Filtres : action (une clé de ACTIONS), utilisateur (nom ou e-mail de celui qui a agi
     * ou du client visé), date_debut et date_fin (AAAA-MM-JJ).
     *
     * @param array<string,string> $f
     * @return array{items: array<int,array<string,mixed>>, page: int, pages: int, total: int}
     */
    public function lister(array $f, int $page, int $parPage = self::PAR_PAGE): array
    {
        $where = [];
        $params = [];

        $action = (string) ($f['action'] ?? '');
        if ($action !== '' && isset(self::ACTIONS[$action])) {
            $where[] = 'a.action = ?';
            $params[] = $action;
        }

        $utilisateur = trim((string) ($f['utilisateur'] ?? ''));
        if ($utilisateur !== '') {
            $like = '%' . $utilisateur . '%';
            $where[] = '(ac.nom LIKE ? OR ac.email LIKE ? OR ci.nom LIKE ? OR ci.email LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($f['date_debut'] ?? '')) === 1) {
            $where[] = 'a.created_at >= ?';
            $params[] = $f['date_debut'] . ' 00:00:00';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($f['date_fin'] ?? '')) === 1) {
            $where[] = 'a.created_at <= ?';
            $params[] = $f['date_fin'] . ' 23:59:59';
        }

        $from = " FROM audit_log a
                  LEFT JOIN clients ac ON ac.id = a.acteur_id
                  LEFT JOIN clients ci ON a.cible_type = 'client' AND ci.id = a.cible_id";
        $conditions = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $total = (int) $this->db->fetchField('SELECT COUNT(*)' . $from . $conditions, $params);
        $parPage = max(1, $parPage);
        $pages = max(1, (int) ceil($total / $parPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $parPage;

        $items = $this->db->fetchAll(
            'SELECT a.id, a.created_at, a.action, a.acteur_id, a.cible_type, a.cible_id, a.detail, a.ip_hash,
                    ac.nom AS acteur_nom, ac.email AS acteur_email, ci.nom AS cible_nom'
            . $from . $conditions
            . ' ORDER BY a.created_at DESC, a.id DESC LIMIT ' . (int) $parPage . ' OFFSET ' . (int) $offset,
            $params
        );

        return ['items' => $items, 'page' => $page, 'pages' => $pages, 'total' => $total];
    }
}
