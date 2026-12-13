<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\PasswordResetService;
use flight\Engine;
use flight\Session;

class PasswordResetController
{
    private Engine $app;
    private Config $config;
    private Session $session;
    private PasswordResetService $reset;

    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        PasswordResetService $reset
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->reset = $reset;
    }

    /**
     * Page de demande.
     */
    public function demandeForm(): void
    {
        $this->render('clients/mot-de-passe-oublie', [
            'error' => null,
            'success' => null,
            'old' => [],
        ]);
    }

    /**
     * Traitement de la demande.
     */
    public function demander(): void
    {
        $this->verifierCsrf();

        $email = strtolower(trim(
            (string) ($this->app->request()->data['email'] ?? '')
        ));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->render('clients/mot-de-passe-oublie', [
                'error' => 'Veuillez saisir une adresse e-mail valide.',
                'success' => null,
                'old' => ['email' => $email],
            ]);
            return;
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

        $token = $this->reset->demander($email, $ip);

        // Envoi simulé : le lien est enregistré dans app/log.
        if ($token !== null) {
            $lien = $this->config->baseUrl()
                . 'reinitialiser-mot-de-passe?token='
                . rawurlencode($token);

            $logDir = dirname(__DIR__) . '/log';

            if (!is_dir($logDir)) {
                mkdir($logDir, 0775, true);
            }

            $ligne = json_encode([
                'date' => date('Y-m-d H:i:s'),
                'email' => $email,
                'lien' => $lien,
                'expiration' => date(
                    'Y-m-d H:i:s',
                    time() + 1800
                ),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $resultat = file_put_contents(
                $logDir . '/password_reset.log',
                $ligne . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );

            if ($resultat === false) {
                error_log('Impossible d’écrire le journal de réinitialisation.');
            }
        }

        // Même réponse si le compte existe ou non,
        // ou si la limite de demandes a été atteinte.
        $this->render('clients/mot-de-passe-oublie', [
            'error' => null,
            'success' => 'Si un compte correspond à cette adresse, un lien de réinitialisation sera envoyé.',
            'old' => [],
        ]);
    }

    /**
     * Affichage du formulaire de nouveau mot de passe.
     */
    public function reinitialisationForm(): void
    {
        $token = trim((string) ($_GET['token'] ?? ''));

        $this->render('clients/reinitialiser-mot-de-passe', [
            'token' => $token,
            'valide' => $this->reset->jetonValide($token),
            'errors' => [],
        ]);
    }

    /**
     * Traitement du nouveau mot de passe.
     */
    public function reinitialiser(): void
    {
        $this->verifierCsrf();

        $data = $this->app->request()->data;

        $token = trim((string) ($data['token'] ?? ''));
        $motDePasse = (string) ($data['mot_de_passe'] ?? '');
        $confirmation = (string) ($data['confirmation'] ?? '');

        $errors = [];

        if (strlen($motDePasse) < 8) {
            $errors['mot_de_passe'] =
                'Le mot de passe doit contenir au moins 8 caractères.';
        } elseif ($motDePasse !== $confirmation) {
            $errors['confirmation'] =
                'Les mots de passe ne correspondent pas.';
        }

        if (!$this->reset->jetonValide($token)) {
            $errors['token'] =
                'Ce lien est invalide, expiré ou a déjà été utilisé.';
        }

        if ($errors !== []) {
            $this->render('clients/reinitialiser-mot-de-passe', [
                'token' => $token,
                'valide' => $this->reset->jetonValide($token),
                'errors' => $errors,
            ]);
            return;
        }

        if (!$this->reset->reinitialiser($token, $motDePasse)) {
            $this->render('clients/reinitialiser-mot-de-passe', [
                'token' => '',
                'valide' => false,
                'errors' => [
                    'token' => 'Ce lien est invalide, expiré ou a déjà été utilisé.',
                ],
            ]);
            return;
        }

        $this->session->regenerate(true);

        $this->app->render(
            'clients/reinitialiser-mot-de-passe',
            [
                'csrf_token' => $this->csrfToken(),
                'token' => '',
                'valide' => false,
                'errors' => [],
                'success' => 'Votre mot de passe a été réinitialisé avec succès.',
            ]
        );
    }

    private function render(string $template, array $data): void
    {
        $data['csrf_token'] = $this->csrfToken();
        $this->app->render($template, $data);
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

        if (
            !is_string($expected)
            || $expected === ''
            || !hash_equals($expected, $sent)
        ) {
            $this->app->halt(
                403,
                'Formulaire expiré ou invalide. Rechargez la page.'
            );
        }
    }
}