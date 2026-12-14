<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

/**
 * Vérification des adresses e-mail des clients.
 *
 * Un lien contient un jeton aléatoire à usage unique, valable 24 h. La base ne
 * garde que l'empreinte (sha256) du jeton. Un seul lien reste actif par client :
 * en demander un nouveau invalide le précédent.
 *
 * Deux cas sont couverts par le même mécanisme :
 *  - l'adresse donnée à l'inscription (clients.email_verified_at passe de NULL à la date) ;
 *  - une nouvelle adresse demandée dans « Mon compte » (clients.email_en_attente) :
 *    l'adresse actuelle reste en usage jusqu'à la confirmation, puis elle est remplacée.
 */
class EmailVerificationService
{
    public const DUREE_VALIDITE = 86400; // 24 h
    public const DELAI_RENVOI = 60;      // secondes minimum entre deux envois
    private const MAX_PAR_HEURE = 5;

    private SimplePdo $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * Situation d'un client vis-à-vis de la vérification.
     *
     * - verifie    : l'adresse en usage est vérifiée (toujours vrai pour un administrateur)
     * - en_attente : nouvelle adresse demandée et pas encore confirmée, sinon null
     * - a_verifier : l'adresse à laquelle envoyer le lien, ou null s'il n'y a rien à vérifier
     *
     * @return array{verifie:bool,email:string,en_attente:?string,a_verifier:?string}
     */
    public function etat(int $clientId): array
    {
        $ligne = $this->db->fetchRow(
            'SELECT email, role, email_verified_at, email_en_attente
             FROM clients WHERE id = ? AND deleted_at IS NULL',
            [$clientId]
        );

        if ($ligne === null) {
            return ['verifie' => false, 'email' => '', 'en_attente' => null, 'a_verifier' => null];
        }

        $enAttente = trim((string) ($ligne['email_en_attente'] ?? ''));
        $enAttente = $enAttente === '' ? null : $enAttente;
        $verifie = (string) $ligne['role'] === 'admin' || trim((string) ($ligne['email_verified_at'] ?? '')) !== '';
        $email = (string) $ligne['email'];

        return [
            'verifie' => $verifie,
            'email' => $email,
            'en_attente' => $enAttente,
            'a_verifier' => $enAttente ?? ($verifie ? null : $email),
        ];
    }

    public function estVerifie(int $clientId): bool
    {
        return $this->etat($clientId)['verifie'];
    }

    /**
     * Crée un lien pour cette adresse. Retourne le jeton brut (à mettre dans le lien),
     * ou null si le client en a demandé un il y a moins d'une minute ou plus de
     * cinq dans la dernière heure.
     */
    public function creerJeton(int $clientId, string $email): ?string
    {
        $maintenant = date('Y-m-d H:i:s');

        $dernier = (string) $this->db->fetchField(
            'SELECT MAX(created_at) FROM email_verifications WHERE client_id = ?',
            [$clientId]
        );
        if ($dernier !== '' && strtotime($dernier) > time() - self::DELAI_RENVOI) {
            return null;
        }

        $nbHeure = (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM email_verifications WHERE client_id = ? AND created_at >= ?',
            [$clientId, date('Y-m-d H:i:s', time() - 3600)]
        );
        if ($nbHeure >= self::MAX_PAR_HEURE) {
            return null;
        }

        // Un seul lien actif par client : les précédents ne fonctionnent plus
        $this->db->update(
            'email_verifications',
            ['used_at' => $maintenant, 'token_hash' => null],
            'client_id = ? AND used_at IS NULL',
            [$clientId]
        );

        $token = bin2hex(random_bytes(32));

        $this->db->insert('email_verifications', [
            'client_id' => $clientId,
            'email' => strtolower(trim($email)),
            'token_hash' => hash('sha256', $token),
            'created_at' => $maintenant,
            'expires_at' => date('Y-m-d H:i:s', time() + self::DUREE_VALIDITE),
            'used_at' => null,
        ]);

        return $token;
    }

    /**
     * Utilise un lien. Statuts : ok, pris (la nouvelle adresse est devenue celle d'un autre compte),
     * invalide (jeton inconnu, expiré, déjà utilisé ou périmé).
     *
     * @return array{statut:string,email:string,changement:bool}
     */
    public function confirmer(string $token): array
    {
        $invalide = ['statut' => 'invalide', 'email' => '', 'changement' => false];

        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return $invalide;
        }

        $maintenant = date('Y-m-d H:i:s');

        $ligne = $this->db->fetchRow(
            'SELECT v.id, v.client_id, v.email, c.email AS email_actuel, c.email_en_attente
             FROM email_verifications v
             JOIN clients c ON c.id = v.client_id
             WHERE v.token_hash = ? AND v.used_at IS NULL AND v.expires_at > ? AND c.deleted_at IS NULL',
            [hash('sha256', $token), $maintenant]
        );

        if ($ligne === null) {
            return $invalide;
        }

        $lienId = (int) $ligne['id'];
        $clientId = (int) $ligne['client_id'];
        $email = strtolower((string) $ligne['email']);
        $actuel = strtolower((string) $ligne['email_actuel']);
        $enAttente = strtolower(trim((string) ($ligne['email_en_attente'] ?? '')));

        // Cas 1 : nouvelle adresse en attente, elle remplace l'ancienne
        if ($enAttente !== '' && $enAttente === $email) {
            $this->consommer($lienId, $maintenant);

            $prise = (int) $this->db->fetchField(
                'SELECT COUNT(*) FROM clients WHERE email = ? AND id <> ?',
                [$email, $clientId]
            ) > 0;

            if ($prise) {
                $this->db->update('clients', ['email_en_attente' => null], 'id = ?', [$clientId]);

                return ['statut' => 'pris', 'email' => $email, 'changement' => false];
            }

            $this->db->update('clients', [
                'email' => $email,
                'email_en_attente' => null,
                'email_verified_at' => $maintenant,
            ], 'id = ?', [$clientId]);

            return ['statut' => 'ok', 'email' => $email, 'changement' => true];
        }

        // Cas 2 : l'adresse en usage (inscription), sans changement en cours
        if ($enAttente === '' && $actuel === $email) {
            $this->consommer($lienId, $maintenant);
            $this->db->update('clients', ['email_verified_at' => $maintenant], 'id = ?', [$clientId]);

            return ['statut' => 'ok', 'email' => $email, 'changement' => false];
        }

        // Lien périmé : l'adresse a été changée depuis son envoi
        $this->consommer($lienId, $maintenant);

        return $invalide;
    }

    /**
     * Envoi simulé, comme pour la réinitialisation du mot de passe : le lien est écrit dans un journal.
     */
    public function journaliserEnvoi(string $email, string $lien, string $dossierLog): bool
    {
        if (!is_dir($dossierLog)) {
            mkdir($dossierLog, 0775, true);
        }

        $ligne = json_encode([
            'date' => date('Y-m-d H:i:s'),
            'email' => $email,
            'lien' => $lien,
            'expiration' => date('Y-m-d H:i:s', time() + self::DUREE_VALIDITE),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return file_put_contents(
            rtrim($dossierLog, '/\\') . '/email_verification.log',
            $ligne . PHP_EOL,
            FILE_APPEND | LOCK_EX
        ) !== false;
    }

    private function consommer(int $lienId, string $maintenant): void
    {
        $this->db->update(
            'email_verifications',
            ['used_at' => $maintenant, 'token_hash' => null],
            'id = ?',
            [$lienId]
        );
    }
}
