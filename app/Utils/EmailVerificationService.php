<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

class EmailVerificationService
{
    private const DUREE_VALIDITE = 1800;
    private const PERIODE_LIMITE = 900;
    private const MAX_EMAIL = 3;
    private const MAX_IP = 10;

    private SimplePdo $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * Génère un lien de vérification pour une inscription.
     */
    public function demanderInscription(int $clientId, string $ip): ?string
    {
        $client = $this->db->fetchRow(
            'SELECT id, email, email_verified_at
             FROM clients
             WHERE id = ? AND deleted_at IS NULL',
            [$clientId]
        );

        if ($client === null || $client['email_verified_at'] !== null) {
            return null;
        }

        return $this->creerDemande(
            $clientId,
            (string) $client['email'],
            $ip,
            'registration'
        );
    }

    /**
     * Demande de vérification pour une nouvelle adresse.
     */
    public function demanderChangement(
        int $clientId,
        string $nouvelEmail,
        string $ip
    ): ?string {
        $nouvelEmail = strtolower(trim($nouvelEmail));

        $client = $this->db->fetchRow(
            'SELECT id FROM clients
             WHERE id = ? AND deleted_at IS NULL',
            [$clientId]
        );

        if ($client === null) {
            return null;
        }

        $existe = (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM clients
             WHERE email = ? AND id <> ?',
            [$nouvelEmail, $clientId]
        );

        if ($existe > 0) {
            return null;
        }

        return $this->creerDemande(
            $clientId,
            $nouvelEmail,
            $ip,
            'change'
        );
    }

    /**
     * Création d'une demande avec limitation du nombre d'envois.
     */
    private function creerDemande(
        int $clientId,
        string $email,
        string $ip,
        string $purpose
    ): ?string {
        $email = strtolower(trim($email));

        $emailHash = hash('sha256', $email);
        $ipHash = hash('sha256', $ip);

        $maintenant = date('Y-m-d H:i:s');
        $limite = date(
            'Y-m-d H:i:s',
            time() - self::PERIODE_LIMITE
        );

        $this->db->delete(
            'email_verification_requests',
            'created_at < ?',
            [date('Y-m-d H:i:s', time() - 2592000)]
        );

        $nbEmail = (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM email_verification_requests
             WHERE email_hash = ? AND created_at >= ?',
            [$emailHash, $limite]
        );

        $nbIp = (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM email_verification_requests
             WHERE ip_hash = ? AND created_at >= ?',
            [$ipHash, $limite]
        );

        if (
            $nbEmail >= self::MAX_EMAIL
            || $nbIp >= self::MAX_IP
        ) {
            return null;
        }

        // Invalidation des anciennes demandes du même objectif.
        $this->db->update(
            'email_verification_requests',
            [
                'used_at' => $maintenant,
                'token_hash' => null,
            ],
            'client_id = ? AND purpose = ?
             AND used_at IS NULL AND token_hash IS NOT NULL',
            [$clientId, $purpose]
        );

        $token = bin2hex(random_bytes(32));

        $this->db->insert('email_verification_requests', [
            'client_id' => $clientId,
            'email' => $email,
            'email_hash' => $emailHash,
            'ip_hash' => $ipHash,
            'token_hash' => hash('sha256', $token),
            'purpose' => $purpose,
            'created_at' => $maintenant,
            'expires_at' => date(
                'Y-m-d H:i:s',
                time() + self::DUREE_VALIDITE
            ),
            'used_at' => null,
        ]);

        return $token;
    }

    /**
     * Renvoi d'un lien à une adresse non vérifiée.
     */
    public function renvoyer(string $email, string $ip): ?string
    {
        $email = strtolower(trim($email));

        $client = $this->db->fetchRow(
            'SELECT id, email_verified_at
             FROM clients
             WHERE email = ? AND deleted_at IS NULL',
            [$email]
        );

        if (
            $client === null
            || $client['email_verified_at'] !== null
        ) {
            return null;
        }

        return $this->demanderInscription(
            (int) $client['id'],
            $ip
        );
    }

    /**
     * Vérifie la validité du jeton.
     */
    public function jetonValide(string $token): bool
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return false;
        }

        $demande = $this->db->fetchRow(
            'SELECT id
             FROM email_verification_requests
             WHERE token_hash = ?
               AND used_at IS NULL
               AND expires_at > ?',
            [
                hash('sha256', $token),
                date('Y-m-d H:i:s'),
            ]
        );

        return $demande !== null;
    }

    /**
     * Valide une adresse ou applique un changement d'adresse.
     */
    public function verifier(string $token): bool
    {
        if (!$this->jetonValide($token)) {
            return false;
        }

        $maintenant = date('Y-m-d H:i:s');

        $demande = $this->db->fetchRow(
            'SELECT id, client_id, email, purpose
             FROM email_verification_requests
             WHERE token_hash = ?
               AND used_at IS NULL
               AND expires_at > ?',
            [
                hash('sha256', $token),
                $maintenant,
            ]
        );

        if ($demande === null) {
            return false;
        }

        $this->db->beginTransaction();

        try {
            $consomme = $this->db->update(
                'email_verification_requests',
                [
                    'used_at' => $maintenant,
                    'token_hash' => null,
                ],
                'id = ? AND used_at IS NULL AND expires_at > ?',
                [(int) $demande['id'], $maintenant]
            );

            if ($consomme <= 0) {
                $this->db->rollBack();
                return false;
            }

            $clientId = (int) $demande['client_id'];

            if ($demande['purpose'] === 'change') {
                $emailExiste = (int) $this->db->fetchField(
                    'SELECT COUNT(*) FROM clients
                     WHERE email = ? AND id <> ?',
                    [(string) $demande['email'], $clientId]
                );

                if ($emailExiste > 0) {
                    $this->db->rollBack();
                    return false;
                }

                $this->db->update(
                    'clients',
                    ['email' => (string) $demande['email']],
                    'id = ? AND deleted_at IS NULL',
                    [$clientId]
                );
            } else {
                $this->db->update(
                    'clients',
                    ['email_verified_at' => $maintenant],
                    'id = ? AND deleted_at IS NULL',
                    [$clientId]
                );
            }

            // Invalidation des autres demandes de ce client.
            $this->db->update(
                'email_verification_requests',
                [
                    'used_at' => $maintenant,
                    'token_hash' => null,
                ],
                'client_id = ? AND used_at IS NULL',
                [$clientId]
            );

            $this->db->commit();

            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Retourne l'adresse en attente de vérification.
     */
    public function emailEnAttente(int $clientId): ?string
    {
        $demande = $this->db->fetchRow(
            'SELECT email
             FROM email_verification_requests
             WHERE client_id = ?
               AND purpose = ?
               AND used_at IS NULL
               AND token_hash IS NOT NULL
               AND expires_at > ?
             ORDER BY id DESC LIMIT 1',
            [
                $clientId,
                'change',
                date('Y-m-d H:i:s'),
            ]
        );

        return $demande === null
            ? null
            : (string) $demande['email'];
    }
}