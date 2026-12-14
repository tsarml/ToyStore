<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\ClientService;
use App\Utils\Config;
use flight\Engine;
use flight\Session;

use App\Utils\EmailVerificationService;

/**
 * Inscription, connexion, déconnexion et page "Mon compte" des clients
 * (profil et changement de mot de passe).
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

    private EmailVerificationService $verification;

    /**
     * @param Engine<object> $app
     */
    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        ClientService $clients,
        EmailVerificationService $verification
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->clients = $clients;
        $this->verification = $verification;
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

        $token = $this->verification->demanderInscription(
            $id,
            (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')
        );

        if ($token !== null) {
            $email = strtolower(trim($data['email']));
            $lien = $this->config->baseUrl()
                . 'verifier-email?token='
                . rawurlencode($token);

            $logDir = dirname(__DIR__) . '/log';

            if (!is_dir($logDir)) {
                mkdir($logDir, 0775, true);
            }

            $ligne = json_encode([
                'date' => date('Y-m-d H:i:s'),
                'email' => $email,
                'lien' => $lien,
                'expiration' => date('Y-m-d H:i:s', time() + 1800),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            file_put_contents(
                $logDir . '/email_verification.log',
                $ligne . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
        }

        $this->app->render('clients/inscription-terminee', [
            'email' => $data['email'],
            'csrf_token' => $this->csrfToken(),
        ]);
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

        if ($client['email_verified_at'] === null) {
            $this->render('clients/connexion', [
                'error' => 'Veuillez vérifier votre adresse e-mail avant de vous connecter.',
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
        $client = $this->clientConnecte();
        if ($client === null) {
            $this->redirect('connexion');
            return;
        }

        // Message affiché une seule fois après une modification réussie
        $succes = $this->session->get('flash_compte');
        $this->session->delete('flash_compte');

        $this->render('clients/compte', [
            'client' => $client,
            'succes' => $succes,
            'email_en_attente' => $this->verification->emailEnAttente($client['id']),
        ]);
    }

    public function modifierProfil(): void
    {
        $this->verifierCsrf();

        $client = $this->clientConnecte();
        if ($client === null) {
            $this->redirect('connexion');
            return;
        }

        // Liste blanche : tout autre champ envoyé (role, id...) est ignoré
        $data = $this->formData(['nom', 'email', 'mot_de_passe_actuel']);
        $errors = $this->clients->validerProfil($client['id'], $data);

        if ($errors !== []) {
            unset($data['mot_de_passe_actuel']);
            $this->render('clients/compte', [
                'client' => $client,
                'errors_profil' => $errors,
                'old' => $data,
            ]);
            return;
        }

        $this->clients->modifierProfil($client['id'], $data);

        if (
            strtolower(trim($data['email']))
            !== strtolower(trim($client['email']))
        ) {
            $token = $this->verification->demanderChangement(
                $client['id'],
                $data['email'],
                (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')
            );

            if ($token !== null) {
                $lien = $this->config->baseUrl()
                    . 'verifier-email?token='
                    . rawurlencode($token);

                $logDir = dirname(__DIR__) . '/log';

                if (!is_dir($logDir)) {
                    mkdir($logDir, 0775, true);
                }

                $ligne = json_encode([
                    'date' => date('Y-m-d H:i:s'),
                    'email' => strtolower(trim($data['email'])),
                    'lien' => $lien,
                    'expiration' => date('Y-m-d H:i:s', time() + 1800),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                file_put_contents(
                    $logDir . '/email_verification.log',
                    $ligne . PHP_EOL,
                    FILE_APPEND | LOCK_EX
                );

                $this->session->set(
                    'flash_compte',
                    'Votre nom a été modifié. Un lien de vérification a été envoyé à votre nouvelle adresse.'
                );
            } else {
                $this->session->set(
                    'flash_compte',
                    'Votre nom a été modifié, mais la demande de changement d’adresse n’a pas pu être créée. Réessayez plus tard.'
                );
            }
        } else {
            $this->session->set(
                'flash_compte',
                'Votre profil a été mis à jour.'
            );
        }
        $this->redirect('compte');
    }

    public function changerMotDePasse(): void
    {
        $this->verifierCsrf();

        $client = $this->clientConnecte();
        if ($client === null) {
            $this->redirect('connexion');
            return;
        }

        $data = $this->formData(['ancien_mot_de_passe', 'nouveau_mot_de_passe', 'confirmation']);
        $errors = $this->clients->validerChangementMotDePasse($client['id'], $data);

        if ($errors !== []) {
            $this->render('clients/compte', ['client' => $client, 'errors_mdp' => $errors]);
            return;
        }

        $this->clients->changerMotDePasse($client['id'], $data['nouveau_mot_de_passe']);
        $this->session->regenerate(true);
        $this->session->set('flash_compte', 'Votre mot de passe a été changé.');
        $this->redirect('compte');
    }

    /**
     * @return array<string,mixed>|null
     */
    private function clientConnecte(): ?array
    {
        $id = $this->session->get('client_id');

        return $id === null ? null : $this->clients->trouver((int) $id);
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
