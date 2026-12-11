# Suivi d'avancement du binôme : niveau 2 

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.
> L'usage de l'IA est autorisé. Chaque usage se déclare dans la section « Usage de l'IA » et chaque code généré doit être compris, testé et expliqué par les deux membres.

## Identité du binôme

| Champ | Valeur |
|---|---|
| Membre 1 (user git) | Soon21Aura |
| ETU 1 (numéro étudiant du membre 1) | ETU004159 |
| Membre 2 (user git) | tsarml |
| ETU 2 (numéro étudiant du membre 2) | ETU004274 |
| Contexte choisi (gargote, papeterie, autre) | Vente de jouet |
| Nom du projet | ToyStore |
| Adresse du dépôt Git | https://github.com/tsarml/ToyStore.git |

**Légende des statuts :** `À faire` · `En cours` · `Terminé` · `Bloqué`

---

## Prérequis : niveau 1 validé

- [x] Inscription, connexion et déconnexion fonctionnent (mot de passe haché)
- [x] Les rôles et la protection des routes fonctionnent
- [x] Les clients : liste, détail, création, modification et suppression avec confirmation
- [x] La base SQLite se recrée à partir de `schema.sql` et `seed.sql`
- [x] Le `README` permet de lancer le projet

**Points du niveau 1 encore fragiles à corriger avant de continuer :** …

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Produits et catégories | Terminé | 08-12-2026 |
| 2 | Commandes et lignes de commande | À faire | … |
| 3 | Tri, recherche et filtres | À faire | … |
| 4 | Formulaires complets | À faire | … |
| 5 | Suppression logique et suppression définitive | À faire | … |
| 6 | Tableau de bord | À faire | … |
| 7 | Profil et paramètres | À faire | … |
| 8 | Navigation et retours à l'utilisateur | À faire | … |
| 9 | Design finalisé | À faire | … |
| 10 | Jalon final et démonstration | À faire | … |

---

## Étape 1 : Produits et catégories

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tables `Category` et `Product` ajoutées au schéma | [x] | 08-12-2026 | ETU004159 |
| Liste des produits avec leur catégorie | [x] | 08-12-2026  | ETU004274 |
| Détail d'un produit | [x] | 08-12-2026  | ETU4274 |
| Création et modification d'un produit (prix, stock, catégorie) | [x] | 08-12-2026  | les deux |
| Droits : lecture pour l'utilisateur, écriture pour le gestionnaire | [x] | 08-12-2026  | les deux |

**Choix de modélisation justifiés (clés étrangères, contraintes sur le prix et le stock) :**

-Clés étrangères : La table `jouets` possède une clé étrangère `categorie_id` qui référence la table `categories`. Cela permet d'associer chaque jouet à une catégorie existante et d'éviter les références à des catégories inexistantes.
-Contraintes sur le prix : Le prix doit être positif ou nul afin d'éviter les valeurs négatives.
-Contraintes sur le stock : Le stock doit être un nombre entier positif ou nul. Cela empêche d'enregistrer des quantités négatives ou des valeurs décimales.

---

## Étape 2 : Commandes et lignes de commande

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tables `Order` et `OrderLine` ajoutées au schéma | [x] | 08-12-2026 | … |
| Création d'une commande avec plusieurs lignes | [x] | 08-12-2026 | … |
| Prix unitaire copié dans la ligne (`unit_price`) | [x] | 08-12-2026 | … |
| Total de la commande recalculé à chaque modification des lignes | [ ] | … | … |
| Statuts (draft, validated, delivered, cancelled) et changements de statut | [x] | 10-12-2026 | … |
| Liste et détail d'une commande avec le client et les lignes | [x] | 10-12-2026 | … |
| Un utilisateur ne modifie que ses propres commandes | [x] | 10-12-2026 | … |
| Annulation d'une commande par le gestionnaire | [x] | 08-12-2026 | … |

**Explication en 3 lignes : comment le total d'une commande est calculé et pourquoi le prix unitaire est copié :**

Le total est la somme, pour chaque ligne, du prix unitaire multiplié par la quantité. Il est calculé quand la commande est créée à partir du panier, puis enregistré dans `commandes.total`.
Le prix de chaque jouet est copié dans `detail_commande.prix_unitaire` à ce moment-là. Si le prix d'un jouet change plus tard, les anciennes commandes gardent le prix payé par le client.
Sans cette copie, le total et le chiffre d'affaires du tableau de bord changeraient après coup, et les commandes passées seraient fausses.

