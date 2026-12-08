<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\ClientService;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\JouetService;
use flight\Engine;
use flight\Session;

/**
 * Catalogue des jouets : liste paginée, détail, création, modification
 * et suppression avec confirmation. Création, modification et suppression
 * sont réservées aux administrateurs et protégées par un jeton CSRF.
 * La liste et le détail sont publics.
 */
class JouetController
{
    private const CHAMPS = ['nom', 'reference', 'description', 'prix', 'stock', 'image', 'categorie_id'];

    /** @var Engine<object> */
    private $app;

    /** @var Config */
    private $config;

    /** @var Session */
    private $session;

    /** @var JouetService */
    private $jouets;

    /** @var Csrf */
    private $csrf;

    /** @var ClientService */
    private $clients;

    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app, Config $config, Session $session, JouetService $jouets, Csrf $csrf, ClientService $clients)
    {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->jouets = $jouets;
        $this->csrf = $csrf;
        $this->clients = $clients;
    }

    public function index(): void
    {
        $page = (int) ($this->app->request()->query['page'] ?? 1);
        $liste = $this->jouets->lister($page);

        $this->render('jouets/index', [
            'jouets' => $liste['items'],
            'page' => $liste['page'],
            'pages' => $liste['pages'],
            'total' => $liste['total'],
        ]);
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $jouet = $this->jouets->trouver((int) $id);
        if ($jouet === null) {
            $this->introuvable();
            return;
        }

        $this->render('jouets/show', ['jouet' => $jouet]);
    }

    public function nouveau(): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $this->formulaire([], [], 'Ajouter un jouet', 'jouets');
    }

    public function creer(): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf()) {
            return;
        }

        $data = $this->formData();
        $errors = $this->jouets->valider($data);

        if ($errors !== []) {
            $this->formulaire($data, $errors, 'Ajouter un jouet', 'jouets');
            return;
        }

        $id = $this->jouets->creer($data);
        $this->redirect('jouets/' . $id);
    }

    /**
     * @param string|int $id
     */
    public function modifierForm($id): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $jouet = $this->jouets->trouver((int) $id);
        if ($jouet === null) {
            $this->introuvable();
            return;
        }

        $this->formulaire($jouet, [], 'Modifier « ' . $jouet['nom'] . ' »', 'jouets/' . $jouet['id'] . '/modifier');
    }

    /**
     * @param string|int $id
     */
    public function modifier($id): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf()) {
            return;
        }

        $jouet = $this->jouets->trouver((int) $id);
        if ($jouet === null) {
            $this->introuvable();
            return;
        }

        $data = $this->formData();
        $errors = $this->jouets->valider($data);

        if ($errors !== []) {
            $this->formulaire($data, $errors, 'Modifier « ' . $jouet['nom'] . ' »', 'jouets/' . $jouet['id'] . '/modifier');
            return;
        }

        $this->jouets->modifier($jouet['id'], $data);
        $this->redirect('jouets/' . $jouet['id']);
    }

    /**
     * Page de confirmation avant suppression.
     *
     * @param string|int $id
     */
    public function supprimerForm($id): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $jouet = $this->jouets->trouver((int) $id);
        if ($jouet === null) {
            $this->introuvable();
            return;
        }

        $this->render('jouets/supprimer', [
            'jouet' => $jouet,
            'bloque' => $this->jouets->estDansUnPanier($jouet['id']),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function supprimer($id): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf()) {
            return;
        }

        $jouet = $this->jouets->trouver((int) $id);
        if ($jouet === null) {
            $this->introuvable();
            return;
        }

        if (!$this->jouets->supprimer($jouet['id'])) {
            $this->render('jouets/supprimer', ['jouet' => $jouet, 'bloque' => true]);
            return;
        }

        $this->redirect('jouets');
    }

    /**
     * @param array<string,mixed> $jouet
     * @param array<string,string> $errors
     */
    private function formulaire(array $jouet, array $errors, string $titre, string $action): void
    {
        $this->render('jouets/form', [
            'jouet' => $jouet,
            'errors' => $errors,
            'categories' => $this->jouets->categories(),
            'titre' => $titre,
            'action' => $action,
        ]);
    }

    /**
     * @param array<string,mixed> $data
     */
    private function render(string $template, array $data): void
    {
        $data['csrf_token'] = $this->csrf->token();
        $data['admin'] = $this->estAdmin();
        $this->app->render($template, $data);
    }

    private function estAdmin(): bool
    {
        $id = $this->session->get('client_id');
        if ($id === null) {
            return false;
        }
        $client = $this->clients->trouver((int) $id);
        return $client !== null && $client['role'] === 'admin';
    }

    private function introuvable(): void
    {
        $this->app->response()->status(404);
        $this->render('erreurs/404', ['message' => "Ce jouet n'existe pas."]);
    }

    private function redirect(string $path): void
    {
        $this->app->redirect($this->config->baseUrl() . $path);
    }

    /**
     * Connecté et administrateur, sinon redirection (non connecté) ou 403.
     */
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

    private function verifierCsrf(): bool
    {
        $envoye = (string) ($this->app->request()->data['csrf_token'] ?? '');
        if (!$this->csrf->verifier($envoye)) {
            $this->app->halt(403, 'Formulaire expiré ou invalide. Rechargez la page.');
            return false;
        }
        return true;
    }

    /**
     * @return array<string,string>
     */
    private function formData(): array
    {
        $request = $this->app->request();
        $out = [];
        foreach (self::CHAMPS as $champ) {
            $out[$champ] = (string) ($request->data[$champ] ?? '');
        }
        return $out;
    }
}
