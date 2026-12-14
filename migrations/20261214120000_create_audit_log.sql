-- Journal des actions sensibles (AuditLog).
-- Jamais de mot de passe, de jeton ni d'adresse saisie ici : seulement qui a fait quoi, sur quoi, et quand.
-- Pas de clé étrangère : le journal doit survivre à la suppression définitive d'un compte.
CREATE TABLE audit_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    created_at TEXT NOT NULL,
    action TEXT NOT NULL,
    acteur_id INTEGER NULL,
    cible_type TEXT NULL,
    cible_id INTEGER NULL,
    detail TEXT NULL,
    ip_hash TEXT NULL
);

CREATE INDEX idx_audit_log_date
ON audit_log(created_at);

CREATE INDEX idx_audit_log_action
ON audit_log(action, created_at);

CREATE INDEX idx_audit_log_acteur
ON audit_log(acteur_id, created_at);
