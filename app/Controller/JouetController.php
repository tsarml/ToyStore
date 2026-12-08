<?php

declare(strict_types=1);

namespace App\Controller;

<<<<<<< HEAD
=======
use App\Utils\ClientService;
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\JouetService;
use flight\Engine;
use flight\Session;
<<<<<<< HEAD

use App\Utils\ClientService;

class JouetController
{
=======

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
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
    private $app;
    private $config;
    private $session;
    private $jouets;
    private $csrf;

<<<<<<< HEAD
    private $clients;

    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        JouetService $jouets,
        Csrf $csrf,
        ClientService $clients
    ) {
=======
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
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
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
<<<<<<< HEAD
            'is_admin' => $this->estAdmin(),
=======
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
        ]);
    }

    public function show($id): void
    {
        $jouet = $this->jouets->trouver((int) $id);
<<<<<<< HEAD

=======
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
        if ($jouet === null) {
            $this->introuvable();
            return;
        }

<<<<<<< HEAD
        $this->render('jouets/show', [
            'jouet' => $jouet,
            'categorie' => $jouet['categorie'],
            'is_admin' => $this->estAdmin(),
        ]);
    }

    public function nouveau(): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $this->formulaire([], [], 'Ajouter un jouet', 'jouets', true);
    }

    public function creer(): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf()) {
            return;
        }

        $data = $this->formData();
        $errors = $this->jouets->valider($data);

        if ($errors !== []) {
            $this->formulaire($data, $errors, 'Ajouter un jouet', 'jouets', true);
            return;
        }

        $id = $this->jouets->creer($data);
        $this->redirect('jouets/' . $id);
    }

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

        $this->formulaire(
            $jouet,
            [],
            'Modifier ' . $jouet['nom'],
            'jouets/' . $jouet['id'] . '/modifier',
            false
        );
    }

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
            $data['id'] = $jouet['id'];

            $this->formulaire(
                $data,
                $errors,
                'Modifier ' . $jouet['nom'],
                'jouets/' . $jouet['id'] . '/modifier',
                false
            );
            return;
        }

        $this->jouets->modifier($jouet['id'], $data);
        $this->redirect('jouets/' . $jouet['id']);
    }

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

=======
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
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
    public function supprimer($id): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf()) {
            return;
        }

        $jouet = $this->jouets->trouver((int) $id);
<<<<<<< HEAD

=======
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
        if ($jouet === null) {
            $this->introuvable();
            return;
        }

<<<<<<< HEAD
        if ($this->jouets->supprimer($jouet['id'])) {
            $this->redirect('jouets');
            return;
        }

        $this->render('jouets/supprimer', [
            'jouet' => $jouet,
            'bloque' => true,
        ]);
    }

    private function formulaire(
        array $jouet,
        array $errors,
        string $titre,
        string $action,
        bool $creation
    ): void {
        $this->render('jouets/form', [
            'jouet' => $jouet,
            'errors' => $errors,
            'titre' => $titre,
            'action' => $action,
            'creation' => $creation,
            'categories' => $this->jouets->categories(),
        ]);
    }

    private function render(string $template, array $data): void
    {
        $data['csrf_token'] = $this->csrf->token();
        $this->app->render($template, $data);
    }

    private function introuvable(): void
    {
        $this->app->response()->status(404);
        $this->render('erreurs/404', [
            'message' => "Ce jouet n'existe pas.",
        ]);
=======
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
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
    }

    private function redirect(string $path): void
    {
        $this->app->redirect($this->config->baseUrl() . $path);
    }

<<<<<<< HEAD
    private function exigerAdmin(): bool
    {
        $id = $this->session->get('client_id');

=======
    /**
     * Connecté et administrateur, sinon redirection (non connecté) ou 403.
     */
    private function exigerAdmin(): bool
    {
        $id = $this->session->get('client_id');
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
        if ($id === null) {
            $this->redirect('connexion');
            return false;
        }

        $client = $this->clients->trouver((int) $id);
<<<<<<< HEAD

=======
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
        if ($client === null || $client['role'] !== 'admin') {
            $this->app->halt(403, 'Accès réservé aux administrateurs.');
            return false;
        }

        return true;
    }

    private function verifierCsrf(): bool
    {
        $envoye = (string) ($this->app->request()->data['csrf_token'] ?? '');
<<<<<<< HEAD

=======
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
        if (!$this->csrf->verifier($envoye)) {
            $this->app->halt(403, 'Formulaire expiré ou invalide. Rechargez la page.');
            return false;
        }
<<<<<<< HEAD

        return true;
    }

    private function formData(): array
    {
        $request = $this->app->request();

        $champs = [
            'nom',
            'reference',
            'description',
            'prix',
            'stock',
            'image',
            'categorie_id',
        ];

        $data = [];

        foreach ($champs as $champ) {
            $data[$champ] = (string) ($request->data[$champ] ?? '');
        }

        return $data;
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
}
=======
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
>>>>>>> 3f311668bc6a74e4b84bff182c705315903cbcf5
