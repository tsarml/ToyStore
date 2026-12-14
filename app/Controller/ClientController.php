<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuditService;
use App\Utils\ClientService;
use App\Utils\Config;
use App\Utils\EmailVerificationService;
use flight\Engine;
use flight\Session;

/**
 * Inscription, connexion, déconnexion et page "Mon compte" des clients
 * (informations, photo, mode de paiement préféré et mot de passe).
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

    /** @var EmailVerificationService */
    private $verification;

    /** @var AuditService */
    private $audit;

    /**
     * @param Engine<object> $app
     */
    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        ClientService $clients,
        EmailVerificationService $verification,
        AuditService $audit
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->clients = $clients;
        $this->verification = $verification;
        $this->audit = $audit;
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
        $email = strtolower(trim($data['email']));
        $envoye = $this->envoyerVerification($id, $email);

        $this->ouvrirSession($id);
        $this->session->set('flash_compte', $envoye
            ? 'Bienvenue ! Un lien de vérification a été envoyé à ' . $email . '. Vous pourrez commander dès que votre adresse sera confirmée.'
            : 'Bienvenue ! Utilisez « Renvoyer le lien » pour confirmer votre adresse e-mail.');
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
            // Journal : seulement le compte visé s'il existe. Ni le mot de passe, ni l'adresse tapée.
            $cible = $this->clients->idParEmail($data['email']);
            $this->audit->enregistrer(
                'connexion_echec',
                null,
                $cible === null ? null : 'client',
                $cible,
                $cible === null ? 'e-mail inconnu' : 'mot de passe incorrect'
            );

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
        $client = $this->clientConnecte();
        if ($client === null) {
            $this->redirect('connexion');
            return;
        }

        // Message affiché une seule fois après une modification réussie
        $succes = $this->session->get('flash_compte');
        $this->session->delete('flash_compte');

        $this->rendreCompte($client, ['succes' => $succes]);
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
        $data = $this->formData(['nom', 'telephone', 'adresse', 'email', 'email_secours', 'mot_de_passe_actuel']);
        $errors = $this->clients->validerProfil($client['id'], $data);

        $photo = $this->fichierPhoto();
        if ($photo !== null) {
            $erreurPhoto = $this->clients->validerPhoto($photo);
            if ($erreurPhoto !== null) {
                $errors['photo'] = $erreurPhoto;
            }
        }

        if ($errors !== []) {
            unset($data['mot_de_passe_actuel']);
            $this->rendreCompte($client, ['errors_profil' => $errors, 'old' => $data], 'informations');
            return;
        }

        if ($photo !== null) {
            $this->clients->enregistrerPhoto($client['id'], $photo, dirname(__DIR__, 2) . '/public/uploads/avatars');
        }
        $enAttente = $this->clients->modifierProfil($client['id'], $data);

        $message = 'Vos informations ont été enregistrées.';
        if ($enAttente !== null) {
            $message .= $this->envoyerVerification($client['id'], $enAttente)
                ? ' Un lien de confirmation a été envoyé à ' . $enAttente . ' : votre adresse actuelle reste utilisée jusqu’à la confirmation.'
                : ' Votre nouvelle adresse ' . $enAttente . ' reste à confirmer : utilisez « Renvoyer le lien » dans un instant.';
        }
        $this->session->set('flash_compte', $message);
        $this->redirect('compte#informations');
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
            $this->rendreCompte($client, ['errors_mdp' => $errors], 'securite');
            return;
        }

        $this->clients->changerMotDePasse($client['id'], $data['nouveau_mot_de_passe']);
        $this->session->regenerate(true);
        $this->session->set('flash_compte', 'Votre mot de passe a été changé.');
        $this->redirect('compte#securite');
    }

    public function modifierPaiementPrefere(): void
    {
        $this->verifierCsrf();

        $client = $this->clientConnecte();
        if ($client === null) {
            $this->redirect('connexion');
            return;
        }

        $data = $this->formData(['mode_paiement_id']);
        if (!$this->clients->definirModePaiementPrefere($client['id'], (int) $data['mode_paiement_id'])) {
            $this->rendreCompte($client, [
                'errors_paiement' => ['mode_paiement_id' => 'Choisissez un mode de paiement dans la liste.'],
            ], 'paiements');
            return;
        }

        $this->session->set('flash_compte', 'Votre mode de paiement préféré a été enregistré.');
        $this->redirect('compte#paiements');
    }

    /**
     * Page ouverte depuis le lien reçu par e-mail (aussi valable sans être connecté).
     */
    public function verifierEmail(): void
    {
        $token = trim((string) ($this->app->request()->query['token'] ?? ''));

        $this->render('clients/verification-email', [
            'resultat' => $this->verification->confirmer($token),
        ]);
    }

    public function renvoyerVerification(): void
    {
        $this->verifierCsrf();

        $client = $this->clientConnecte();
        if ($client === null) {
            $this->redirect('connexion');
            return;
        }

        $adresse = $this->verification->etat($client['id'])['a_verifier'];
        if ($adresse === null) {
            $this->session->set('flash_compte', 'Votre adresse e-mail est déjà vérifiée.');
            $this->redirect('compte');
            return;
        }

        if (!$this->envoyerVerification($client['id'], $adresse)) {
            $this->rendreCompte($client, [
                'erreur_verification' => 'Un lien a déjà été envoyé récemment. Patientez une minute avant d’en demander un autre (cinq envois par heure au maximum).',
            ]);
            return;
        }

        $this->session->set('flash_compte', 'Un nouveau lien a été envoyé à ' . $adresse . '.');
        $this->redirect('compte');
    }

    /**
     * Crée un lien de vérification et l'« envoie » (écrit dans app/log).
     * Retourne false si la limite d'envois est atteinte.
     */
    private function envoyerVerification(int $clientId, string $email): bool
    {
        $token = $this->verification->creerJeton($clientId, $email);
        if ($token === null) {
            return false;
        }

        $lien = $this->config->baseUrl() . 'verifier-email?token=' . rawurlencode($token);

        if (!$this->verification->journaliserEnvoi($email, $lien, dirname(__DIR__) . '/log')) {
            error_log('Impossible d’écrire le journal de vérification des e-mails.');
        }

        return true;
    }

    /**
     * @param array<string,mixed> $client
     * @param array<string,mixed> $extra Erreurs, anciennes valeurs, message de succès
     */
    private function rendreCompte(array $client, array $extra = [], string $section = 'commandes'): void
    {
        $this->render('clients/compte', $extra + [
            'client' => $client,
            'section' => $section,
            'verification' => $this->verification->etat($client['id']),
            'commandes' => $this->clients->commandesPourCompte($client['id']),
            'modes_utilises' => $this->clients->modesPaiementUtilises($client['id']),
            'modes_proposes' => $this->clients->modesPaiementProposes(),
        ]);
    }

    /**
     * La photo envoyée avec le formulaire, ou null si aucun fichier n'a été choisi.
     *
     * @return array<string,mixed>|null
     */
    private function fichierPhoto(): ?array
    {
        $files = $this->app->request()->files;
        $brut = is_object($files) && method_exists($files, 'getData') ? $files->getData() : (array) $files;
        $photo = $brut['photo'] ?? null;

        if (!is_array($photo) || (int) ($photo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        return $photo;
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
