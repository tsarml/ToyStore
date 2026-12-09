<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\JouetService;
use App\Utils\ClientService;
use flight\Engine;
use flight\Session;

class JouetController
{
    private $app;
    private $config;
    private $session;
    private $jouets;
    private $csrf;
    private $clients;

    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        JouetService $jouets,
        Csrf $csrf,
        ClientService $clients
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->jouets = $jouets;
        $this->csrf = $csrf;
        $this->clients = $clients;
    }

    public function index(): void
    {
        $query = $this->app->request()->query;

        $page = (int) ($query['page'] ?? 1);

        $filtres = [
            'q'          => trim((string) ($query['q'] ?? '')),
            'categories' => array_map('intval', array_filter((array) ($query['categories'] ?? []), 'is_numeric')),
            'ages'       => array_values(array_intersect((array) ($query['ages'] ?? []), array_keys(JouetService::TRANCHES_AGE))),
            'prix_min'   => is_numeric($query['prix_min'] ?? null) ? (float) $query['prix_min'] : null,
            'prix_max'   => is_numeric($query['prix_max'] ?? null) ? (float) $query['prix_max'] : null,
            'dispo'      => array_values(array_intersect((array) ($query['dispo'] ?? []), ['stock', 'rupture'])),
        ];

        $liste = $this->jouets->lister($page, JouetService::PAR_PAGE, 'nom', 'asc', $filtres);

        // Filtres actifs seulement : sert à garder les filtres dans les liens de pagination
        $params = array_filter($filtres, fn($v) => $v !== null && $v !== '' && $v !== []);

        $this->render('jouets/index', [
            'jouets'     => $liste['items'],
            'page'       => $liste['page'],
            'pages'      => $liste['pages'],
            'total'      => $liste['total'],
            'filtres'    => $filtres,
            'params'     => $params,
            'categories' => $this->jouets->categories(),
            'is_admin'   => $this->estAdmin(),
        ]);
    }

    public function suggestions(): void
    {
        $q = (string) ($this->app->request()->query['q'] ?? '');
        $this->app->json($this->jouets->suggestions($q));
    }

    public function show($id): void
    {
        $jouet = $this->jouets->trouver((int) $id);

        if ($jouet === null) {
            $this->introuvable();
            return;
        }

        $this->render('jouets/show', [
            'jouet' => $jouet,
            'categorie' => $jouet['categorie'],
            'is_admin' => $this->estAdmin(),
        ]);
    }

    public function nouveau(): void
    {
        if (!$this->exigerAdmin()) return;

        $this->formulaire([], [], 'Ajouter un jouet', 'jouets', true);
    }

    public function creer(): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf()) return;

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
        if (!$this->exigerAdmin()) return;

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
        if (!$this->exigerAdmin() || !$this->verifierCsrf()) return;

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
        if (!$this->exigerAdmin()) return;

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

    public function supprimer($id): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf()) return;

        $jouet = $this->jouets->trouver((int) $id);

        if ($jouet === null) {
            $this->introuvable();
            return;
        }

        if (!$this->jouets->supprimer($jouet['id'])) {
            $this->render('jouets/supprimer', [
                'jouet' => $jouet,
                'bloque' => true,
            ]);
            return;
        }

        $this->redirect('jouets');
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
    }

    private function redirect(string $path): void
    {
        $this->app->redirect($this->config->baseUrl() . $path);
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
}
