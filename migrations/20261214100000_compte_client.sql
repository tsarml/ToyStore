-- Page « Mon compte » : photo, e-mail de secours et mode de paiement préféré
ALTER TABLE clients ADD COLUMN email_secours TEXT DEFAULT NULL;
ALTER TABLE clients ADD COLUMN photo TEXT DEFAULT NULL;
ALTER TABLE clients ADD COLUMN mode_paiement_prefere_id INTEGER DEFAULT NULL REFERENCES modes_paiement(id);

-- Les quatre modes proposés au client (Espèces avait été retiré s'il n'avait jamais servi)
INSERT OR IGNORE INTO modes_paiement (libelle) VALUES ('MVola'), ('Orange Money'), ('Airtel Money'), ('Espèces à la livraison');
