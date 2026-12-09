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

        $commandes = $client !== null && $client['role'] === 'admin'
            ? $this->commandes->listerToutes()
            : $this->commandes->listerPourClient($clientId);

        $this->app->render('commandes/historique', [
            'commandes' => $commandes,
            'is_admin' => $client !== null && $client['role'] === 'admin',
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