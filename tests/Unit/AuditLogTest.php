<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ClientAdminController;
use App\Controller\ClientController;
use App\Utils\AuditService;
use App\Utils\ClientService;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\EmailVerificationService;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Journal des actions sensibles : ce qui est Ã©crit, ce qui ne l'est jamais,
 * et la liste filtrÃ©e et paginÃ©e de /admin/journal.
 */
class AuditLogTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var AuditService */
    private $audit;

    /** @var Session */
    private $session;

    /** @var Engine<object> */
    private $app;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->runQuery(
            'CREATE TABLE clients (id INTEGER PRIMARY KEY AUTOINCREMENT, nom TEXT NOT NULL, telephone TEXT,
             email TEXT NOT NULL UNIQUE, adresse TEXT, mot_de_passe_hash TEXT NOT NULL,
             role TEXT NOT NULL DEFAULT \'client\', deleted_at TEXT, email_secours TEXT, photo TEXT,
             mode_paiement_prefere_id INTEGER, email_verified_at TEXT, email_en_attente TEXT)'
        );
        $this->db->runQuery('CREATE TABLE paniers (id INTEGER PRIMARY KEY AUTOINCREMENT, client_id INTEGER NOT NULL)');
        $this->db->runQuery(
            'CREATE TABLE email_verifications (id INTEGER PRIMARY KEY AUTOINCREMENT, client_id INTEGER NOT NULL,
             email TEXT NOT NULL, token_hash TEXT UNIQUE, created_at TEXT NOT NULL, expires_at TEXT NOT NULL, used_at TEXT)'
        );
        $this->db->runQuery(
            'CREATE TABLE audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT NOT NULL, action TEXT NOT NULL,
             acteur_id INTEGER NULL, cible_type TEXT NULL, cible_id INTEGER NULL, detail TEXT NULL, ip_hash TEXT NULL)'
        );

        $this->db->insert('clients', [
            'nom' => 'Admin Rabe',
            'email' => 'admin@example.mg',
            'role' => 'admin',
            'mot_de_passe_hash' => password_hash('admin-secret', PASSWORD_DEFAULT),
        ]);
        $this->db->insert('clients', [
            'nom' => 'Rakoto',
            'email' => 'rakoto@example.mg',
            'mot_de_passe_hash' => password_hash('rakoto-secret', PASSWORD_DEFAULT),
        ]);

        $this->session = new Session([
            'test_mode' => true,
            'save_path' => sys_get_temp_dir() . '/toystore_tests',
            'auto_commit' => false,
        ]);
        $this->session->set('csrf_token', 'jeton');

        $this->app = new Engine();
        $this->app->map('render', function (string $template, array $data = []): void {});
        $this->app->map('redirect', function (string $url): void {});

        $this->audit = new AuditService($this->db);
    }

    protected function tearDown(): void
    {
        unset($_SERVER['REMOTE_ADDR']);
    }

    public function testUneActionInconnueEstRefusee(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->audit->enregistrer('action_inventee', 1);
    }

    public function testUneLigneContientQuiQuoiSurQuoiEtQuand(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';

        $this->audit->enregistrer('jouet_supprime', 1, 'jouet', 7, str_repeat('x', 500));

        $ligne = $this->db->fetchRow('SELECT * FROM audit_log');
        $this->assertSame('jouet_supprime', $ligne['action']);
        $this->assertSame(1, (int) $ligne['acteur_id']);
        $this->assertSame('jouet', $ligne['cible_type']);
        $this->assertSame(7, (int) $ligne['cible_id']);
        $this->assertSame(200, mb_strlen((string) $ligne['detail']));
        $this->assertNotEmpty($ligne['created_at']);

        // L'adresse IP n'est gardÃ©e que sous forme d'empreinte
        $this->assertSame(hash('sha256', '203.0.113.7'), $ligne['ip_hash']);
        $this->assertStringNotContainsString('203.0.113.7', (string) json_encode($ligne));
    }

    public function testUneConnexionEchoueeNeStockeNiMotDePasseNiAdresseSaisie(): void
    {
        $controller = $this->controllerClient();

        // Compte existant, mauvais mot de passe
        $this->envoyer(['email' => 'rakoto@example.mg', 'mot_de_passe' => 'Mdp-Tres-Secret-42']);
        $controller->connexion();

        // Adresse inconnue
        $this->envoyer(['email' => 'inconnu@example.mg', 'mot_de_passe' => 'Autre-Mdp-Secret-99']);
        $controller->connexion();

        $lignes = $this->db->fetchAll('SELECT * FROM audit_log ORDER BY id');
        $this->assertCount(2, $lignes);

        $this->assertSame('connexion_echec', $lignes[0]['action']);
        $this->assertNull($lignes[0]['acteur_id']);
        $this->assertSame('client', $lignes[0]['cible_type']);
        $this->assertSame(2, (int) $lignes[0]['cible_id']);
        $this->assertSame('mot de passe incorrect', $lignes[0]['detail']);

        $this->assertNull($lignes[1]['cible_id']);
        $this->assertSame('e-mail inconnu', $lignes[1]['detail']);

        $tout = (string) json_encode($lignes);
        $this->assertStringNotContainsString('Mdp-Tres-Secret-42', $tout);
        $this->assertStringNotContainsString('Autre-Mdp-Secret-99', $tout);
        $this->assertStringNotContainsString('inconnu@example.mg', $tout);
    }

    public function testLesActionsDeGestionDesClientsSontJournalisees(): void
    {
        $this->session->set('client_id', 1);
        $controller = $this->controllerAdmin();

        // Création d'un administrateur (il reçoit l'id 3)
        $this->envoyer([
            'nom' => 'Nouvel Admin',
            'email' => 'nouvel@example.mg',
            'mot_de_passe' => 'MotDePasse-123',
            'mot_de_passe_confirmation' => 'MotDePasse-123',
            'mot_de_passe_actuel' => 'admin-secret',
        ]);
        $controller->creerAdmin();

        // Corbeille, restauration, puis suppression dÃ©finitive
        $this->envoyer([]);
        $controller->supprimer(2);
        $controller->restaurer(2);
        $controller->supprimer(2);
        $controller->supprimerDefinitivement(2);

        $actions = array_map(static function ($l) {
            return $l['action'] . ':' . $l['acteur_id'] . ':' . $l['cible_id'] . ':' . $l['detail'];
        }, $this->db->fetchAll('SELECT * FROM audit_log ORDER BY id'));

        $this->assertSame([
            'role_modifie:1:3:création d’un compte administrateur',
            'client_supprime:1:2:',
            'client_restaure:1:2:',
            'client_supprime:1:2:',
            'client_supprime_definitivement:1:2:',
        ], $actions);

        // Le compte n'existe plus, mais le journal le garde
        $this->assertSame('0', (string) $this->db->fetchField('SELECT COUNT(*) FROM clients WHERE id = 2'));
    }

    public function testLaListeSeFiltreParActionUtilisateurEtDate(): void
    {
        $this->ligne(1, '2026-12-01 10:00:00', 'connexion_echec', null, 'client', 2);
        $this->ligne(2, '2026-12-05 09:00:00', 'client_supprime', 1, 'client', 2);
        $this->ligne(3, '2026-12-10 18:30:00', 'jouet_supprime', 1, 'jouet', 7);

        $tous = $this->audit->lister([], 1);
        $this->assertSame(3, $tous['total']);
        $this->assertSame(3, (int) $tous['items'][0]['id'], 'la plus rÃ©cente d\'abord');

        $this->assertSame(1, $this->audit->lister(['action' => 'connexion_echec'], 1)['total']);
        // Une action qui n'existe pas est ignorÃ©e plutÃ´t que de tout cacher
        $this->assertSame(3, $this->audit->lister(['action' => 'nimporte_quoi'], 1)['total']);

        // Utilisateur : celui qui a agi OU le client visÃ©
        $this->assertSame(2, $this->audit->lister(['utilisateur' => 'rakoto'], 1)['total']);
        $this->assertSame(2, $this->audit->lister(['utilisateur' => 'admin@'], 1)['total']);

        $jour = $this->audit->lister(['date_debut' => '2026-12-05', 'date_fin' => '2026-12-05'], 1);
        $this->assertSame(1, $jour['total']);
        $this->assertSame(2, (int) $jour['items'][0]['id']);

        $cumul = $this->audit->lister(['action' => 'client_supprime', 'utilisateur' => 'rakoto', 'date_debut' => '2026-12-06'], 1);
        $this->assertSame(0, $cumul['total']);
    }

    public function testLaListeEstPaginee(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->audit->enregistrer('commande_annulee', 1, 'commande', $i + 1);
        }

        $page1 = $this->audit->lister([], 1, 10);
        $this->assertSame(3, $page1['pages']);
        $this->assertSame(25, $page1['total']);
        $this->assertCount(10, $page1['items']);

        $this->assertCount(5, $this->audit->lister([], 3, 10)['items']);

        // Une page trop grande ramÃ¨ne Ã  la derniÃ¨re
        $this->assertSame(3, $this->audit->lister([], 99, 10)['page']);
    }

    private function ligne(int $id, string $date, string $action, ?int $acteur, string $type, int $cible): void
    {
        $this->db->insert('audit_log', [
            'id' => $id,
            'created_at' => $date,
            'action' => $action,
            'acteur_id' => $acteur,
            'cible_type' => $type,
            'cible_id' => $cible,
        ]);
    }

    /**
     * @param array<string,string> $champs
     */
    private function envoyer(array $champs): void
    {
        $this->app->request()->data->setData($champs + ['csrf_token' => 'jeton']);
    }

    private function controllerClient(): ClientController
    {
        return new ClientController(
            $this->app,
            new Config([]),
            $this->session,
            new ClientService($this->db),
            new EmailVerificationService($this->db),
            $this->audit
        );
    }

    private function controllerAdmin(): ClientAdminController
    {
        return new ClientAdminController(
            $this->app,
            new Config([]),
            $this->session,
            new ClientService($this->db),
            new Csrf($this->session),
            new EmailVerificationService($this->db),
            $this->audit
        );
    }
}
