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

class CommandeController
{
    private $app;
    private $config;
    private $session;
    private $commandes;
    private $panier;
    private $csrf;

    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        CommandeService $commandes,
        PanierService $panier,
        Csrf $csrf
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->commandes = $commandes;
        $this->panier = $panier;
        $this->csrf = $csrf;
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

        $this->app->render('commandes/historique', [
            'commandes' => $this->commandes->listerPourClient($clientId),
        ]);
    }

    public function detail($id): void
    {
        $clientId = $this->exigerConnexion();

        if ($clientId === null) {
            return;
        }

        $donnees = $this->commandes->details((int) $id, $clientId);

        if ($donnees === null) {
            $this->app->halt(404, 'Commande introuvable.');
            return;
        }

        $this->app->render('commandes/detail', $donnees);
    }
}