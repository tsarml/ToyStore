<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\ClientService;
use App\Utils\EmailVerificationService;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

/**
 * Vérification de l'adresse e-mail : jeton à usage unique, expiration, limite d'envois,
 * et changement d'adresse qui garde l'ancienne jusqu'à la confirmation.
 */
class EmailVerificationTest extends TestCase
{
    /** @var SimplePdo */
    private $db;

    /** @var EmailVerificationService */
    private $verif;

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
            'CREATE TABLE email_verifications (id INTEGER PRIMARY KEY AUTOINCREMENT, client_id INTEGER NOT NULL,
             email TEXT NOT NULL, token_hash TEXT UNIQUE, created_at TEXT NOT NULL, expires_at TEXT NOT NULL, used_at TEXT)'
        );
        $this->db->insert('clients', [
            'nom' => 'Rabe',
            'email' => 'rabe@example.mg',
            'mot_de_passe_hash' => password_hash('secret', PASSWORD_DEFAULT),
        ]);

        $this->verif = new EmailVerificationService($this->db);
    }

    public function testUnNouveauCompteNEstPasVerifie(): void
    {
        $etat = $this->verif->etat(1);

        $this->assertFalse($this->verif->estVerifie(1));
        $this->assertSame('rabe@example.mg', $etat['a_verifier']);
        $this->assertNull($etat['en_attente']);
    }

    public function testLeJetonEstStockeHacheEtConfirmeLeCompte(): void
    {
        $token = $this->verif->creerJeton(1, 'rabe@example.mg');

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $token);
        $this->assertSame(hash('sha256', (string) $token), (string) $this->db->fetchField('SELECT token_hash FROM email_verifications'));

        $resultat = $this->verif->confirmer((string) $token);
        $this->assertSame('ok', $resultat['statut']);
        $this->assertFalse($resultat['changement']);
        $this->assertTrue($this->verif->estVerifie(1));
        $this->assertNull($this->verif->etat(1)['a_verifier']);

        // Usage unique
        $this->assertSame('invalide', $this->verif->confirmer((string) $token)['statut']);
    }

    public function testUnJetonExpireOuMalFormeEstRefuse(): void
    {
        $token = (string) $this->verif->creerJeton(1, 'rabe@example.mg');
        $this->db->update('email_verifications', ['expires_at' => date('Y-m-d H:i:s', time() - 5)], 'client_id = ?', [1]);

        $this->assertSame('invalide', $this->verif->confirmer($token)['statut']);
        $this->assertSame('invalide', $this->verif->confirmer('abc')['statut']);
        $this->assertFalse($this->verif->estVerifie(1));
    }

    public function testUnRenvoiTropRapprocheEstRefuseEtLAncienLienNeMarcheQuePlus(): void
    {
        $premier = (string) $this->verif->creerJeton(1, 'rabe@example.mg');
        $this->assertNull($this->verif->creerJeton(1, 'rabe@example.mg'));

        $this->vieillirLesEnvois();
        $second = $this->verif->creerJeton(1, 'rabe@example.mg');

        $this->assertNotNull($second);
        $this->assertSame('invalide', $this->verif->confirmer($premier)['statut']);
        $this->assertSame('ok', $this->verif->confirmer((string) $second)['statut']);
    }

    public function testCinqEnvoisParHeureAuMaximum(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->assertNotNull($this->verif->creerJeton(1, 'rabe@example.mg'));
            $this->vieillirLesEnvois();
        }

        $this->assertNull($this->verif->creerJeton(1, 'rabe@example.mg'));
    }

    public function testChangerDAdresseGardeLAncienneJusquALaConfirmation(): void
    {
        $this->db->update('clients', ['email_verified_at' => '2026-12-01 10:00:00'], 'id = ?', [1]);

        $enAttente = (new ClientService($this->db))->modifierProfil(1, ['nom' => 'Rabe', 'email' => 'Nouveau@Example.mg']);
        $this->assertSame('nouveau@example.mg', $enAttente);

        $token = (string) $this->verif->creerJeton(1, (string) $enAttente);

        // Avant confirmation : l'ancienne adresse reste en usage et reste vérifiée
        $this->assertSame('rabe@example.mg', $this->colonne('email'));
        $this->assertTrue($this->verif->estVerifie(1));
        $this->assertSame('nouveau@example.mg', $this->verif->etat(1)['a_verifier']);

        $resultat = $this->verif->confirmer($token);

        $this->assertSame('ok', $resultat['statut']);
        $this->assertTrue($resultat['changement']);
        $this->assertSame('nouveau@example.mg', $this->colonne('email'));
        $this->assertSame('', $this->colonne('email_en_attente'));
    }

    public function testGarderLEmailNeSupprimePasUnChangementEnAttente(): void
    {
        $service = new ClientService($this->db);
        $service->modifierProfil(1, ['nom' => 'Rabe', 'email' => 'nouveau@example.mg']);

        $this->assertNull($service->modifierProfil(1, ['nom' => 'Rabe R.', 'email' => 'rabe@example.mg']));
        $this->assertSame('nouveau@example.mg', $this->colonne('email_en_attente'));
        $this->assertSame('Rabe R.', $this->colonne('nom'));
    }

    public function testUneAdresseDevenueIndisponibleNeRemplacePasLAncienne(): void
    {
        (new ClientService($this->db))->modifierProfil(1, ['nom' => 'Rabe', 'email' => 'autre@example.mg']);
        $token = (string) $this->verif->creerJeton(1, 'autre@example.mg');

        // Entre-temps, quelqu'un d'autre s'inscrit avec cette adresse
        $this->db->insert('clients', [
            'nom' => 'Autre',
            'email' => 'autre@example.mg',
            'mot_de_passe_hash' => password_hash('secret', PASSWORD_DEFAULT),
        ]);

        $this->assertSame('pris', $this->verif->confirmer($token)['statut']);
        $this->assertSame('rabe@example.mg', $this->colonne('email'));
        $this->assertSame('', $this->colonne('email_en_attente'));
    }

    public function testUnLienPerimeParUnNouveauChangementEstRefuse(): void
    {
        $ancien = (string) $this->verif->creerJeton(1, 'rabe@example.mg');
        (new ClientService($this->db))->modifierProfil(1, ['nom' => 'Rabe', 'email' => 'nouveau@example.mg']);

        $this->assertSame('invalide', $this->verif->confirmer($ancien)['statut']);
        $this->assertSame('rabe@example.mg', $this->colonne('email'));
    }

    public function testUnAdministrateurEstToujoursConsidereVerifie(): void
    {
        $this->db->update('clients', ['role' => 'admin'], 'id = ?', [1]);

        $this->assertTrue($this->verif->estVerifie(1));
        $this->assertNull($this->verif->etat(1)['a_verifier']);
    }

    /** Recule la date de tous les envois pour passer le délai minimal entre deux liens. */
    private function vieillirLesEnvois(): void
    {
        $this->db->update('email_verifications', ['created_at' => date('Y-m-d H:i:s', time() - 300)], '1 = 1', []);
    }

    private function colonne(string $nom): string
    {
        return (string) $this->db->fetchField('SELECT ' . $nom . ' FROM clients WHERE id = 1');
    }
}