**Test réalisé pour vérifier la règle des droits (exemple : un utilisateur ouvre la commande d'un autre) et résultat :**


---

## Étape 3 : Tri, recherche et filtres

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tri par colonne sur l'ensemble des données (côté serveur) | [x] | 09-12-2026 | ETU004159 |
| Recherche textuelle avec délai de déclenchement | [x] | 09-12-2026 | ETU004159 |
| Filtres (statut, date, catégorie) | [x] | 09-12-2026 | ETU004159 |
| Paramètres de tri, de recherche et de filtre conservés dans l'adresse | [x] | 09-12-2026 | ETU004159|
| Message clair quand aucun résultat ne correspond | [x] | 09-12-2026 | ETU004159|

**Explication en 3 lignes : chemin d'un filtre depuis la page jusqu'à la requête SQL :**

Le formulaire GET de la page envoie les filtres dans l'adresse (par exemple `/jouets?categories[]=3&prix_max=20&sort=prix`). `JouetController::index` lit ces paramètres, les convertit en entier ou en nombre, tri et tranches d'âge limités à une liste autorisée puis les passe à `JouetService::lister`. `construireWhere` transforme chaque filtre en condition SQL avec des `?`, donc sans risque d'injection, et la même clause WHERE sert au `COUNT(*)` et au `SELECT ... ORDER BY ... LIMIT 12 OFFSET`. Pour les commandes, le chemin est le même avec `CommandeController::historique` et `CommandeService::lister` (statut, dates, tri).

**Test avec un grand nombre de lignes (nombre utilisé, temps constaté) :** 178 jouets répartis dans 57 catégories (données du projet, sans ajout). Temps de réponse de la page `/jouets`, mesuré sur 10 essais par adresse en local :

| Test | Temps moyen | Maximum |
|---|---|---|
| Sans filtre | 9 ms | 11 ms |
| Tri par prix décroissant | 8 ms | 10 ms |
| Recherche « mini » | 7 ms | 7 ms |
| Catégories 1 et 2 + prix maximum 30 | 9 ms | 11 ms |
| Âge 3-5 ans + en stock + tri par catégorie | 7 ms | 7 ms |
| Recherche sans résultat (« zzzzzz ») | 8 ms | 10 ms |

Toutes les pages répondent en moins de 15 ms, avec 12 jouets affichés par page (15 pages au total).

---

## Étape 4 : Formulaires complets

- [x] Message d'erreur affiché près du champ concerné
- [ ] Saisie conservée après une erreur
- [ ] Protection contre le double envoi (bouton désactivé ou jeton)
- [ ] Validation côté serveur au moins aussi stricte que côté client
- [ ] Règles de validation de chaque formulaire listées dans le tableau ci-dessous

| Formulaire | Règles de validation | Message d'erreur affiché |
|---|---|---|
| … | … | … |

---

## Étape 5 : Suppression logique et suppression définitive

- [ ] Champ `deleted_at` présent sur les entités concernées
- [ ] La suppression normale remplit `deleted_at` au lieu d'effacer la ligne
- [ ] Les listes et les recherches ignorent les lignes supprimées
- [ ] Suppression définitive réservée à l'administrateur
- [ ] Règle appliquée aux données liées (blocage, cascade ou autre) documentée

**Règle choisie pour les données liées et justification :**

…

---

## Étape 6 : Tableau de bord

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Commandes du jour | [x] | 09-12-2026 | … |
| Chiffre d'affaires | [x] | 09-12-2026 | … |
| Commandes en attente | [x] | 09-12-2026 | … |
| Choix de la période | [x] | 09-12-2026 | … |
| Graphique d'évolution adapté à la donnée | [x] | 09-12-2026 | … |
| Totaux identiques à ceux des listes | [ ] | … | … |

**Type de graphique choisi et justification :** 
Choix d'une courbe avec la zone colorée en dessous pour le chiffre d'affaires par jour. On voit directement si les ventes montent ou descendent d'un jour à l'autre. Les barres servent à mieux comparer certaines choses entre elles. Les jours où il n'y a eu aucune vente, on met 0, sinon la courbe sauterait des dates. 
Ajout de 3 autres graphes : un anneau pour voir combien il y a de commandes par statut (validée, livrée, annulée...), et deux graphes en barres pour les jouets les plus vendus et le chiffre d'affaires par catégorie.

**Requête SQL principale du tableau de bord (à coller) :**

```sql
SELECT date(created_at) AS jour, COUNT(*) AS nb, SUM(total) AS ca
FROM commandes
WHERE statut IN ('validated','delivered')
  AND date(created_at) BETWEEN :debut AND :fin
GROUP BY date(created_at)
ORDER BY jour;
```

```sql
…
```

---

## Étape 7 : Profil et paramètres

- [x] Modification du nom et de l'e-mail
- [x] Changement de mot de passe avec saisie de l'ancien
- [x] Aucun champ « rôle » accepté dans une requête de profil
- [x] Test réalisé pour vérifier que le rôle ne peut pas être modifié depuis le profil

**Résultat du test :** Réussi. Connecté avec un compte `client`, envoi de `POST /compte/profil` avec un champ ajouté à la main `role=admin` (puis `role[]=admin` et `?role=admin` dans l'adresse). Le nom a été modifié, mais le rôle est resté `client` en base, et `/tableau-de-bord` répond toujours 403. Le contrôleur ne lit que `nom`, `email` et `mot_de_passe_actuel`, et la requête `UPDATE` n'écrit que `nom` et `email`. Test automatisé : `tests/Unit/ProfilTest.php`.

---

## Étape 8 : Navigation et retours à l'utilisateur

- [ ] Fil d'Ariane sur les écrans de détail et de formulaire
- [ ] Retour arrière et rafraîchissement sans perte de contexte
- [ ] Message de succès et d'erreur après chaque action
- [ ] Indicateur de chargement ou retour visuel après une action
- [ ] État « liste vide » avec consigne
- [ ] Aucune trace technique affichée à l'utilisateur
- [ ] Messages accompagnés d'un texte ou d'une icône, pas seulement de la couleur

**Écrans testés avec le bouton « retour » du navigateur et le rafraîchissement :** …

---

## Étape 9 : Design finalisé

- [ ] Charte d'une page (logo, couleur principale, couleur d'accent, ton des messages)
- [ ] Composants cohérents (trois niveaux de boutons au maximum, champs et tableaux homogènes)
- [x] Contraste du texte vérifié avec un outil (valeur mesurée : …)
- [x] Affichage correct sur téléphone
- [ ] Parcours « prendre une commande » testé auprès d'au moins une personne extérieure au binôme

**Remarques de la personne qui a testé et corrections apportées :**

…

---

## Étape 10 : Jalon final et démonstration

- [ ] Dépôt Git propre, avec un historique de commits lisible
- [ ] `README` à jour (installation, lancement, comptes de démonstration)
- [ ] `schema.sql` et `seed.sql` à jour
- [ ] Maquettes et charte ajoutées au dépôt
- [ ] Note de recherche complète, sources incluses

**Scénario de démonstration réalisé sans erreur :**

- [ ] S'inscrire, puis se connecter
- [ ] Créer un client avec une erreur volontaire dans le formulaire, puis la corriger
- [ ] Créer une commande de deux lignes pour ce client
- [ ] Filtrer et trier la liste des commandes, puis ouvrir le détail de l'une d'elles
- [ ] Tenter une action interdite avec un compte utilisateur et obtenir un refus clair
- [ ] Supprimer un élément avec confirmation et vérifier le comportement des données liées
- [ ] Consulter le tableau de bord et vérifier la cohérence des totaux avec les listes
- [ ] Changer son mot de passe en saisissant l'ancien

**Adresse du dernier commit : …**

---

## Usage de l'IA

Une ligne par usage significatif (génération de code, correction d'erreur, explication, idée de conception).

| Étape | Outil utilisé | Demande faite (résumée) | Vérification effectuée | Modifications apportées au résultat |
|---|---|---|---|---|
| … | … | … | … | … |

**Un exemple où la réponse de l'IA était fausse ou inadaptée, et la façon de le repérer :**

…

**Une notion comprise grâce à l'IA et expliquée ici avec les mots du binôme :**

…

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| … | … | … | … | … |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 (ETU 1) | … |
| Membre 2 (ETU 2) | … |

---

## Bilan du binôme

**Points réussis :** …

**Difficultés principales du projet :** …

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** …

**Points à reprendre avec l'enseignant :** …
