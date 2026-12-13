<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\PanierService;
use flight\Engine;
use flight\Session;
use InvalidArgumentException;
use RuntimeException;

class PanierController
{
    private $app;
    private $config;
    private $session;
    private $panier;
    private $csrf;

    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        PanierService $panier,
        Csrf $csrf
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->panier = $panier;
        $this->csrf = $csrf;
    }

    public function index(): void
    {
        $clientId = $this->exigerConnexion();

        if ($clientId === null) {
            return;
        }

        $this->afficherPanier();
    }

    public function ajouter(): void
    {
        $clientId = $this->exigerConnexion();

        if ($clientId === null || !$this->verifierCsrf()) {
            return;
        }

        $data = $this->app->request()->data;

        $jouetId = (int) ($data['jouet_id'] ?? 0);
        $quantite = (int) ($data['quantite'] ?? 1);

        try {
            $this->panier->ajouter($clientId, $jouetId, $quantite);
            $this->session->set('flash_succes', 'Le jouet a été ajouté au panier.');
            $this->redirect('panier');
        } catch (InvalidArgumentException | RuntimeException $e) {
            $this->afficherPanier($e->getMessage());
        }
    }

    public function modifier(): void
    {
        $clientId = $this->exigerConnexion();

        if ($clientId === null || !$this->verifierCsrf()) {
            return;
        }

        $data = $this->app->request()->data;

        $jouetId = (int) ($data['jouet_id'] ?? 0);
        $quantite = (int) ($data['quantite'] ?? 0);

        try {
            $this->panier->modifierQuantite($clientId, $jouetId, $quantite);
            $this->session->set('flash_succes', 'La quantité a été mise à jour.');
            $this->redirect('panier');
        } catch (InvalidArgumentException | RuntimeException $e) {
            $this->afficherPanier($e->getMessage());
        }
    }

    public function retirer(): void
    {
        $clientId = $this->exigerConnexion();

        if ($clientId === null || !$this->verifierCsrf()) {
            return;
        }

        $data = $this->app->request()->data;
        $jouetId = (int) ($data['jouet_id'] ?? 0);

        $this->panier->retirer($clientId, $jouetId);

        $this->session->set('flash_succes', 'Le jouet a été retiré du panier.');
        $this->redirect('panier');
    }

    private function afficherPanier(?string $error = null): void
    {
        $clientId = (int) $this->session->get('client_id');

        $flashSucces = $this->session->get('flash_succes');
        $flashErreur = $this->session->get('flash_erreur');

        $this->session->delete('flash_succes');
        $this->session->delete('flash_erreur');

        $this->app->render('panier/index', [
            'articles' => $this->panier->contenu($clientId),
            'total' => $this->panier->total($clientId),
            'error' => $error,
            'csrf_token' => $this->csrf->token(),
            'flash_succes' => $flashSucces,
            'flash_erreur' => $flashErreur,
        ]);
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

    private function verifierCsrf(): bool
    {
        $envoye = (string) ($this->app->request()->data['csrf_token'] ?? '');

        if (!$this->csrf->verifier($envoye)) {
            $this->app->halt(403, 'Formulaire expiré ou invalide. Rechargez la page.');
            return false;
        }

        return true;
    }

    private function redirect(string $path): void
    {
        $this->app->redirect($this->config->baseUrl() . $path);
    }
}