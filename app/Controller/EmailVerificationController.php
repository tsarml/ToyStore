<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\EmailVerificationService;
use flight\Engine;
use flight\Session;

class EmailVerificationController
{
    private Engine $app;
    private Config $config;
    private Session $session;
    private EmailVerificationService $verification;

    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        EmailVerificationService $verification
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->verification = $verification;
    }

    public function verifier(): void
    {
        $token = trim((string) ($_GET['token'] ?? ''));

        if ($token === '') {
            $this->app->render('clients/verification-email', [
                'success' => false,
                'message' => 'Le lien de vérification est invalide.',
                'csrf_token' => $this->csrfToken(),
            ]);
            return;
        }

        $success = $this->verification->verifier($token);

        $this->app->render('clients/verification-email', [
            'success' => $success,
            'message' => $success
                ? 'Votre adresse e-mail a été vérifiée avec succès.'
                : 'Ce lien est invalide, expiré ou a déjà été utilisé.',
            'csrf_token' => $this->csrfToken(),
        ]);
    }

    public function renvoyer(): void
    {
        $this->verifierCsrf();

        $email = strtolower(trim(
            (string) ($this->app->request()->data['email'] ?? '')
        ));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->app->render('clients/renvoyer-verification', [
                'error' => 'Veuillez saisir une adresse e-mail valide.',
                'success' => null,
                'old' => ['email' => $email],
                'csrf_token' => $this->csrfToken(),
            ]);
            return;
        }

        $token = $this->verification->renvoyer(
            $email,
            (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')
        );

        if ($token !== null) {
            $this->enregistrerEmail($email, $token);
        }

        // Réponse identique pour éviter de révéler l'existence d'un compte.
        $this->app->render('clients/renvoyer-verification', [
            'error' => null,
            'success' => 'Si un compte non vérifié correspond à cette adresse, un nouveau lien sera envoyé.',
            'old' => [],
            'csrf_token' => $this->csrfToken(),
        ]);
    }

    private function enregistrerEmail(string $email, string $token): void
    {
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
            'expiration' => date(
                'Y-m-d H:i:s',
                time() + 1800
            ),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        file_put_contents(
            $logDir . '/email_verification.log',
            $ligne . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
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

    public function renvoyerForm(): void
{
    $this->app->render('clients/renvoyer-verification', [
        'error' => null,
        'success' => null,
        'old' => [],
        'csrf_token' => $this->csrfToken(),
    ]);
}
}