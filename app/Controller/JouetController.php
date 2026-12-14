<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\JouetService;
use App\Utils\ClientService;
use App\Utils\AuditService;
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
    private $audit;

    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        JouetService $jouets,
        Csrf $csrf,
        ClientService $clients,
        AuditService $audit
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->jouets = $jouets;
        $this->csrf = $csrf;
        $this->clients = $clients;
        $this->audit = $audit;
    }

    public function index(): void
    {
        $query = $this->app->request()->query;

        $page = (int) ($query['page'] ?? 1);
        $estAdmin = $this->estAdmin();
        // Un client ne peut filtrer que sur « en stock » ; « rupture » est réservé à l'admin
        $dispoAutorisee = $estAdmin ? ['stock', 'rupture'] : ['stock'];

        $filtres = [
            'q' => trim((string) ($query['q'] ?? '')),
            'categories' => array_map('intval', array_filter((array) ($query['categories'] ?? []), 'is_numeric')),
            'ages' => array_values(array_intersect((array) ($query['ages'] ?? []), array_keys(JouetService::TRANCHES_AGE))),
            'prix_min' => is_numeric($query['prix_min'] ?? null) ? (float) $query['prix_min'] : null,
            'prix_max' => is_numeric($query['prix_max'] ?? null) ? (float) $query['prix_max'] : null,
            'dispo' => array_values(array_intersect((array) ($query['dispo'] ?? []), $dispoAutorisee)),
            // Lien depuis l'alerte de stock bas du tableau de bord (réservé à l'admin)
            'stock_max' => ($estAdmin && is_numeric($query['stock_max'] ?? null)) ? (int) $query['stock_max'] : null,
        ];

        // Tri : la clé vient de l'URL mais seule une clé de la liste blanche passe
        $tri = (string) ($query['sort'] ?? 'nom');
        if (!isset(JouetService::TRIS[$tri])) {
            $tri = 'nom';
        }
        $ordre = (($query['dir'] ?? 'asc') === 'desc') ? 'desc' : 'asc';

        $liste = $this->jouets->lister($page, JouetService::PAR_PAGE, $tri, $ordre, $filtres);

        // Filtres actifs seulement : sert à garder les filtres dans les liens de pagination
        $filtresActifs = array_filter($filtres, fn($v) => $v !== null && $v !== '' && $v !== []);
        // Tri ajouté : il reste dans l'adresse quand on change de page
        $params = $filtresActifs + ['sort' => $tri, 'dir' => $ordre];

        $this->render('jouets/index', [
            'jouets' => $liste['items'],
            'page' => $liste['page'],
            'pages' => $liste['pages'],
            'total' => $liste['total'],
            'filtres' => $filtres,
            'params' => $params,
            'a_filtres' => $filtresActifs !== [],
            'tri' => $tri,
            'ordre' => $ordre,
            'categories' => $this->jouets->categories(),
            'is_admin' => $estAdmin,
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
        if (!$this->exigerAdmin())
            return;

        $this->formulaire([], [], 'Ajouter un jouet', 'jouets', true);
    }

    public function creer(): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf())
            return;

        $data = $this->formData();
        $errors = $this->jouets->valider($data);

        if ($errors !== []) {
            $this->formulaire($data, $errors, 'Ajouter un jouet', 'jouets', true);
            return;
        }

        $id = $this->jouets->creer($data);
        $this->session->set('flash_succes', 'Le jouet a été ajouté avec succès.');
        $this->redirect('jouets/' . $id);
    }

    public function modifierForm($id): void
    {
        if (!$this->exigerAdmin())
            return;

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
        if (!$this->exigerAdmin() || !$this->verifierCsrf())
            return;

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
        $this->session->set('flash_succes', 'Le jouet a été modifié avec succès.');
        $this->redirect('jouets/' . $jouet['id']);
    }

    public function supprimerForm($id): void
    {
        if (!$this->exigerAdmin())
            return;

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
        if (!$this->exigerAdmin() || !$this->verifierCsrf())
            return;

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
        $this->audit->enregistrer('jouet_supprime', (int) $this->session->get('client_id'), 'jouet', $jouet['id']);
        $this->session->set('flash_succes', 'Le jouet a été déplacé dans la corbeille.');
        $this->redirect('jouets');
    }

    public function corbeille(): void
    {
        if (!$this->exigerAdmin())
            return;

        $this->render('jouets/corbeille', [
            'jouets' => $this->jouets->listerSupprimes(),
        ]);
    }

    public function restaurer($id): void
    {
        if (!$this->exigerAdmin())
            return;

        if (!$this->verifierCsrf()) {
            $this->redirect('jouets/corbeille');
            return;
        }

        if ($this->jouets->categorieEnCorbeille((int) $id)) {
            $this->session->set('flash_erreur', 'Restaurez d\'abord la catégorie de ce jouet.');
            $this->redirect('jouets/corbeille');
            return;
        }

        if ($this->jouets->restaurer((int) $id)) {
            $this->audit->enregistrer('jouet_restaure', (int) $this->session->get('client_id'), 'jouet', (int) $id);
        }

        $this->session->set('flash_succes', 'Le jouet a été restauré avec succès.');
        $this->redirect('jouets/corbeille');
    }

    public function supprimerDefinitivement($id): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf())
            return;

        if (!$this->jouets->supprimerDefinitivement((int) $id)) {
            $this->app->halt(409, 'Suppression définitive impossible : ce jouet est encore lié à un panier ou à une commande.');
            return;
        }

        $this->audit->enregistrer('jouet_supprime_definitivement', (int) $this->session->get('client_id'), 'jouet', (int) $id);
        $this->session->set('flash_succes', 'Le jouet a été supprimé définitivement.');
        $this->redirect('jouets/corbeille');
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

        $data['flash_succes'] = $this->session->get('flash_succes');
        $data['flash_erreur'] = $this->session->get('flash_erreur');

        $this->session->delete('flash_succes');
        $this->session->delete('flash_erreur');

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
