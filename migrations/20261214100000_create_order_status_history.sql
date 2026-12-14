CREATE TABLE IF NOT EXISTS historique_statuts_commandes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    commande_id INTEGER NOT NULL REFERENCES commandes(id) ON DELETE CASCADE,
    ancien_statut TEXT,
    nouveau_statut TEXT NOT NULL,
    utilisateur_id INTEGER REFERENCES clients(id) ON DELETE SET NULL,
    created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_historique_statuts_commande
ON historique_statuts_commandes(commande_id, created_at, id);

CREATE INDEX IF NOT EXISTS idx_historique_statuts_utilisateur
ON historique_statuts_commandes(utilisateur_id);
