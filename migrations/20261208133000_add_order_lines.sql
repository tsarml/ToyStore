ALTER TABLE commandes
ADD COLUMN statut TEXT NOT NULL DEFAULT 'draft'
CHECK (statut IN ('draft', 'validated', 'delivered', 'cancelled'));

CREATE TABLE detail_commande (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    commande_id INTEGER NOT NULL REFERENCES commandes(id),
    jouet_id INTEGER NOT NULL REFERENCES jouets(id),
    quantite INTEGER NOT NULL CHECK (quantite > 0),
    prix_unitaire REAL NOT NULL CHECK (prix_unitaire >= 0),
    UNIQUE (commande_id, jouet_id)
);