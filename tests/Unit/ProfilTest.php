<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ClientController;
use App\Utils\AuditService;
use App\Utils\ClientService;
use App\Utils\Config;
use App\Utils\EmailVerificationService;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\TestCase;

/**
 * Profil : le rôle ne doit jamais pouvoir être modifié, et le mot de passe
 * ne change qu'avec la saisie de l'ancien.
 */
class ProfilTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var Engine<object> */
    private $app;

    /** @var ClientController */
    private $controller;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->runQuery(
            'CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, nom TEXT NOT NULL, telephone TEXT,
             email TEXT NOT NULL UNIQUE, adresse TEXT, mot_de_passe_hash TEXT NOT NULL,
             role TEXT NOT NULL DEFAULT \'client\', email_secours TEXT, photo TEXT,
             mode_paiement_prefere_id INTEGER, email_verified_at TEXT, email_en_attente TEXT)'
        );
        // Tables lues par la page « Mon compte » quand elle est réaffichée après une erreur
        foreach ([
            'CREATE TABLE email_verifications (id INTEGER PRIMARY KEY AUTOINCREMENT, client_id INTEGER NOT NULL,
             email TEXT NOT NULL, token_hash TEXT UNIQUE, created_at TEXT NOT NULL, expires_at TEXT NOT NULL, used_at TEXT)',
            'CREATE TABLE modes_paiement (id INTEGER PRIMARY KEY AUTOINCREMENT, libelle TEXT NOT NULL UNIQUE)',
            'CREATE TABLE paniers (id INTEGER PRIMARY KEY AUTOINCREMENT, client_id INTEGER NOT NULL)',
            'CREATE TABLE commandes (id INTEGER PRIMARY KEY AUTOINCREMENT, panier_id INTEGER NOT NULL, total REAL NOT NULL,
             statut TEXT, created_at TEXT)',
            'CREATE TABLE paiements (id INTEGER PRIMARY KEY AUTOINCREMENT, commande_id INTEGER NOT NULL,
             mode_paiement_id INTEGER NOT NULL, montant REAL NOT NULL)',
        ] as $sql) {
            $this->db->runQuery($sql);
        }
        $this->db->insert('clients', [
            'nom' => 'Rabe',
            'email' => 'rabe@example.mg',
            'mot_de_passe_hash' => password_hash('ancien-secret', PASSWORD_DEFAULT),
        ]);

        $this->session = new Session([
            'test_mode' => true,
            'save_path' => sys_get_temp_dir() . '/toystore_tests',
            'auto_commit' => false,
        ]);
        $this->session->set('client_id', 1);
        $this->session->set('csrf_token', 'jeton');

        $this->app = new Engine();
        $this->app->map('render', function (string $template, array $data = []): void {});
        $this->app->map('redirect', function (string $url): void {});

        $this->controller = new ClientController(
            $this->app,
            new Config([]),
            $this->session,
            new ClientService($this->db),
            new EmailVerificationService($this->db),
            new AuditService($this->db)
        );
    }

    public function testLeRoleEnvoyeAvecLeProfilEstIgnore(): void
    {
        $this->envoyer(['nom' => 'Rakoto', 'email' => 'rabe@example.mg', 'role' => 'admin', 'id' => '99']);
        $this->controller->modifierProfil();

        $this->assertSame('Rakoto', $this->colonne('nom'));
        $this->assertSame('client', $this->colonne('role'));
    }

    public function testChangerEmailExigeLeMotDePasseActuel(): void
    {
        $this->envoyer(['nom' => 'Rabe', 'email' => 'nouveau@example.mg', 'mot_de_passe_actuel' => 'faux']);
        $this->controller->modifierProfil();
        $this->assertSame('rabe@example.mg', $this->colonne('email'));

        $this->envoyer(['nom' => 'Rabe', 'email' => 'Nouveau@Example.mg', 'mot_de_passe_actuel' => 'ancien-secret']);
        $this->controller->modifierProfil();
        // L'adresse en usage ne change qu'après confirmation du lien envoyé à la nouvelle
        $this->assertSame('rabe@example.mg', $this->colonne('email'));
        $this->assertSame('nouveau@example.mg', $this->colonne('email_en_attente'));
        $this->assertSame('1', $this->colonneVerif('COUNT(*)'));
    }

    public function testChangerEmailDeSecoursExigeLeMotDePasseActuel(): void
    {
        $champs = ['nom' => 'Rabe', 'email' => 'rabe@example.mg', 'email_secours' => 'secours@example.mg'];

        $this->envoyer($champs + ['mot_de_passe_actuel' => '']);
        $this->controller->modifierProfil();
        $this->assertSame('', $this->colonne('email_secours'));

        $this->envoyer($champs + ['mot_de_passe_actuel' => 'ancien-secret']);
        $this->controller->modifierProfil();
        $this->assertSame('secours@example.mg', $this->colonne('email_secours'));
    }

    public function testAncienMotDePasseIncorrectRefuse(): void
    {
        $this->envoyer([
            'ancien_mot_de_passe' => 'faux',
            'nouveau_mot_de_passe' => 'nouveau-secret',
            'confirmation' => 'nouveau-secret',
        ]);
        $this->controller->changerMotDePasse();

        $this->assertTrue(password_verify('ancien-secret', $this->colonne('mot_de_passe_hash')));
    }

    public function testMotDePasseChangeAvecLAncien(): void
    {
        $this->envoyer([
            'ancien_mot_de_passe' => 'ancien-secret',
            'nouveau_mot_de_passe' => 'nouveau-secret',
            'confirmation' => 'nouveau-secret',
            'role' => 'admin',
        ]);
        $this->controller->changerMotDePasse();

        $this->assertTrue(password_verify('nouveau-secret', $this->colonne('mot_de_passe_hash')));
        $this->assertSame('client', $this->colonne('role'));
    }

    /**
     * @param array<string,string> $champs
     */
    private function envoyer(array $champs): void
    {
        $this->app->request()->data->setData($champs + ['csrf_token' => 'jeton']);
    }

    private function colonneVerif(string $expression): string
    {
        return (string) $this->db->fetchField('SELECT ' . $expression . ' FROM email_verifications WHERE client_id = 1');
    }

    private function colonne(string $nom): string
    {
        return (string) $this->db->fetchField('SELECT ' . $nom . ' FROM clients WHERE id = 1');
    }
}
