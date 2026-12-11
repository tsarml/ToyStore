-- Âge minimum recommandé (0 = dès la naissance), utilisé par le filtre d'âge.
ALTER TABLE jouets ADD COLUMN age_min INTEGER NOT NULL DEFAULT 0;

-- Âges des jouets déjà présents
UPDATE jouets SET age_min = 0 WHERE reference = 'PEL-001';
UPDATE jouets SET age_min = 6 WHERE reference = 'PUZ-001';
UPDATE jouets SET age_min = 3 WHERE reference = 'VOI-001';
