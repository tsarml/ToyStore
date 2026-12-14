ALTER TABLE clients ADD COLUMN email_verified_at TEXT;

-- Les comptes existants restent vérifiés.
UPDATE clients
SET email_verified_at = CURRENT_TIMESTAMP
WHERE email_verified_at IS NULL;

CREATE TABLE email_verification_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
    email TEXT NOT NULL,
    email_hash TEXT NOT NULL,
    ip_hash TEXT NOT NULL,
    token_hash TEXT UNIQUE,
    purpose TEXT NOT NULL,
    created_at TEXT NOT NULL,
    expires_at TEXT,
    used_at TEXT
);

CREATE INDEX idx_email_verification_email
ON email_verification_requests(email_hash, created_at);

CREATE INDEX idx_email_verification_ip
ON email_verification_requests(ip_hash, created_at);

CREATE INDEX idx_email_verification_client
ON email_verification_requests(client_id);