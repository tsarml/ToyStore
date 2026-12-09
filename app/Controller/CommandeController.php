<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\CommandeService;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\PanierService;
use flight\Engine;
use flight\Session;
use InvalidArgumentException;
use RuntimeException;

use App\Utils\ClientService;

class CommandeController
{
    private $app;
    private $config;
    private $session;
    private $commandes;
    private $panier;
    private $csrf;
    private $clients;

    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        CommandeService $commandes,
        PanierService $panier,
        Csrf $csrf,
        ClientService $clients
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->commandes = $commandes;
        $this->panier = $panier;
        $this->csrf = $csrf;
        $this->clients = $clients;
    }

    public function paiement(): void
    {
        $clientId = $this->exigerConnexion();

        if ($clientId === null) {
            return;
        }

        $articles = $this->panier->contenu($clientId);

        if ($articles === []) {
            $this->redirect('panier');
            return;
        }

        $this->app->render('commandes/paiement', [
            'articles' => $articles,
            'total' => $this->panier->total($clientId),
            'modes' => $this->commandes->modesPaiement(),
            'error' => null,
            'csrf_token' => $this->csrf->token(),
        ]);
    }

    public function creer(): void
    {
        $clientId = $this->exigerConnexion();

        if ($clientId === null) {
            return;
        }

        $data = $this->app->request()->data;
        $token = (string) ($data['csrf_token'] ?? '');

        if (!$this->csrf->verifier($token)) {
            $this->app->halt(403, 'Formulaire expiré ou invalide.');
            return;
        }

        $modePaiementId = (int) ($data['mode_paiement_id'] ?? 0);

        try {
            $commandeId = $this->commandes->creer(
                $clientId,
                $modePaiementId
            );

            $this->app->render('commandes/confirmation', [
                'commande_id' => $commandeId,
            ]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $articles = $this->panier->contenu($clientId);

            $this->app->render('commandes/paiement', [
                'articles' => $articles,
                'total' => $this->panier->total($clientId),
                'modes' => $this->commandes->modesPaiement(),
                'error' => $e->getMessage(),
                'csrf_token' => $this->csrf->token(),
            ]);
        }
    }

    private function exigerConnexion(): ?int
    {
        $id = $this->session->get('client_id');

        if ($id === null) {
            $this->redirect('connexion');
            return null;
        }

        return (int) $id;
    }

    private function redirect(string $path): void
    {
        $this->app->redirect($this->config->baseUrl() . $path);
    }


    public function historique(): void
    {
        $clientId = $this->exigerConnexion();

        if ($clientId === null) {
            return;
        }

        $client = $this->clients->trouver($clientId);

        $isAdmin = $client !== null && $client['role'] === 'admin';
        $query = $this->app->request()->query;

        $statut = (string) ($query['statut'] ?? '');
        if (!in_array($statut, CommandeService::STATUTS, true)) {
            $statut = '';
        }
        // Dates : seulement au format AAAA-MM-JJ, sinon ignorées
        $date = static function ($v): string {
            $v = (string) $v;
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? $v : '';
        };
        $filtres = [
            'statut'     => $statut,
            'date_debut' => $date($query['date_debut'] ?? ''),
            'date_fin'   => $date($query['date_fin'] ?? ''),
            'q'          => $isAdmin ? trim((string) ($query['q'] ?? '')) : '',
        ];

        $tri = (string) ($query['sort'] ?? 'id');
        if (!isset(CommandeService::TRIS[$tri])) {
            $tri = 'id';
        }
        $ordre = (($query['dir'] ?? 'desc') === 'asc') ? 'asc' : 'desc';

        $commandes = $this->commandes->lister($isAdmin ? null : $clientId, $filtres, $tri, $ordre);

        $filtresActifs = array_filter($filtres, fn($v) => $v !== '');

        $this->app->render('commandes/historique', [
            'commandes' => $commandes,
            'is_admin' => $isAdmin,
            'filtres' => $filtres,
            'a_filtres' => $filtresActifs !== [],
            'params' => $filtresActifs + ['sort' => $tri, 'dir' => $ordre],
            'tri' => $tri,
            'ordre' => $ordre,
            'statuts' => CommandeService::STATUTS,
        ]);
    }


    public function detail($id): void
    {
        $clientId = $this->exigerConnexion();

        if ($clientId === null) {
            return;
        }

        $client = $this->clients->trouver($clientId);

        $isAdmin = $client !== null && $client['role'] === 'admin';

        $donnees = $isAdmin
            ? $this->commandes->detailsAdmin((int) $id)
            : $this->commandes->details((int) $id, $clientId);

        if ($donnees === null) {
            $this->app->halt(404, 'Commande introuvable.');
            return;
        }

        $this->app->render('commandes/detail', array_merge($donnees, [
            'is_admin' => $isAdmin,
            'csrf_token' => $this->csrf->token(),
        ]));
    }


    private function exigerAdmin(): bool
    {
        $id = $this->session->get('client_id');

        if ($id === null) {
            $this->redirect('connexion');
            return false;
        }

        $client = $this->clients->trouver((int) $id);

        if ($client === null || $client['role'] !== 'admin') {
            $this->app->halt(403, 'Accès réservé aux administrateurs.');
            return false;
        }

        return true;
    }

    public function annuler($id): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $data = $this->app->request()->data;
        $token = (string) ($data['csrf_token'] ?? '');

        if (!$this->csrf->verifier($token)) {
            $this->app->halt(403, 'Formulaire expiré ou invalide.');
            return;
        }

        try {
            $this->commandes->annuler((int) $id);
            $this->app->redirect($this->config->baseUrl() . 'commandes');
        } catch (RuntimeException $e) {
            $this->app->halt(400, $e->getMessage());
        }
    }


    public function livrer($id): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $data = $this->app->request()->data;
        $token = (string) ($data['csrf_token'] ?? '');

        if (!$this->csrf->verifier($token)) {
            $this->app->halt(403, 'Formulaire expiré ou invalide.');
            return;
        }

        try {
            $this->commandes->marquerLivree((int) $id);
            $this->app->redirect($this->config->baseUrl() . 'commandes');
        } catch (RuntimeException $e) {
            $this->app->halt(400, $e->getMessage());
        }
    }
}
