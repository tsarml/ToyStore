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
| 1 | Produits et catégories | À faire | … |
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
| Tables `Order` et `OrderLine` ajoutées au schéma | [x] | 08-12-2026 | ETU004274 |
| Création d'une commande avec plusieurs lignes | [x] | 08-12-2026 | ETU004274 |
| Prix unitaire copié dans la ligne (`unit_price`) | [x] | 08-12-2026| ETU004274 |
| Total de la commande recalculé à chaque modification des lignes | [x] | 09-12-2026 | les deux |
| Statuts (draft, validated, delivered, cancelled) et changements de statut | [ ] | 09-12-2026 | ETU004274 |
| Liste et détail d'une commande avec le client et les lignes | [x] | 08-12-2026 | ETU004274 |
| Un utilisateur ne modifie que ses propres commandes | [x] | 09-12-2026 | ETU004274 |
| Annulation d'une commande par le gestionnaire | [x] | 09-12-2026 | ETU004274 |

**Explication en 3 lignes : comment le total d'une commande est calculé et pourquoi le prix unitaire est copié :**
Le total d'une commande est calculé en additionnant les sous-totaux de chaque ligne (quantité × prix unitaire).
Le prix unitaire est copié depuis le catalogue au moment de la commande afin de conserver le prix appliqué lors de l'achat.
Comme ça, même si le prix du jouet change dans le catalogue, le montant de l'ancienne commande ne change pas.

**Test réalisé pour vérifier la règle des droits (exemple : un utilisateur ouvre la commande d'un autre) et résultat :**
On s'est connecté avec un compte client et on a essayé d'ouvrir directement une commande appartenant à un autre client.
L'application a refusé l'accès et a affiché une erreur 404.
Le test est réussi : un client ne peut consulter que ses propres commandes, alors qu'un administrateur peut consulter toutes les commandes.

---

## Étape 3 : Tri, recherche et filtres

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tri par colonne sur l'ensemble des données (côté serveur) | [x] | ETU004159 | 09-12-2026 |
| Recherche textuelle avec délai de déclenchement | [x] | ETU004159 | 09-12-2026 |
| Filtres (statut, date, catégorie) | [x] | ETU004159 | 09-12-2026 |
| Paramètres de tri, de recherche et de filtre conservés dans l'adresse | [x] | ETU004159 | 09-12-2026 |
| Message clair quand aucun résultat ne correspond | [x] | ETU004159 | 09-12-2026 |

**Explication en 3 lignes : chemin d'un filtre depuis la page jusqu'à la requête SQL :**

…

**Test avec un grand nombre de lignes (nombre utilisé, temps constaté) :** …

---

## Étape 4 : Formulaires complets

- [x] Message d'erreur affiché près du champ concerné
- [x] Saisie conservée après une erreur
- [x] Protection contre le double envoi (bouton désactivé ou jeton)
- [x] Validation côté serveur au moins aussi stricte que côté client
- [x] Règles de validation de chaque formulaire listées dans le tableau ci-dessous

| Formulaire | Règles de validation | Message d'erreur affiché |
|---|---|---|
| Inscription | Nom obligatoire (100 caractères maximum), adresse e-mail valide et unique, téléphone valide si renseigné (6 à 20 caractères), adresse limitée à 255 caractères, mot de passe de 8 caractères minimum et confirmation identique. | Le nom est obligatoire (100 caractères maximum). / Adresse e-mail invalide. / Cette adresse e-mail est déjà utilisée. / Numéro de téléphone invalide. / L'adresse ne doit pas dépasser 255 caractères. / Le mot de passe doit contenir au moins 8 caractères. / Les mots de passe ne correspondent pas. |
| Connexion | Adresse e-mail et mot de passe obligatoires. Vérification des identifiants côté serveur. | E-mail ou mot de passe incorrect. |
| Gestion des clients (administrateur) | Nom obligatoire (100 caractères maximum), adresse e-mail valide et unique, téléphone valide si renseigné, adresse limitée à 255 caractères, rôle autorisé et mot de passe d'au moins 8 caractères lors de la création. | Messages d'erreur affichés à côté du champ concerné : nom, e-mail, téléphone, adresse, rôle ou mot de passe. |
| Catégories | Nom obligatoire, limité à 100 caractères. Vérification de la validité côté serveur. | Message d'erreur affiché près du champ du nom de la catégorie. |

---

## Étape 5 : Suppression logique et suppression définitive

- [x] Champ `deleted_at` présent sur les entités concernées
- [x] La suppression normale remplit `deleted_at` au lieu d'effacer la ligne
- [x] Les listes et les recherches ignorent les lignes supprimées
- [x] Suppression définitive réservée à l'administrateur
- [x] Règle appliquée aux données liées (blocage, cascade ou autre) documentée

**Règle choisie pour les données liées et justification :**
On a choisi de bloquer la suppression lorsqu'une donnée est encore utilisée par d'autres éléments. Par exemple, une catégorie ne peut pas être supprimée si elle contient des jouets, et un client ne peut pas être supprimé s'il possède des paniers ou des commandes liées.

Cette règle permet de préserver les relations entre les données et d'éviter de perdre des informations importantes. Les suppressions normales passent par une corbeille grâce au système de suppression logique (`deleted_at`). La suppression définitive reste réservée à l'administrateur.

---

## Étape 6 : Tableau de bord

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Commandes du jour | [ ] | … | … |
| Chiffre d'affaires | [ ] | … | … |
| Commandes en attente | [ ] | … | … |
| Choix de la période | [ ] | … | … |
| Graphique d'évolution adapté à la donnée | [ ] | … | … |
| Totaux identiques à ceux des listes | [ ] | … | … |

**Type de graphique choisi et justification :** …

**Requête SQL principale du tableau de bord (à coller) :**

```sql
…
```

---

## Étape 7 : Profil et paramètres

- [ ] Modification du nom et de l'e-mail
- [ ] Changement de mot de passe avec saisie de l'ancien
- [ ] Aucun champ « rôle » accepté dans une requête de profil
- [ ] Test réalisé pour vérifier que le rôle ne peut pas être modifié depuis le profil

**Résultat du test :** …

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
- [ ] Contraste du texte vérifié avec un outil (valeur mesurée : …)
- [ ] Affichage correct sur téléphone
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
| 08-12-2026 | … | … | … | … |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 (ETU 1) | Participation à la gestion des produits et catégories, travail sur la présentation visuelle du projet, intégration de la nouvelle maquette et amélioration de la navigation. |
| Membre 2 (ETU 2) | Gestion des produits et catégories, développement et intégration du panier et des commandes, création des services, contrôleurs, vues et migrations, tests et synchronisation Git.|

---

## Bilan du binôme

**Points réussis :** La gestion des produits et des catégories fonctionne. Le panier permet d'ajouter, de modifier et de retirer des jouets. Le parcours de commande, le choix du mode de paiement, la confirmation, la mise à jour du stock, l'historique et les détails des commandes ont été testés.

**Difficultés principales du projet :** La synchronisation des modifications entre les deux membres, la résolution des conflits Git, la gestion des migrations SQLite et l'intégration des nouvelles fonctionnalités dans l'architecture existante.

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** Les formulaires transmettent les données au serveur avec des requêtes HTTP GET ou POST. Les contrôleurs transmettent ensuite les informations aux services, qui exécutent les requêtes SQL sur la base de données.

**Points à reprendre avec l'enseignant :** …