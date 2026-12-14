<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuditService;
use App\Utils\ClientService;
use App\Utils\Config;
use App\Utils\Csrf;
use flight\Engine;
use flight\Session;

use App\Utils\EmailVerificationService;

/**
 * Gestion des clients (CRUD) réservée aux administrateurs :
 * liste paginée, détail, création, modification, suppression avec confirmation.
 */
class ClientAdminController
{
    private const CHAMPS = ['nom', 'email', 'telephone', 'adresse', 'role', 'mot_de_passe'];

    /** @var Engine<object> */
    private $app;

    /** @var Config */
    private $config;

    /** @var Session */
    private $session;

    /** @var ClientService */
    private $clients;

    /** @var Csrf */
    private $csrf;

    private EmailVerificationService $verification;
    private AuditService $audit;
    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app, Config $config, Session $session, ClientService $clients, Csrf $csrf, EmailVerificationService $verification, AuditService $audit)
    {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->clients = $clients;
        $this->csrf = $csrf;
        $this->verification = $verification;
        $this->audit = $audit;
    }

    public function index(): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $q = $this->app->request()->query;
        $filtres = [
            'nom' => trim((string) ($q['nom'] ?? '')),
            'date_debut' => (string) ($q['date_debut'] ?? ''),
            'date_fin' => (string) ($q['date_fin'] ?? ''),
            'prix_min' => (string) ($q['prix_min'] ?? ''),
            'prix_max' => (string) ($q['prix_max'] ?? ''),
        ];

        $liste = $this->clients->listerFiltres($filtres, (int) ($q['page'] ?? 1));

        $this->render('clients/admin/index', [
            'clients' => $liste['items'],
            'page' => $liste['page'],
            'pages' => $liste['pages'],
            'total' => $liste['total'],
            'filtres' => $filtres,
            'qs' => http_build_query(array_filter($filtres, static function ($v) {
                return $v !== '';
            })),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $client = $this->clients->trouver((int) $id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        $this->render('clients/admin/show', [
            'client' => $client,
            'commandes' => $this->clients->commandesDuClient((int) $id),
            'modes' => $this->clients->modesPaiementDuClient((int) $id),
            'lignes' => $this->clients->lignesDesCommandes((int) $id),
        ]);
    }

    public function nouveau(): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $this->formulaire(['role' => 'client'], [], 'Ajouter un client', 'clients', true);
    }

    public function creer(): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf()) {
            return;
        }

        $data = $this->formData();
        $errors = $this->clients->validerGestion($data);

        if ($errors !== []) {
            unset($data['mot_de_passe']);
            $this->formulaire($data, $errors, 'Ajouter un client', 'clients', true);
            return;
        }
        $id = $this->clients->creerGestion($data);

        if ($data['role'] === 'admin') {
            $this->audit->enregistrer('role_modifie', $this->acteurId(), 'client', (int) $id, 'création avec le rôle admin');
        }

        $token = $this->verification->demanderInscription(
            $id,
            (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')
        );

        if ($token !== null) {
            $this->enregistrerVerification(
                strtolower(trim($data['email'])),
                $token
            );
        }

        $this->session->set(
            'flash_succes',
            'Le client a été ajouté. Il devra vérifier son adresse e-mail pour se connecter.'
        );
        $this->redirect('clients/' . $id);
    }

    /**
     * @param string|int $id
     */
    public function modifierForm($id): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $client = $this->clients->trouver((int) $id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        $this->formulaire($client, [], 'Modifier ' . $client['nom'], 'clients/' . $client['id'] . '/modifier', false);
    }

    /**
     * @param string|int $id
     */
    public function modifier($id): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf()) {
            return;
        }

        $client = $this->clients->trouver((int) $id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        $data = $this->formData();

        // Un administrateur ne peut pas se retirer lui-même le rôle admin
        if ($client['id'] === (int) $this->session->get('client_id')) {
            $data['role'] = 'admin';
        }

        $errors = $this->clients->validerGestion($data, $client['id']);
        if ($errors !== []) {
            unset($data['mot_de_passe']);
            $data['id'] = $client['id'];
            $this->formulaire($data, $errors, 'Modifier ' . $client['nom'], 'clients/' . $client['id'] . '/modifier', false);
            return;
        }

        $emailChange = strtolower(trim($data['email']))
            !== strtolower(trim($client['email']));

        if ($emailChange) {
            $token = $this->verification->demanderChangement(
                $client['id'],
                $data['email'],
                (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')
            );

            if ($token === null) {
                $this->session->set(
                    'flash_erreur',
                    'Impossible de créer la demande de vérification. Vérifiez les limites d’envoi et réessayez.'
                );

                $this->redirect('clients/' . $client['id']);
                return;
            }

            $this->enregistrerVerification(
                strtolower(trim($data['email'])),
                $token
            );

            // L'ancienne adresse reste active jusqu'à vérification.
            $data['email'] = $client['email'];
        }

        $this->clients->modifier($client['id'], $data);

        if ($data['role'] !== $client['role']) {
            $this->audit->enregistrer('role_modifie', $this->acteurId(), 'client', $client['id'], $client['role'] . ' → ' . $data['role']);
        }

        $this->session->set(
            'flash_succes',
            $emailChange
            ? 'Les informations ont été modifiées. Le changement d’adresse sera appliqué après vérification.'
            : 'Le client a été modifié avec succès.'
        );
        $this->redirect('clients/' . $client['id']);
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

        $client = $this->clients->trouver((int) $id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        $this->render('clients/admin/supprimer', [
            'client' => $client,
            'raison' => $this->raisonBlocage($client['id']),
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

        $client = $this->clients->trouver((int) $id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        $raison = $this->raisonBlocage($client['id']);
        if ($raison === null && $this->clients->supprimer($client['id'])) {
            $this->audit->enregistrer('client_supprime', $this->acteurId(), 'client', $client['id']);
            $this->session->set('flash_succes', 'Le client a été déplacé dans la corbeille.');
            $this->redirect('clients');
            return;
        }

        $this->render('clients/admin/supprimer', [
            'client' => $client,
            'raison' => $raison ?? 'Ce client a des paniers : il ne peut pas être supprimé.',
        ]);
    }

    public function corbeille(): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $this->render('clients/admin/corbeille', [
            'clients' => $this->clients->listerSupprimes(),
        ]);
    }


    public function restaurer($id): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf()) {
            return;
        }

        if ($this->clients->restaurer((int) $id)) {
            $this->audit->enregistrer('client_restaure', $this->acteurId(), 'client', (int) $id);
        }

        $this->session->set('flash_succes', 'Le client a été restauré avec succès.');
        $this->redirect('clients/corbeille');
    }

    public function supprimerDefinitivement($id): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf()) {
            return;
        }

        if ((int) $id === (int) $this->session->get('client_id')) {
            $this->app->halt(403, 'Vous ne pouvez pas supprimer votre propre compte.');
            return;
        }

        if (!$this->clients->supprimerDefinitivement((int) $id)) {
            $this->app->halt(409, 'Suppression définitive impossible : ce client possède encore des paniers.');
            return;
        }

        $this->audit->enregistrer('client_supprime_definitivement', $this->acteurId(), 'client', (int) $id);
        $this->session->set('flash_succes', 'Le client a été supprimé définitivement.');
        $this->redirect('clients/corbeille');
    }


    private function acteurId(): int
    {
        return (int) $this->session->get('client_id');
    }

    private function raisonBlocage(int $id): ?string
    {
        if ($id === (int) $this->session->get('client_id')) {
            return 'Vous ne pouvez pas supprimer votre propre compte.';
        }
        if ($this->clients->aDesPaniers($id)) {
            return 'Ce client a des paniers : il ne peut pas être supprimé.';
        }
        return null;
    }

    /**
     * @param array<string,mixed> $client
     * @param array<string,string> $errors
     */
    private function formulaire(array $client, array $errors, string $titre, string $action, bool $creation): void
    {
        $this->render('clients/admin/form', [
            'client' => $client,
            'errors' => $errors,
            'titre' => $titre,
            'action' => $action,
            'creation' => $creation,
            'roles' => ClientService::ROLES,
        ]);
    }

    /**
     * @param array<string,mixed> $data
     */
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
        $this->render('erreurs/404', ['message' => "Ce client n'existe pas."]);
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


    private function enregistrerVerification(
        string $email,
        string $token
    ): void {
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
}
