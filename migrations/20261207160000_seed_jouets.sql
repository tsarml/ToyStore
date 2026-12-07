-- Données de départ pour tester le catalogue (à supprimer ensuite si besoin).
INSERT INTO categories (nom) VALUES ('Peluches'), ('Puzzles'), ('Voitures');

INSERT INTO jouets (nom, reference, description, prix, stock, categorie_id) VALUES
    ('Ours en peluche', 'PEL-001', 'Peluche douce de 30 cm.', 15.50, 10, 1),
    ('Puzzle 500 pièces', 'PUZ-001', 'Puzzle paysage de montagne.', 12.90, 5, 2),
    ('Petite voiture rouge', 'VOI-001', 'Voiture en métal à rouler.', 6.00, 0, 3);
