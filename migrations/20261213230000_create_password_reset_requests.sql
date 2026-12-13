CREATE TABLE password_reset_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NULL REFERENCES clients(id) ON DELETE SET NULL,
    email_hash TEXT NOT NULL,
    ip_hash TEXT NOT NULL,
    token_hash TEXT UNIQUE,
    created_at TEXT NOT NULL,
    expires_at TEXT,
    used_at TEXT
);

CREATE INDEX idx_password_reset_email
ON password_reset_requests(email_hash, created_at);

CREATE INDEX idx_password_reset_ip
ON password_reset_requests(ip_hash, created_at);

CREATE INDEX idx_password_reset_client
ON password_reset_requests(client_id);