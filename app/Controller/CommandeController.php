<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuditService;
use App\Utils\CommandeService;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\EmailVerificationService;
use App\Utils\PanierService;
use flight\Engine;
use flight\Session;
use InvalidArgumentException;
use RuntimeException;

use App\Utils\ClientService;

class CommandeController
{
    private $app;
    private $config;
    private $session;
    private $commandes;
    private $panier;
    private $csrf;
    private $clients;
    private $verification;
    private $audit;

    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        CommandeService $commandes,
        PanierService $panier,
        Csrf $csrf,
        ClientService $clients,
        EmailVerificationService $verification,
        AuditService $audit
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->commandes = $commandes;
        $this->panier = $panier;
        $this->csrf = $csrf;
        $this->clients = $clients;
        $this->verification = $verification;
        $this->audit = $audit;
    }

    public function paiement(): void
    {
        $clientId = $this->exigerClientVerifie();

        if ($clientId === null) {
            return;
        }

        $articles = $this->panier->contenu($clientId);

        if ($articles === []) {
            $this->redirect('panier');
            return;
        }

        $this->app->render('commandes/paiement', [
            'articles' => $articles,
            'total' => $this->panier->total($clientId),
            'modes' => $this->commandes->modesPaiement(),
            'montant' => $this->panier->total($clientId),
            'error' => null,
            'csrf_token' => $this->csrf->token(),
        ]);
    }

    public function creer(): void
    {
        $clientId = $this->exigerClientVerifie();

        if ($clientId === null) {
            return;
        }

        $data = $this->app->request()->data;
        $token = (string) ($data['csrf_token'] ?? '');

        if (!$this->csrf->verifier($token)) {
            $this->app->halt(403, 'Formulaire expiré ou invalide.');
            return;
        }

        $modePaiementId = (int) ($data['mode_paiement_id'] ?? 0);

        try {
            $commandeId = $this->commandes->creer(
                $clientId,
                $modePaiementId,
                $this->lireMontant($data['montant'] ?? null)
            );

            $recu = $this->commandes->details($commandeId, $clientId);

            $this->session->set('flash_succes', 'Votre commande a été enregistrée avec succès.');

            $this->app->render('commandes/confirmation', [
                'commande_id' => $commandeId,
                'paye' => $recu['paye'],
                'reste' => $recu['reste'],
                'flash_succes' => $this->session->get('flash_succes'),
            ]);

            $this->session->delete('flash_succes');
        } catch (InvalidArgumentException | RuntimeException $e) {
            $articles = $this->panier->contenu($clientId);

            $this->app->render('commandes/paiement', [
                'articles' => $articles,
                'total' => $this->panier->total($clientId),
                'modes' => $this->commandes->modesPaiement(),
                'montant' => (string) ($data['montant'] ?? ''),
                'error' => $e->getMessage(),
                'csrf_token' => $this->csrf->token(),
            ]);
        }
    }

    /**
     * Comme exigerConnexion(), mais renvoie aussi vers « Mon compte » (où le bandeau
     * explique quoi faire) un client dont l'adresse e-mail n'est pas encore vérifiée.
     */
    private function exigerClientVerifie(): ?int
    {
        $clientId = $this->exigerConnexion();

        if ($clientId === null) {
            return null;
        }

        if (!$this->verification->estVerifie($clientId)) {
            $this->redirect('compte');
            return null;
        }

        return $clientId;
    }

    private function exigerConnexion(): ?int
    {
        $id = $this->session->get('client_id');

        if ($id === null) {
            $this->redirect('connexion');
            return null;
        }

        return (int) $id;
    }

    private function redirect(string $path): void
    {
        $this->app->redirect($this->config->baseUrl() . $path);
    }


    public function historique(): void
    {
        $clientId = $this->exigerConnexion();

        if ($clientId === null) {
            return;
        }

        $client = $this->clients->trouver($clientId);

        $isAdmin = $client !== null && $client['role'] === 'admin';
        $query = $this->app->request()->query;

        $statut = (string) ($query['statut'] ?? '');
        if (!in_array($statut, CommandeService::STATUTS, true)) {
            $statut = '';
        }
        // Dates : seulement au format AAAA-MM-JJ, sinon ignorées
        $date = static function ($v): string {
            $v = (string) $v;
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? $v : '';
        };
        $filtres = [
            'statut' => $statut,
            'date_debut' => $date($query['date_debut'] ?? ''),
            'date_fin' => $date($query['date_fin'] ?? ''),
            'q' => $isAdmin ? trim((string) ($query['q'] ?? '')) : '',
            // Lien depuis l'alerte de commandes en retard du tableau de bord (réservé à l'admin)
            'retard' => ($isAdmin && ($query['retard'] ?? '') === '1') ? '1' : '',
        ];

        $tri = (string) ($query['sort'] ?? 'id');
        if (!isset(CommandeService::TRIS[$tri])) {
            $tri = 'id';
        }
        $ordre = (($query['dir'] ?? 'desc') === 'asc') ? 'asc' : 'desc';

        $commandes = $this->commandes->lister($isAdmin ? null : $clientId, $filtres, $tri, $ordre);

        $filtresActifs = array_filter($filtres, fn($v) => $v !== '');

        // Résumé de la liste affichée : même règle de CA que le tableau de bord
        $ca = 0.0;
        $nbCa = 0;
        foreach ($commandes as $c) {
            if (in_array($c['statut'], CommandeService::STATUTS_CA, true)) {
                $ca += (float) $c['total'];
                $nbCa++;
            }
        }

        $flashSucces = $this->session->get('flash_succes');
        $flashErreur = $this->session->get('flash_erreur');

        $this->session->delete('flash_succes');
        $this->session->delete('flash_erreur');

        $this->app->render('commandes/historique', [
            'nb_commandes' => count($commandes),
            'ca_total' => $ca,
            'nb_ca' => $nbCa,
            'commandes' => $commandes,
            'is_admin' => $isAdmin,
            'filtres' => $filtres,
            'a_filtres' => $filtresActifs !== [],
            'params' => $filtresActifs + ['sort' => $tri, 'dir' => $ordre],
            'tri' => $tri,
            'ordre' => $ordre,
            'statuts' => CommandeService::STATUTS,
            'flash_succes' => $flashSucces,
            'flash_erreur' => $flashErreur,
        ]);
    }


    public function detail($id): void
    {
        $clientId = $this->exigerConnexion();

        if ($clientId === null) {
            return;
        }

        $this->afficherDetail((int) $id, $clientId, null);
    }

    private function afficherDetail(int $id, int $clientId, ?string $erreur): void
    {
        $client = $this->clients->trouver($clientId);

        $isAdmin = $client !== null && $client['role'] === 'admin';

        $donnees = $isAdmin
            ? $this->commandes->detailsAdmin($id)
            : $this->commandes->details($id, $clientId);

        if ($donnees === null) {
            $this->app->halt(404, 'Commande introuvable.');
            return;
        }

        $flashSucces = $this->session->get('flash_succes');
        $flashErreur = $this->session->get('flash_erreur');

        $this->session->delete('flash_succes');
        $this->session->delete('flash_erreur');

        $this->app->render('commandes/detail', array_merge($donnees, [
            'is_admin' => $isAdmin,
            'csrf_token' => $this->csrf->token(),
            'modes' => $this->commandes->modesPaiement(),
            'error' => $erreur,
            'flash_succes' => $flashSucces,
            'flash_erreur' => $flashErreur,
        ]));
    }

    public function payer($id): void
    {
        $clientId = $this->exigerClientVerifie();

        if ($clientId === null) {
            return;
        }

        $data = $this->app->request()->data;
        $token = (string) ($data['csrf_token'] ?? '');

        if (!$this->csrf->verifier($token)) {
            $this->app->halt(403, 'Formulaire expiré ou invalide.');
            return;
        }

        try {
            $this->commandes->payer(
                (int) $id,
                $clientId,
                (int) ($data['mode_paiement_id'] ?? 0),
                $this->lireMontant($data['montant'] ?? null) ?? 0.0
            );

            $this->session->set('flash_succes', 'Le paiement a été enregistré avec succès.');

            $this->redirect('commandes/' . (int) $id);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $this->afficherDetail((int) $id, $clientId, $e->getMessage());
        }
    }

    public function modifierLigne($id, $ligne): void
    {
        $clientId = $this->exigerClientVerifie();

        if ($clientId === null) {
            return;
        }

        $data = $this->app->request()->data;
        $token = (string) ($data['csrf_token'] ?? '');

        if (!$this->csrf->verifier($token)) {
            $this->app->halt(403, 'Formulaire expiré ou invalide.');
            return;
        }

        try {
            $this->commandes->modifierLigne(
                (int) $id,
                $clientId,
                (int) $ligne,
                (int) ($data['quantite'] ?? -1)
            );

            $this->session->set('flash_succes', 'La quantité du jouet a été modifiée avec succès.');

            $this->redirect('commandes/' . (int) $id);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $this->afficherDetail((int) $id, $clientId, $e->getMessage());
        }
    }

    /**
     * Lit un montant saisi ("25 000", "25000,50"). Retourne null si le champ est vide.
     */
    private function lireMontant($valeur): ?float
    {
        $v = preg_replace('/[\s\x{00A0}]/u', '', (string) $valeur);

        if ($v === null || $v === '') {
            return null;
        }

        $v = str_replace(',', '.', $v);

        if (!is_numeric($v)) {
            throw new InvalidArgumentException('Montant invalide.');
        }

        return (float) $v;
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

    public function annuler($id): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $data = $this->app->request()->data;
        $token = (string) ($data['csrf_token'] ?? '');

        if (!$this->csrf->verifier($token)) {
            $this->app->halt(403, 'Formulaire expiré ou invalide.');
            return;
        }

        try {
            $this->commandes->annuler((int) $id, (int) $this->session->get('client_id'));
            $this->audit->enregistrer('commande_annulee', (int) $this->session->get('client_id'), 'commande', (int) $id);
            $this->session->set('flash_succes', 'La commande a été annulée avec succès.');
            $this->app->redirect($this->config->baseUrl() . 'commandes');
        } catch (RuntimeException $e) {
            $this->app->halt(400, $e->getMessage());
        }
    }


    public function livrer($id): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        $data = $this->app->request()->data;
        $token = (string) ($data['csrf_token'] ?? '');

        if (!$this->csrf->verifier($token)) {
            $this->app->halt(403, 'Formulaire expiré ou invalide.');
            return;
        }

        try {
            $this->commandes->marquerLivree((int) $id, (int) $this->session->get('client_id'));
            $this->session->set('flash_succes', 'La commande a été marquée comme livrée.');
            $this->app->redirect($this->config->baseUrl() . 'commandes');
        } catch (RuntimeException $e) {
            $this->app->halt(400, $e->getMessage());
        }
    }
}
