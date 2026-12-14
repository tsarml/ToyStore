-- Vérification de l'adresse e-mail : suivi sur le client et jetons à usage unique
ALTER TABLE clients ADD COLUMN email_verified_at TEXT DEFAULT NULL;
ALTER TABLE clients ADD COLUMN email_en_attente TEXT DEFAULT NULL;

-- Les comptes qui existent déjà sont considérés comme vérifiés, sinon ils ne pourraient plus commander
UPDATE clients SET email_verified_at = datetime('now') WHERE email_verified_at IS NULL;

-- Un jeton = un lien envoyé. On ne garde que son empreinte (hash), jamais le jeton lui-même.
-- La colonne email dit quelle adresse ce lien confirme : l'adresse actuelle ou la nouvelle adresse en attente.
CREATE TABLE email_verifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
    email TEXT NOT NULL,
    token_hash TEXT UNIQUE,
    created_at TEXT NOT NULL,
    expires_at TEXT NOT NULL,
    used_at TEXT
);

CREATE INDEX idx_email_verifications_client
ON email_verifications(client_id, created_at);
