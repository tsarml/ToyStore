-- Paiements d'une commande : un client peut payer en plusieurs fois.
-- La commande passe de 'draft' (En cours de paiement) à 'validated' quand la somme payée atteint le total.
CREATE TABLE paiements (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    commande_id INTEGER NOT NULL REFERENCES commandes(id),
    mode_paiement_id INTEGER NOT NULL REFERENCES modes_paiement(id),
    montant REAL NOT NULL CHECK (montant > 0),
    created_at TEXT
);

CREATE INDEX idx_paiements_commande ON paiements (commande_id);

-- Modes de paiement : mobile money et carte bancaire
INSERT OR IGNORE INTO modes_paiement (libelle) VALUES ('Carte bancaire');

-- On retire les anciens modes seulement s'ils n'ont servi à aucune commande
DELETE FROM modes_paiement
WHERE libelle IN ('Espèces à la livraison', 'Virement bancaire')
  AND id NOT IN (SELECT mode_paiement_id FROM commandes);

-- Les commandes déjà validées ou livrées sont considérées comme payées en totalité à la date de commande
INSERT INTO paiements (commande_id, mode_paiement_id, montant, created_at)
SELECT id, mode_paiement_id, total, created_at
FROM commandes
WHERE statut IN ('validated', 'delivered') AND total > 0;
