<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

class PasswordResetService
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
     * Crée une demande de réinitialisation.
     *
     * Retourne le jeton brut uniquement si le compte existe
     * et si les limites de demandes sont respectées.
     */
    public function demander(string $email, string $ip): ?string
    {
        $email = strtolower(trim($email));

        $emailHash = hash('sha256', $email);
        $ipHash = hash('sha256', $ip);

        $maintenant = date('Y-m-d H:i:s');
        $limite = date('Y-m-d H:i:s', time() - self::PERIODE_LIMITE);

        // Nettoyage des anciennes demandes (30 jours)
        $this->db->delete(
            'password_reset_requests',
            'created_at < ?',
            [date('Y-m-d H:i:s', time() - 2592000)]
        );

        // Limitation par adresse e-mail
        $nbEmail = (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM password_reset_requests
             WHERE email_hash = ? AND created_at >= ?',
            [$emailHash, $limite]
        );

        // Limitation par adresse IP
        $nbIp = (int) $this->db->fetchField(
            'SELECT COUNT(*) FROM password_reset_requests
             WHERE ip_hash = ? AND created_at >= ?',
            [$ipHash, $limite]
        );

        if ($nbEmail >= self::MAX_EMAIL || $nbIp >= self::MAX_IP) {
            return null;
        }

        // Recherche uniquement parmi les comptes actifs
        $client = $this->db->fetchRow(
            'SELECT id FROM clients
             WHERE email = ? AND deleted_at IS NULL',
            [$email]
        );

        $clientId = $client !== null
            ? (int) $client['id']
            : null;

        $token = null;
        $tokenHash = null;
        $expiration = null;

        if ($clientId !== null) {
            // Invalide les anciens jetons encore actifs
            $this->db->update(
                'password_reset_requests',
                [
                    'used_at' => $maintenant,
                    'token_hash' => null,
                ],
                'client_id = ? AND used_at IS NULL AND token_hash IS NOT NULL',
                [$clientId]
            );

            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);

            $expiration = date(
                'Y-m-d H:i:s',
                time() + self::DUREE_VALIDITE
            );
        }

        // On enregistre également les demandes des adresses inconnues.
        // Cela évite de contourner la limitation par adresse e-mail.
        $this->db->insert('password_reset_requests', [
            'client_id' => $clientId,
            'email_hash' => $emailHash,
            'ip_hash' => $ipHash,
            'token_hash' => $tokenHash,
            'created_at' => $maintenant,
            'expires_at' => $expiration,
            'used_at' => null,
        ]);

        return $token;
    }

    /**
     * Vérifie si un jeton est encore utilisable.
     */
    public function jetonValide(string $token): bool
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return false;
        }

        $tokenHash = hash('sha256', $token);

        $reset = $this->db->fetchRow(
            'SELECT pr.id
             FROM password_reset_requests pr
             INNER JOIN clients cl ON cl.id = pr.client_id
             WHERE pr.token_hash = ?
               AND pr.used_at IS NULL
               AND pr.expires_at > ?
               AND cl.deleted_at IS NULL',
            [$tokenHash, date('Y-m-d H:i:s')]
        );

        return $reset !== null;
    }

    /**
     * Réinitialise le mot de passe et invalide le jeton.
     */
    public function reinitialiser(
        string $token,
        string $nouveauMotDePasse
    ): bool {
        if (!$this->jetonValide($token)) {
            return false;
        }

        $tokenHash = hash('sha256', $token);
        $maintenant = date('Y-m-d H:i:s');

        $reset = $this->db->fetchRow(
            'SELECT pr.id, pr.client_id
             FROM password_reset_requests pr
             INNER JOIN clients cl ON cl.id = pr.client_id
             WHERE pr.token_hash = ?
               AND pr.used_at IS NULL
               AND pr.expires_at > ?
               AND cl.deleted_at IS NULL',
            [$tokenHash, $maintenant]
        );

        if ($reset === null) {
            return false;
        }

        $resetId = (int) $reset['id'];
        $clientId = (int) $reset['client_id'];

        $this->db->beginTransaction();

        try {
            // Consomme le jeton : une seule utilisation possible.
            $consomme = $this->db->update(
                'password_reset_requests',
                [
                    'used_at' => $maintenant,
                    'token_hash' => null,
                ],
                'id = ? AND used_at IS NULL AND expires_at > ?',
                [$resetId, $maintenant]
            );

            if ($consomme <= 0) {
                $this->db->rollBack();
                return false;
            }

            // Mise à jour du mot de passe
            $this->db->update(
                'clients',
                [
                    'mot_de_passe_hash' => password_hash(
                        $nouveauMotDePasse,
                        PASSWORD_DEFAULT
                    ),
                ],
                'id = ? AND deleted_at IS NULL',
                [$clientId]
            );

            // Invalidation des autres jetons du client
            $this->db->update(
                'password_reset_requests',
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
}