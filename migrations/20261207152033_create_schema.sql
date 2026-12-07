CREATE TABLE categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL UNIQUE
);

CREATE TABLE jouets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    reference TEXT,
    description TEXT,
    prix REAL NOT NULL,
    stock INTEGER NOT NULL DEFAULT 0,
    image TEXT,
    categorie_id INTEGER NOT NULL REFERENCES categories(id)
);

CREATE TABLE clients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    telephone TEXT,
    email TEXT NOT NULL UNIQUE,
    adresse TEXT,
    mot_de_passe_hash TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'client'
);

CREATE TABLE modes_paiement (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE
);

CREATE TABLE paniers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL REFERENCES clients(id),
    statut TEXT NOT NULL DEFAULT 'en_cours',
    created_at TEXT
);

CREATE TABLE detail_panier (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    panier_id INTEGER NOT NULL REFERENCES paniers(id),
    jouet_id INTEGER NOT NULL REFERENCES jouets(id),
    quantite INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE commandes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    panier_id INTEGER NOT NULL REFERENCES paniers(id),
    mode_paiement_id INTEGER NOT NULL REFERENCES modes_paiement(id),
    total REAL NOT NULL,
    created_at TEXT
);