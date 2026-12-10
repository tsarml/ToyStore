-- Les prix du catalogue étaient saisis à l'échelle de l'euro (ex. 4.10). On passe tout en ariary (1 euro = 5 000 Ar).
-- Garde-fou : la conversion ne se fait que si le plus gros prix du catalogue est encore inférieur à 1 000,
-- donc elle ne peut pas s'appliquer deux fois. Les commandes passent d'abord (elles dépendent de ce test), le catalogue en dernier.

UPDATE paiements SET montant = montant * 5000
WHERE (SELECT MAX(prix) FROM jouets) < 1000;

UPDATE detail_commande SET prix_unitaire = prix_unitaire * 5000
WHERE (SELECT MAX(prix) FROM jouets) < 1000;

UPDATE commandes SET total = total * 5000
WHERE (SELECT MAX(prix) FROM jouets) < 1000;

-- Catalogue : arrondi à 500 Ar près pour des prix lisibles (4.10 -> 20 500 Ar)
UPDATE jouets SET prix = ROUND(prix * 5000 / 500.0) * 500
WHERE (SELECT MAX(prix) FROM jouets) < 1000;
