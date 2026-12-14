<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ClientAdminController;
use App\Utils\AuditService;
use App\Utils\ClientService;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\EmailVerificationService;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\TestCase;

/**
 * Page « Ajouter un administrateur » : validation, confirmation par le mot de passe
 * de l'administrateur connecté, et aucune trace des mots de passe dans la page ou le journal.
 */
class NouvelAdminTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var Engine<object> */
    private $app;

    /** @var array{0:string,1:array<string,mixed>}|null */
    private $rendu;

    /** @var int|null */
    private $codeArret;

    /** @var ClientAdminController */
    private $controller;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->runQuery(
            'CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, nom TEXT NOT NULL, telephone TEXT,
             email TEXT NOT NULL UNIQUE, adresse TEXT, mot_de_passe_hash TEXT NOT NULL,
             role TEXT NOT NULL DEFAULT \'client\', deleted_at TEXT, email_secours TEXT, photo TEXT,
             mode_paiement_prefere_id INTEGER, email_verified_at TEXT, email_en_attente TEXT)'
        );
        $this->db->runQuery(
            'CREATE TABLE audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT NOT NULL, action TEXT NOT NULL,
             acteur_id INTEGER NULL, cible_type TEXT NULL, cible_id INTEGER NULL, detail TEXT NULL, ip_hash TEXT NULL)'
        );
        $this->db->runQuery(
            'CREATE TABLE email_verifications (id INTEGER PRIMARY KEY AUTOINCREMENT, client_id INTEGER, email TEXT,
             token_hash TEXT, created_at TEXT, expires_at TEXT, used_at TEXT)'
        );
        $this->db->insert('clients', [
            'nom' => 'Admin Rabe',
            'email' => 'admin@example.mg',
            'role' => 'admin',
            'mot_de_passe_hash' => password_hash('admin-secret', PASSWORD_DEFAULT),
        ]);

        $this->session = new Session([
            'test_mode' => true,
            'save_path' => sys_get_temp_dir() . '/toystore_tests',
            'auto_commit' => false,
        ]);
        $this->session->set('client_id', 1);
        $this->session->set('csrf_token', 'jeton');

        $this->app = new Engine();
        $this->rendu = null;
        $this->app->map('render', function (string $template, array $data = []): void {
            $this->rendu = [$template, $data];
        });
        $this->app->map('redirect', function (string $url): void {});
        $this->codeArret = null;
        $this->app->map('halt', function (int $code = 200, string $message = ''): void {
            $this->codeArret = $code;
        });

        $this->controller = new ClientAdminController(
            $this->app,
            new Config([]),
            $this->session,
            new ClientService($this->db),
            new Csrf($this->session),
            new EmailVerificationService($this->db),
            new AuditService($this->db)
        );
    }

    public function testLaPageDuFormulaireSAffiche(): void
    {
        $this->controller->nouvelAdmin();

        $this->assertNotNull($this->rendu);
        $this->assertSame('clients/admin/nouvel-admin', $this->rendu[0]);
    }

    public function testLaListeDesAdministrateursNeMontreQueLesAdministrateursActifs(): void
    {
        $this->db->insert('clients', ['nom' => 'Rakoto', 'email' => 'rakoto@example.mg', 'mot_de_passe_hash' => 'x']);
        $this->db->insert('clients', [
            'nom' => 'Ancien', 'email' => 'ancien@example.mg', 'role' => 'admin',
            'mot_de_passe_hash' => 'x', 'deleted_at' => '2026-12-01 10:00:00',
        ]);

        $this->controller->administrateurs();

        $this->assertSame('clients/admin/administrateurs', $this->rendu[0]);
        $this->assertCount(1, $this->rendu[1]['administrateurs']);
        $this->assertSame('admin@example.mg', $this->rendu[1]['administrateurs'][0]['email']);
        $this->assertSame(1, $this->rendu[1]['moi']);
    }

    public function testUnAdministrateurEstCreeEtJournalise(): void
    {
        $this->envoyer($this->donneesValides(['email' => 'Nouvel@Example.mg']));
        $this->controller->creerAdmin();

        $nouveau = $this->db->fetchRow('SELECT * FROM clients WHERE id = 2');
        $this->assertSame('admin', $nouveau['role']);
        $this->assertSame('nouvel@example.mg', $nouveau['email']);
        $this->assertTrue(password_verify('MotDePasse-123', (string) $nouveau['mot_de_passe_hash']));
        $this->assertNotSame('MotDePasse-123', $nouveau['mot_de_passe_hash']);

        $ligne = $this->db->fetchRow('SELECT * FROM audit_log');
        $this->assertSame('role_modifie', $ligne['action']);
        $this->assertSame(1, (int) $ligne['acteur_id']);
        $this->assertSame(2, (int) $ligne['cible_id']);
        $this->assertStringNotContainsString('MotDePasse-123', (string) json_encode($ligne));
    }

    public function testLeMotDePasseDeLAdministrateurConnecteEstExige(): void
    {
        $this->envoyer($this->donneesValides(['mot_de_passe_actuel' => 'faux']));
        $this->controller->creerAdmin();

        $this->assertSame('0', $this->nombreDeComptes());
        $this->assertArrayHasKey('mot_de_passe_actuel', $this->rendu[1]['errors']);

        $this->envoyer($this->donneesValides(['mot_de_passe_actuel' => '']));
        $this->controller->creerAdmin();
        $this->assertSame('0', $this->nombreDeComptes());
    }

    public function testLesDonneesInvalidesSontRefuseesSansRenvoyerLesMotsDePasse(): void
    {
        $cas = [
            'mot_de_passe_confirmation' => ['mot_de_passe_confirmation' => 'Autre-Chose-456'],
            'mot_de_passe' => ['mot_de_passe' => 'court', 'mot_de_passe_confirmation' => 'court'],
            'email' => ['email' => 'pas-un-email'],
            'nom' => ['nom' => ''],
        ];

        foreach ($cas as $champEnErreur => $modifs) {
            $this->envoyer($this->donneesValides($modifs));
            $this->controller->creerAdmin();

            $this->assertArrayHasKey($champEnErreur, $this->rendu[1]['errors'], $champEnErreur);
            $this->assertSame('0', $this->nombreDeComptes(), $champEnErreur);

            // Aucun mot de passe tapé ne revient dans la page
            $renvoye = (string) json_encode($this->rendu[1]['admin']);
            $this->assertStringNotContainsString('MotDePasse-123', $renvoye);
            $this->assertStringNotContainsString('admin-secret', $renvoye);
        }
    }

    public function testUneAdresseDejaUtiliseeEstRefusee(): void
    {
        $this->envoyer($this->donneesValides(['email' => 'admin@example.mg']));
        $this->controller->creerAdmin();

        $this->assertArrayHasKey('email', $this->rendu[1]['errors']);
        $this->assertSame('0', $this->nombreDeComptes());
    }

    public function testCreerUnClientNeDonneJamaisLeRoleAdmin(): void
    {
        $this->envoyer([
            'nom' => 'Rakoto',
            'email' => 'rakoto@example.mg',
            'telephone' => '',
            'adresse' => '',
            'role' => 'admin', // tentative de forcer le rôle depuis le formulaire client
            'mot_de_passe' => 'MotDePasse-123',
        ]);
        $this->controller->creer();

        $this->assertSame('client', (string) $this->db->fetchField("SELECT role FROM clients WHERE email = 'rakoto@example.mg'"));
        $this->assertSame('0', (string) $this->db->fetchField('SELECT COUNT(*) FROM audit_log'));
    }

    public function testUnAutreAdministrateurNePeutPasSupprimerUnAdministrateur(): void
    {
        $cible = $this->ajouterAdmin('autre@example.mg');
        $this->envoyer([]);

        $this->assertRefuse(function () use ($cible): void {
            $this->controller->supprimerForm($cible);
        });
        $this->assertRefuse(function () use ($cible): void {
            $this->controller->supprimer($cible);
        });
        $this->assertNull($this->db->fetchField('SELECT deleted_at FROM clients WHERE id = ?', [$cible]));

        $this->db->update('clients', ['deleted_at' => '2026-12-01 10:00:00'], 'id = ?', [$cible]);
        $this->assertRefuse(function () use ($cible): void {
            $this->controller->supprimerDefinitivement($cible);
        });
        $this->assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM clients WHERE id = ?', [$cible]));
    }

    public function testLAdministrateurPrincipalPeutSupprimerUnAdministrateur(): void
    {
        $this->session->set('client_id', $this->ajouterAdmin('admin@toystore.com'));
        $cible = $this->ajouterAdmin('autre@example.mg');
        $this->db->runQuery('CREATE TABLE paniers (id INTEGER PRIMARY KEY, client_id INTEGER)');
        $this->envoyer([]);

        $this->controller->supprimer($cible);
        $this->assertNotNull($this->db->fetchField('SELECT deleted_at FROM clients WHERE id = ?', [$cible]));

        $this->controller->supprimerDefinitivement($cible);
        $this->assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM clients WHERE id = ?', [$cible]));
    }

    public function testLAdresseDeLAdministrateurPrincipalNePeutPasEtreChangee(): void
    {
        $id = $this->ajouterAdmin('admin@toystore.com');

        $errors = (new ClientService($this->db))->validerProfil($id, [
            'nom' => 'Principal', 'email' => 'autre@example.mg', 'mot_de_passe_actuel' => 'admin-secret',
        ]);

        $this->assertArrayHasKey('email', $errors);
    }

    private function ajouterAdmin(string $email): int
    {
        return (int) $this->db->insert('clients', [
            'nom' => $email, 'email' => $email, 'role' => 'admin',
            'mot_de_passe_hash' => password_hash('admin-secret', PASSWORD_DEFAULT),
        ]);
    }

    /** halt() est remplacé dans setUp : il note seulement le code au lieu d'arrêter PHP. */
    private function assertRefuse(callable $action): void
    {
        $this->codeArret = null;
        $action();
        $this->assertSame(403, $this->codeArret);
    }

    /**
     * @param array<string,string> $modifs
     * @return array<string,string>
     */
    private function donneesValides(array $modifs = []): array
    {
        return $modifs + [
            'nom' => 'Nouvel Admin',
            'email' => 'nouvel@example.mg',
            'telephone' => '',
            'mot_de_passe' => 'MotDePasse-123',
            'mot_de_passe_confirmation' => 'MotDePasse-123',
            'mot_de_passe_actuel' => 'admin-secret',
        ];
    }

    /**
     * @param array<string,string> $champs
     */
    private function envoyer(array $champs): void
    {
        $this->app->request()->data->setData($champs + ['csrf_token' => 'jeton']);
    }

    /** Nombre de comptes créés en plus de l'administrateur de départ. */
    private function nombreDeComptes(): string
    {
        return (string) ((int) $this->db->fetchField('SELECT COUNT(*) FROM clients') - 1);
    }
}
