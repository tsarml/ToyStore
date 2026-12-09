
INSERT OR IGNORE INTO categories (nom) VALUES
('Poupées'), ('Jeux de construction'), ('Jeux de société'),
('Voitures et véhicules'), ('Jeux éducatifs'), ('Jeux créatifs'), ('Figurines');


-- Jouets supplémentaires
INSERT INTO jouets (nom, reference, description, prix, stock, categorie_id) VALUES

-- Poupées
('Poupée princesse', 'POU-001', 'Poupée avec robe de princesse.', 25.00, 8,
 (SELECT id FROM categories WHERE nom = 'Poupées')),

-- Jeux de construction
('Blocs de construction', 'CON-001', 'Boîte de 100 briques colorées.', 30.00, 12,
 (SELECT id FROM categories WHERE nom = 'Jeux de construction')),

-- Jeux de société
('Jeu de mémoire', 'SOC-001', 'Jeu pour développer la mémoire.', 18.00, 7,
 (SELECT id FROM categories WHERE nom = 'Jeux de société')),

-- Voitures et véhicules
('Camion miniature', 'VEH-001', 'Petit camion jouet.', 14.00, 10,
 (SELECT id FROM categories WHERE nom = 'Voitures et véhicules')),

-- Jeux éducatifs
('Alphabet interactif', 'EDU-001', 'Jeu pour apprendre les lettres.', 20.00, 6,
 (SELECT id FROM categories WHERE nom = 'Jeux éducatifs')),

-- Jeux créatifs
('Kit de dessin', 'CRE-001', 'Kit avec crayons et feuilles.', 16.00, 9,
 (SELECT id FROM categories WHERE nom = 'Jeux créatifs')),

-- Figurines
('Figurine dinosaure', 'FIG-001', 'Figurine de dinosaure articulée.', 11.00, 15,
 (SELECT id FROM categories WHERE nom = 'Figurines'));
