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
 * liste paginée, détail, création (client ou administrateur), suppression avec confirmation.
 */
class ClientAdminController
{
    private const CHAMPS = ['nom', 'email', 'telephone', 'adresse', 'role', 'mot_de_passe'];
    private const CHAMPS_ADMIN = ['nom', 'email', 'telephone', 'mot_de_passe', 'mot_de_passe_confirmation', 'mot_de_passe_actuel'];

    private const REFUS_ADMIN = 'Seul l’administrateur principal peut supprimer un autre administrateur.';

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
        $data['role'] = 'client'; // un administrateur se crée par sa propre page
        $errors = $this->clients->validerGestion($data);

        if ($errors !== []) {
            unset($data['mot_de_passe']);
            $this->formulaire($data, $errors, 'Ajouter un client', 'clients', true);
            return;
        }
        $id = $this->clients->creerGestion($data);

        $email = strtolower(trim($data['email']));
        $token = $this->verification->creerJeton($id, $email);
        if ($token !== null) {
            $lien = $this->config->baseUrl() . 'verifier-email?token=' . rawurlencode($token);
            if (!$this->verification->journaliserEnvoi($email, $lien, dirname(__DIR__) . '/log')) {
                error_log('Impossible d’écrire le journal de vérification des e-mails.');
            }
        }

        $this->session->set('flash_succes', 'Le client a été ajouté. Il devra vérifier son adresse e-mail.');
        $this->redirect('clients/' . $id);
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

        if (!$this->clients->peutSupprimer($this->acteurId(), $client['id'])) {
            $this->app->halt(403, self::REFUS_ADMIN);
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

        if (!$this->clients->peutSupprimer($this->acteurId(), $client['id'])) {
            $this->app->halt(403, self::REFUS_ADMIN);
            return;
        }

        $raison = $this->raisonBlocage($client['id']);
        if ($raison === null && $this->clients->supprimer($client['id'])) {
            $this->audit->enregistrer('client_supprime', $this->acteurId(), 'client', $client['id']);
            $this->session->set('flash_succes', 'Le client a été déplacé dans la corbeille.');
            $this->redirect($client['role'] === 'admin' ? 'admin/administrateurs' : 'clients');
            return;
        }

        $this->render('clients/admin/supprimer', [
            'client' => $client,
            'raison' => $raison ?? 'Ce client a des paniers : il ne peut pas être supprimé.',
        ]);
    }

    public function administrateurs(): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $this->render('clients/admin/administrateurs', [
            'administrateurs' => $this->clients->listerAdmins(),
            'moi' => $this->acteurId(),
            'super_admin' => $this->clients->estSuperAdmin($this->acteurId()),
        ]);
    }

    public function nouvelAdmin(): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $this->formulaireAdmin([], []);
    }

    public function creerAdmin(): void
    {
        if (!$this->exigerAdmin() || !$this->verifierCsrf()) {
            return;
        }

        $data = $this->formData(self::CHAMPS_ADMIN);
        $errors = $this->clients->validerNouvelAdmin($data, $this->acteurId());

        if ($errors !== []) {
            $this->formulaireAdmin($data, $errors);
            return;
        }

        $id = $this->clients->creerGestion([
            'nom' => $data['nom'],
            'email' => $data['email'],
            'telephone' => $data['telephone'],
            'mot_de_passe' => $data['mot_de_passe'],
            'role' => 'admin',
        ]);

        $this->audit->enregistrer('role_modifie', $this->acteurId(), 'client', $id, 'création d’un compte administrateur');

        $this->session->set('flash_succes', 'L’administrateur ' . trim($data['nom']) . ' a été créé. Il peut se connecter avec son e-mail et le mot de passe choisi.');
        $this->redirect('admin/administrateurs');
    }

    public function corbeille(): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $this->render('clients/admin/corbeille', [
            'clients' => $this->clients->listerSupprimes(),
            'super_admin' => $this->clients->estSuperAdmin($this->acteurId()),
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

        if (!$this->clients->peutSupprimer($this->acteurId(), (int) $id)) {
            $this->app->halt(403, self::REFUS_ADMIN);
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


    /**
     * @param array<string,string> $data
     * @param array<string,string> $errors
     */
    private function formulaireAdmin(array $data, array $errors): void
    {
        // Les mots de passe tapés ne sont jamais renvoyés dans la page
        unset($data['mot_de_passe'], $data['mot_de_passe_confirmation'], $data['mot_de_passe_actuel']);

        $this->render('clients/admin/nouvel-admin', ['admin' => $data, 'errors' => $errors]);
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
        if (!$this->clients->peutSupprimer($this->acteurId(), $id)) {
            return self::REFUS_ADMIN;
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
    private function formData(array $champs = self::CHAMPS): array
    {
        $request = $this->app->request();
        $out = [];
        foreach ($champs as $champ) {
            $out[$champ] = (string) ($request->data[$champ] ?? '');
        }
        return $out;
    }
}
