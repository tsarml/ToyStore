<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuditService;
use App\Utils\ClientService;
use App\Utils\Config;
use flight\Engine;
use flight\Session;

/**
 * Écran /admin/journal : le journal des actions sensibles, réservé aux administrateurs.
 * Lecture seule : aucune action ne permet de modifier ni d'effacer une ligne.
 */
class JournalController
{
    /** @var Engine<object> */
    private $app;

    /** @var Config */
    private $config;

    /** @var Session */
    private $session;

    /** @var ClientService */
    private $clients;

    /** @var AuditService */
    private $audit;

    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app, Config $config, Session $session, ClientService $clients, AuditService $audit)
    {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->clients = $clients;
        $this->audit = $audit;
    }

    public function index(): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $q = $this->app->request()->query;
        $filtres = [
            'action' => (string) ($q['action'] ?? ''),
            'utilisateur' => trim((string) ($q['utilisateur'] ?? '')),
            'date_debut' => (string) ($q['date_debut'] ?? ''),
            'date_fin' => (string) ($q['date_fin'] ?? ''),
        ];

        $liste = $this->audit->lister($filtres, (int) ($q['page'] ?? 1));

        $this->app->render('journal/index', [
            'lignes' => $liste['items'],
            'page' => $liste['page'],
            'pages' => $liste['pages'],
            'total' => $liste['total'],
            'filtres' => $filtres,
            'actions' => AuditService::ACTIONS,
            'qs' => http_build_query(array_filter($filtres, static function ($v) {
                return $v !== '';
            })),
        ]);
    }

    /**
     * Connecté et administrateur, sinon redirection (non connecté) ou 403.
     */
    private function exigerAdmin(): bool
    {
        $id = $this->session->get('client_id');
        if ($id === null) {
            $this->app->redirect($this->config->baseUrl() . 'connexion');
            return false;
        }

        $client = $this->clients->trouver((int) $id);
        if ($client === null || $client['role'] !== 'admin') {
            $this->app->halt(403, 'Accès réservé aux administrateurs.');
            return false;
        }

        return true;
    }
}
