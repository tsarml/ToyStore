<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\CategorieService;
use App\Utils\ClientService;
use App\Utils\AuditService;
use flight\Engine;
use flight\Session;

class CategorieController
{
    private $app;
    private $config;
    private $session;
    private $categories;
    private $csrf;
    private $clients;
    private $audit;

    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        CategorieService $categories,
        Csrf $csrf,
        ClientService $clients,
        AuditService $audit
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->categories = $categories;
        $this->csrf = $csrf;
        $this->clients = $clients;
        $this->audit = $audit;
    }

    public function index(): void
    {
        $page = (int) ($this->app->request()->query['page'] ?? 1);
        $liste = $this->categories->lister($page);

        $this->render('categories/index', [
            'categories' => $liste['items'],
            'page' => $liste['page'],
            'pages' => $liste['pages'],
            'total' => $liste['total'],
            'is_admin' => $this->estAdmin(),
        ]);
    }

    public function nouveau(): void
    {
        if (!$this->exigerAdmin())
            return;

        $this->formulaire([], [], 'Ajouter une catégorie', 'categories', true);
    }

    public function creer(): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf())
            return;

        $data = $this->formData();
        $errors = $this->categories->valider($data);

        if ($errors !== []) {
            $this->formulaire(
                $data,
                $errors,
                'Ajouter une catégorie',
                'categories',
                true
            );
            return;
        }

        $this->categories->creer($data);

        $this->session->set('flash_succes', 'La catégorie a été ajoutée avec succès.');
        $this->redirect('categories');
    }

    public function modifierForm($id): void
    {
        if (!$this->exigerAdmin())
            return;

        $categorie = $this->categories->trouver((int) $id);

        if ($categorie === null) {
            $this->introuvable();
            return;
        }

        $this->formulaire(
            $categorie,
            [],
            'Modifier ' . $categorie['nom'],
            'categories/' . $categorie['id'] . '/modifier',
            false
        );
    }

    public function modifier($id): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf())
            return;

        $categorie = $this->categories->trouver((int) $id);

        if ($categorie === null) {
            $this->introuvable();
            return;
        }

        $data = $this->formData();
        $errors = $this->categories->valider($data, $categorie['id']);

        if ($errors !== []) {
            $data['id'] = $categorie['id'];

            $this->formulaire(
                $data,
                $errors,
                'Modifier ' . $categorie['nom'],
                'categories/' . $categorie['id'] . '/modifier',
                false
            );
            return;
        }

        $this->categories->modifier($categorie['id'], $data);

        $this->session->set('flash_succes', 'La catégorie a été modifiée avec succès.');
        $this->redirect('categories');
    }

    public function supprimerForm($id): void
    {
        if (!$this->exigerAdmin())
            return;

        $categorie = $this->categories->trouver((int) $id);

        if ($categorie === null) {
            $this->introuvable();
            return;
        }

        $this->render('categories/supprimer', [
            'categorie' => $categorie,
            'bloque' => $this->categories->contientDesJouets($categorie['id']),
        ]);
    }

    public function supprimer($id): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf())
            return;

        $categorie = $this->categories->trouver((int) $id);

        if ($categorie === null) {
            $this->introuvable();
            return;
        }

        if (!$this->categories->supprimer($categorie['id'])) {
            $this->render('categories/supprimer', [
                'categorie' => $categorie,
                'bloque' => true,
            ]);
            return;
        }

        $this->audit->enregistrer('categorie_supprimee', (int) $this->session->get('client_id'), 'categorie', $categorie['id']);
        $this->session->set('flash_succes', 'La catégorie a été déplacée dans la corbeille.');
        $this->redirect('categories');
    }

    public function corbeille(): void
    {
        if (!$this->exigerAdmin())
            return;

        $this->render('categories/corbeille', [
            'categories' => $this->categories->listerSupprimees(),
        ]);
    }

    public function restaurer($id): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf())
            return;

        if ($this->categories->restaurer((int) $id)) {
            $this->audit->enregistrer('categorie_restauree', (int) $this->session->get('client_id'), 'categorie', (int) $id);
            $this->session->set('flash_succes', 'La catégorie a été restaurée avec succès.');
        }

        $this->redirect('categories/corbeille');
    }

    public function supprimerDefinitivement($id): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf())
            return;

        if (!$this->categories->supprimerDefinitivement((int) $id)) {
            $this->app->halt(409, 'Suppression définitive impossible : des jouets sont encore liés à cette catégorie.');
            return;
        }

        $this->audit->enregistrer('categorie_supprimee_definitivement', (int) $this->session->get('client_id'), 'categorie', (int) $id);
        $this->session->set('flash_succes', 'La catégorie a été supprimée définitivement.');
        $this->redirect('categories/corbeille');

    }


    private function formulaire(
        array $categorie,
        array $errors,
        string $titre,
        string $action,
        bool $creation
    ): void {
        $this->render('categories/form', [
            'categorie' => $categorie,
            'errors' => $errors,
            'titre' => $titre,
            'action' => $action,
            'creation' => $creation,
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
            'message' => "Cette catégorie n'existe pas.",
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

        return [
            'nom' => (string) ($request->data['nom'] ?? ''),
        ];
    }
}