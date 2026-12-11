<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\ClientService;
use App\Utils\Config;
use flight\Engine;
use flight\Session;

/**
 * Inscription, connexion, déconnexion et page "Mon compte" des clients.
 * Les formulaires sont protégés par un jeton CSRF stocké en session.
 */
class ClientController
{
    /** @var Engine<object> */
    private $app;

    /** @var Config */
    private $config;

    /** @var Session */
    private $session;

    /** @var ClientService */
    private $clients;

    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app, Config $config, Session $session, ClientService $clients)
    {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->clients = $clients;
    }

    public function inscriptionForm(): void
    {
        $this->render('clients/inscription', ['errors' => [], 'old' => []]);
    }

    public function inscription(): void
    {
        $this->verifierCsrf();

        $data = $this->formData(['nom', 'email', 'telephone', 'adresse', 'mot_de_passe', 'confirmation']);
        $errors = $this->clients->validerInscription($data);

        if ($errors !== []) {
            unset($data['mot_de_passe'], $data['confirmation']);
            $this->render('clients/inscription', ['errors' => $errors, 'old' => $data]);
            return;
        }

        $id = $this->clients->inscrire($data);
        $this->ouvrirSession($id);
        $this->redirect('compte');
    }

    public function connexionForm(): void
    {
        $this->render('clients/connexion', ['error' => null, 'old' => []]);
    }

    public function connexion(): void
    {
        $this->verifierCsrf();

        $data = $this->formData(['email', 'mot_de_passe']);
        $client = $this->clients->authentifier($data['email'], $data['mot_de_passe']);

        if ($client === null) {
            $this->render('clients/connexion', [
                'error' => 'E-mail ou mot de passe incorrect.',
                'old' => ['email' => $data['email']],
            ]);
            return;
        }

        $this->ouvrirSession($client['id'], (string) $client['role']);
        // La page d'accueil de l'administrateur est son tableau de bord
        $this->redirect($client['role'] === 'admin' ? 'tableau-de-bord' : 'compte');
    }

    public function deconnexion(): void
    {
        $this->verifierCsrf();
        $this->session->clear();
        $this->session->regenerate(true);
        $this->redirect('connexion');
    }

    public function compte(): void
    {
        $id = $this->session->get('client_id');
        $client = $id === null ? null : $this->clients->trouver((int) $id);

        if ($client === null) {
            $this->redirect('connexion');
            return;
        }

        $this->render('clients/compte', ['client' => $client]);
    }

    /**
     * @param array<string,mixed> $data
     */
    private function render(string $template, array $data): void
    {
        $data['csrf_token'] = $this->csrfToken();
        $this->app->render($template, $data);
    }

    private function redirect(string $path): void
    {
        $this->app->redirect($this->config->baseUrl() . $path);
    }

    private function ouvrirSession(int $clientId, string $role = 'client'): void
    {
        // Nouvel identifiant de session après connexion (anti fixation de session)
        $this->session->regenerate(true);
        $this->session->set('client_id', $clientId);
        // Sert seulement à adapter le menu : les droits sont revérifiés en base à chaque page admin
        $this->session->set('client_role', $role);
    }

    /**
     * @param array<int,string> $fields
     * @return array<string,string>
     */
    private function formData(array $fields): array
    {
        $request = $this->app->request();
        $out = [];
        foreach ($fields as $field) {
            $out[$field] = (string) ($request->data[$field] ?? '');
        }
        return $out;
    }

    private function csrfToken(): string
    {
        $token = $this->session->get('csrf_token');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set('csrf_token', $token);
        }
        return $token;
    }

    private function verifierCsrf(): void
    {
        $expected = $this->session->get('csrf_token');
        $sent = (string) ($this->app->request()->data['csrf_token'] ?? '');

        if (!is_string($expected) || $expected === '' || !hash_equals($expected, $sent)) {
            $this->app->halt(403, 'Formulaire expiré ou invalide. Rechargez la page.');
        }
    }
}
