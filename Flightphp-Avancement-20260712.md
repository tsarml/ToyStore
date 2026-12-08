# Suivi d'avancement du binôme

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.

## Identité du binôme

| Champ | Valeur |
|---|---|
| Membre 1 (nom, prénom) | Soon21Aura |
| ETU 1 (numéro étudiant du membre 1) | ETU004159 |
| Membre 2 (nom, prénom) | tsarml |
| ETU 2 (numéro étudiant du membre 2) | ETU004274 |
| Contexte choisi (gargote, papeterie, autre) | Vente de jouet |
| Nom du projet | ToyStore |
| Adresse du dépôt Git | https://github.com/tsarml/ToyStore.git |

**Légende des statuts :** `À faire` · `En cours` · `Terminé` · `Bloqué`

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Organisation du binôme | Terminé | 07-12-2026 |
| 2 | Environnement installé | Terminé | 07-12-2026 |
| 3 | Premier « Hello » avec Flight | Terminé | 07-12-2026 |
| 4 | Cahier des charges lu et note de recherche commencée | Terminé | 07-12-2026 |
| 5 | Modèle de données et base SQLite | Terminer | 07-12-2026 |
| 6 | Première entité de bout en bout (clients) | Terminer| 07-12-2026 |
| 7 | Authentification et rôles | Terminé | 08-12-2026 |
| 8 | Maquettes et retours visuels | À faire | … |
| 9 | Jalon de fin de séance | À faire | … |

---

## Étape 1 : Organisation du binôme

- [x] Contexte et nom du projet choisis
- [x] Dépôt Git partagé créé, les deux membres y ont accès
- [x] `.gitignore` en place (au minimum `vendor/`)
- [x] Règles de travail écrites (branches, messages de commit)

**Répartition du travail pour cette étape :** L'un cree le depot git partager et l'autre instal flight pour le projet . On a definit les regles de travail ensemble.

**Difficultés rencontrées :** Aucune

---

## Étape 2 : Environnement

- [x] PHP installé (version : 8.2)
- [x] Composer installé (version : 2.9)
- [x] Extension `pdo_sqlite` présente (vérifiée avec `php -m`)
- [x] Environnement identique ou comparable chez les deux membres

**Difficultés rencontrées et solutions trouvées :** Aucune

---

## Étape 3 : Premier « Hello » avec Flight

- [x] FlightPHP installé
- [x] Une première route répond dans le navigateur
- [x] Choix de départ : minimal / squelette (barrer la mention inutile)
- [x] Le rôle de chaque dossier ou fichier principal est compris

**Explication, en 3 lignes, du chemin parcouru par une requête (navigateur, route, réponse) :**
Le navigateur demande une page au serveur.
FlightPHP regarde l’adresse et lance le code prévu pour cette page : c’est la route.
Le serveur renvoie le résultat, et le navigateur l’affiche.

---

## Étape 4 : Cahier des charges et note de recherche

- [x] Cahier des charges lu par les deux membres
- [x] Rôles et droits de chaque rôle définis (tableau ci-dessous)
- [x] Réponses aux pistes de recherche commencées

**Droits par rôle :**

| Action | Visiteur | Utilisateur | Gestionnaire | Administrateur |
|---|---|---|---|---|
| S’inscrire, se connecter, réinitialiser son mot de passe | Oui | — | — | — |
| Consulter la liste et la fiche des clients | Non | Oui | Oui | Non |
| Créer ou modifier un client | Non | Oui | Oui | Non |
| Supprimer un client | Non | Non | Oui | Non |
| Consulter les produits | Non | Oui | Oui | Non |
| Créer, modifier ou supprimer un produit | Non | Non | Oui | Non |
| Consulter ses commandes | Non | Oui | Oui | Non |
| Saisir ou modifier une commande | Non | Oui | Oui | Non |
| Consulter et gérer toutes les commandes | Non | Non | Oui | Non |
| Consulter le tableau de bord | Non | Non | Oui | Non |
| Modifier son profil et son mot de passe | Non | Oui | Oui | Oui |
| Gérer les comptes et attribuer les rôles | Non | Non | Non | Oui |

**Pistes de recherche traitées :**

| Piste | Réponse en 3 à 5 lignes | Source consultée |
|---|---|---|
| Comment stocker un mot de passe en sécurité ? | Ne jamais enregistrer un mot de passe en clair.En PHP, utiliser `password_hash()` pour le hacher et `password_verify()` pour vérifier une saisie.Ces fonctions sont conçues pour le stockage et la vérification des mots de passe. | Manuel PHP : `password_hash()` et `password_verify()`  |
| Session ou jeton : quelle différence ? | Avec une session, le serveur conserve les informations et le navigateur reçoit un identifiant de session.Un jeton transporte des informations ou des autorisations ; sa révocation et sa protection doivent être étudiées.Pour cette application web, nous choisissons les sessions. | OWASP |
| Authentification et autorisation : quelle différence ? | L’authentification vérifie l’identité de la personne, par exemple avec son e-mail et son mot de passe.L’autorisation détermine les actions permises selon son rôle.Il faut authentifier l’utilisateur avant de vérifier ses droits. | ChatGPT |
| Où vérifier les droits ? | Vérifier les droits côté serveur à chaque requête protégée.Masquer un bouton dans l’interface ne suffit pas : une personne pourrait saisir directement l’adresse de la page.Par défaut, refuser l’accès sauf si une permission l’autorise. | ChatGPT |
| Que désigne une route ? | Une route associe une adresse, comme `/clients/5`, au code qui traite la requête.Elle permet de définir les adresses des différents écrans.Dans FlightPHP, les routes sont déclarées dans le fichier de routes utilisé par l’application. | site URI Routing |
| Comment traiter une adresse inexistante ? | Si aucune page ne correspond à l’adresse, renvoyer le code HTTP 404.Afficher un message simple indiquant que la page est introuvable.Éviter d’exposer des détails techniques. | site MDN |
| Pagination côté client ou côté serveur ? | Côté client, l’application charge toutes les lignes puis les répartit dans le navigateur.Côté serveur, elle ne récupère que les lignes de la page demandée, par exemple avec `LIMIT` et `OFFSET`.Pour de grandes listes, la pagination côté serveur évite de tout charger. | PostgreSQL |
| Comment trier et filtrer sans tout charger ? | Envoyer les critères de tri et de recherche au serveur, par exemple dans les paramètres de l’adresse.Le serveur applique le tri et les filtres à la requête en base de données.Limiter les colonnes de tri autorisées et valider les entrées. | PostgreSQL  |
| En quoi consiste le problème N+1 ? | Il survient lorsqu’une requête récupère une liste, puis qu’une requête supplémentaire est lancée pour chaque élément.Par exemple, charger 100 commandes puis faire une requête pour trouver le client de chacune peut produire 101 requêtes.Charger les données liées en moins de requêtes aide à éviter ce problème. | Vlad Mihalcea |
| Comment réagir à un identifiant inexistant ? | Si l’élément demandé n’existe pas, ne pas afficher une erreur technique.Renvoyer une réponse 404 avec un message clair, par exemple « Client introuvable ».Vérifier que la recherche en base a renvoyé un résultat avant d’afficher la fiche. | MDN |
| Où valider les données ? | La validation dans le navigateur peut aider l’utilisateur à corriger rapidement ses saisies.La validation côté serveur reste obligatoire, car les contrôles du navigateur peuvent être contournés.Appliquer les règles métier au serveur avant d’enregistrer les données. | OWASP |
| Comment éviter le double envoi ? | Désactiver le bouton après le premier clic peut réduire les doubles envois accidentels.Le modèle Post/Redirect/Get redirige après le traitement afin qu’un rafraîchissement ne renvoie pas le formulaire.Un jeton unique peut aussi aider à détecter une répétition. | Wikipédia |
| Suppression logique ou définitive ? | Une suppression définitive efface l’enregistrement de la base de données.Une suppression logique le conserve en le marquant comme supprimé.Pour les clients et les commandes, la suppression logique peut préserver l’historique et faciliter une récupération. | ChatGPT |
| Que devient une donnée liée ? | Le résultat dépend de la règle appliquée à la clé étrangère.`RESTRICT` peut empêcher la suppression d’un enregistrement encore référencé ; `CASCADE` peut supprimer aussi les données liées.Choisir la règle selon les besoins de conservation des données. | ChatGPT |
| Quels indicateurs pour ce métier ? | Pour la boutique de jouets, suivre par exemple le chiffre d’affaires du mois et le nombre de commandes.On peut aussi afficher les jouets les plus vendus et ceux dont le stock est bas.Choisir quelques indicateurs utiles plutôt qu’un tableau de bord surchargé. | « Tips for designing a great dashboard »  |
| Quel graphique pour quelle donnée ? | Une courbe peut montrer l’évolution des ventes dans le temps, par exemple par mois.Un diagramme en barres peut comparer les ventes par catégorie de jouets.Choisir le graphique selon la comparaison ou l’évolution à faire ressortir. | Data Viz Catalogue |
| Quelles modifications demandent une vérification supplémentaire ? | Une modification de mot de passe, d’adresse e-mail ou une suppression de compte est sensible.Demander une nouvelle preuve d’identité, par exemple le mot de passe actuel, avant de l’accepter.Cela limite les changements effectués depuis une session laissée ouverte. | OWASP  |
| Quels états prévoir pour chaque écran ? | Prévoir un état de chargement pendant la récupération des données.Prévoir aussi les états vide, erreur et succès.Ces états aident l’utilisateur à comprendre ce qui se passe. | Nielsen Norman Group |
| Comment présenter une erreur sans détail technique ? | Utiliser un message simple qui indique le problème et, si possible, la prochaine action.Par exemple : « Impossible d’enregistrer. Réessayez dans un instant. »Conserver les détails techniques dans les journaux destinés aux développeurs. | OWASP |
| Que désigne un persona ? | Un persona est un profil fictif qui représente un type d’utilisateur réel.Il peut décrire son métier, ses besoins et ses difficultés.Il aide l’équipe à concevoir l’application en pensant à ses utilisateurs. | « Personas Make Users Memorable » |
| Que désigne un parcours utilisateur ? | C’est la suite d’étapes suivies par une personne pour atteindre un objectif.Par exemple, un employé peut créer une fiche client puis saisir une commande de jouets.Le parcours aide à repérer les étapes confuses ou difficiles. | ChatGPT |
| Comment organiser un menu ? | Utiliser des intitulés compréhensibles et regrouper les éléments liés, comme Clients, Jouets et Commandes.Placer les rubriques les plus utilisées en évidence.Garder une navigation cohérente d’un écran à l’autre. | « Menu-Design Checklist »  |
| Que montre un tri par cartes ? | On demande à des utilisateurs de regrouper des cartes portant les noms des pages ou fonctions.Leurs regroupements révèlent comment ils organisent mentalement l’information.Ces résultats peuvent guider la structure du menu. | « Card Sorting » |
| Que contient une charte graphique ? | Elle définit les règles visuelles de l’application : logo, couleurs, polices et style des images.Elle précise comment utiliser ces éléments.Elle aide à garder une apparence cohérente entre les pages. | Wikipédia |
| Quelles pratiques pour la grille, l’espacement et la typographie ? | Une grille aide à aligner les éléments de l’interface.Une échelle d’espacement régulière facilite la cohérence des pages.Une hiérarchie de titres, sous-titres et texte courant rend le contenu plus facile à parcourir. | ChatGPT |
| Quel contraste minimal recommandé ? | Le README indique les seuils WCAG niveau AA : 4,5:1 pour le texte courant et 3:1 pour le grand texte.Mesurer les couleurs de premier plan et d’arrière-plan avec un outil de contraste.Vérifier la version du critère WCAG citée dans la source. | WCAG, critère 1.4.3 |
| Quelle taille pour une zone tactile ? | Le README indique une cible minimale de 24 × 24 pixels selon WCAG 2.2 niveau AA.Il mentionne 44 × 44 pixels comme cible plus confortable.Vérifier ces valeurs dans les références citées avant de les retenir pour le projet. | WCAG 2.2 et Apple |
| Que désigne un design system ? | C’est un ensemble de règles, de composants réutilisables et de consignes d’utilisation.Il peut définir les boutons, champs, couleurs et espacements de l’application.Il favorise la cohérence et facilite le travail à plusieurs. | « Design Systems 101 » |
| Quels états faut-il dessiner pour un composant ? | Prévoir notamment les états normal, survol, focus clavier et actif.Un composant peut aussi avoir des états désactivé et erreur.Les différences doivent rester visibles et compréhensibles. | Material Design 3 |
| Quels outils de maquette existent ? | Figma permet de créer des maquettes et de collaborer en ligne.Penpot est une autre option, libre et open source ; Balsamiq convient aux croquis simples.Choisir l’outil selon les besoins et les moyens du binôme. | ChatGPT |
| Comment mener un test avec peu d’utilisateurs ? | Demander à quelques personnes d’effectuer des tâches concrètes, comme créer une commande.Les observer sans les guider et noter les difficultés rencontrées.Corriger les problèmes importants, puis refaire un test. | ChatGPT |

---

## Étape 5 : Modèle de données et base SQLite

- [x] Attributs, types, clés et contraintes définis pour chaque entité
- [x] Schéma du modèle dessiné (image ou fichier ajouté au dépôt)
- [x] Fichier `schema.sql` écrit
- [x] Fichier `seed.sql` avec des données de démonstration
- [x] Base SQLite créée à partir des scripts
- [x] Connexion PDO fonctionnelle

**Entités retenues et choix importants (clés, contraintes, suppression logique ou non) :**
- categories (id, nom) : nom UNIQUE, pour éviter les catégories en double.
- jouets (id, nom, reference, description, prix, stock, image, categorie_id) :
  clé étrangère vers categories ; nom et prix obligatoires (NOT NULL) ;
  stock à 0 par défaut.
- clients (id, nom, telephone, email, adresse, mot_de_passe_hash, role) :
  email UNIQUE et obligatoire ; mot de passe stocké haché
  (password_hash), jamais en clair ; role "client" par défaut, ce qui
  remplace la table "utilisateur" séparée.
- modes_paiement (id, libelle) : table de référence, libelle UNIQUE.
- paniers (id, client_id, statut, created_at) : un panier appartient à un
  client ; statut "en_cours" par défaut.
- detail_panier (id, panier_id, jouet_id, quantite) : table d'association
  entre paniers et jouets (relation plusieurs-à-plusieurs) ; quantite à 1
  par défaut.
- commandes (id, panier_id, mode_paiement_id, total, created_at) : le mode
  de paiement est lié à la commande et non au panier.

Clés : chaque table possède une clé primaire entière auto-incrémentée. Les relations entre les tables sont définies par des clés étrangères (`REFERENCES`).

Suppression : pour les clients et les commandes, nous privilégions la suppression logique afin de conserver l’historique et de pouvoir récupérer les données. Les clés étrangères empêchent la suppression de données encore liées (`RESTRICT`) ; la suppression en cascade (`CASCADE`) est réservée aux données dépendantes qui peuvent être supprimées avec leur parent.


**Difficultés rencontrées :**
- Fichiers ignorés par Git (config.php, .env, vendor/, base SQLite) 
- Erreur « could not find driver » : l'extension pdo_sqlite était
  désactivée dans php.ini ;
- Première conception incomplète

---

## Étape 6 : Première entité de bout en bout (clients)

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Liste | [x] | 07-12-2026 | ETU004159 |
| Pagination | [x] | 07-12-2026 | ETU004159 |
| Détail | [x] | 07-12-2026 | ETU004159 |
| Page 404 pour un identifiant inexistant | [x] | 07-12-2026 | ETU004159 |
| Formulaire de création avec validation côté serveur | [x] | 07-12-2026 | ETU004274 |
| Modification | [x] | 07-12-2026 | ETU004274 |
| Suppression avec confirmation | [x] | 07-12-2026 | ETU004274 |

**Choix techniques justifiés (organisation du code, gestion des erreurs, validation) :**
Le contrôleur traite les requêtes web, tandis que `ClientService` regroupe la logique métier, la validation et les requêtes SQL. Les données sont validées côté serveur et les erreurs sont affichées près des champs concernés. L’application renvoie une erreur 404 si l’identifiant n’existe pas et une erreur 403 si l’utilisateur n’a pas les droits requis. Les formulaires POST sont protégés par un jeton CSRF, les mots de passe sont hachés avec `password_hash()`, et les actions réservées sont accessibles uniquement aux administrateurs. Enfin, il est impossible de supprimer son propre compte ou un client associé à des paniers.
---

## Étape 7 : Authentification et rôles

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Inscription | [x] | 08/12/2026 | ETU004159 et ETU004274 |
| Connexion avec mot de passe haché | [x] | 08/12/2026 | ETU004159 et ETU004274 |
| Déconnexion | [x] | 08/12/2026 | ETU004159 et ETU004274 |
| Protection des pages selon le rôle | [x] | 08/12/2026 | ETU004159 et ETU004274 |
| Contrôle des droits sur chaque route | [x] | 08/12/2026 | ETU004159 et ETU004274 |

**Test de sécurité réalisé (exemple : changer l'identifiant dans l'adresse) et résultat :**

Connecté avec un compte « client » (non administrateur),/clients et /clients/nouveau = erreur 403 « Accès réservé aux administrateurs ».
Non connecté =redirection vers /connexion. 
Avec un compte administrateur, la liste des clients s'affiche. Le rôle est relu en base à chaque requête .
La page /compte utilise l'identifiant stocké en session et
non celui de l'adresse,  modifier l'adresse ne permet pas d'afficher le
compte d'un autre utilisateur.

## Étape 8 : Maquettes et retours visuels

- [x] Croquis ou maquettes des écrans principaux ajoutés au dépôt
- [ ] Messages de succès et d'erreur présents
- [ ] État « liste vide » présent
- [ ] Indicateur de chargement ou retour après une action

**Décisions de design prises (couleurs, polices, composants) :** …
**Décisions de design prises (couleurs, polices, composants) :**
- Thème chaleureux « boutique de jouets », construit sur la palette
  suggérée : fond crème #F5E9D5, cartes et bordures en kraft #D8B98C,
  boutons principaux en jaune #F4B942, bleu #72BBD0 pour les liens et les
  messages d'information, orange #F17C52 réservé aux actions destructives
  (suppression) et aux erreurs. Le texte est en brun foncé #3B2F22, ajouté
  pour garder un contraste lisible sur le fond crème : le texte reste
  foncé sur les boutons jaunes.
- Police : celle du système (system-ui), pour un chargement rapide et un
  rendu cohérent sur chaque ordinateur.
- Composants réutilisés : carte (.card) pour chaque page, boutons (.btn),
  tableau pour la liste des clients, liste pour les jouets, formulaire
  avec libellé au-dessus du champ et message d'erreur orange sous le
  champ, pagination avec Précédent et Suivant.
- Retours à l'utilisateur : message d'erreur près du champ concerné,
  confirmation avant toute suppression, message de succès après une action,
  texte explicite quand une liste est vide.
- Les styles sont dans le layout avec un nonce CSP, pour respecter la
  politique de sécurité du projet.
---

## Étape 9 : Jalon de fin de séance

- [x] Dépôt Git propre, avec un historique de commits lisible
- [x] `README` expliquant comment installer et lancer le projet
- [x] Base SQLite créée par script
- [x] Liste des clients affichée depuis la base

**Adresse du dernier commit : …**

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| 07/12/2026 | 6h | Lecture du cahier des charges ; développement des fonctions de gestion des clients : liste, pagination, détail, page 404, création avec validation, modification et suppression avec confirmation ; rédaction des choix techniques. | Vérifier les fonctionnalités et compléter les références de recherche manquantes. | mettre en place la pagination ,route|

---


## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| ETU004159 | Liste et pagination des clients, affichage du détail et page 404. |
| ETU004274 | Création avec validation, modification et suppression avec confirmation. |

---

## Bilan du binôme

**Points réussis :** Les principales fonctions de gestion des clients : liste, pagination, détail, création, modification et suppression avec confirmation. Le travail a été réparti entre les deux membres.

**Difficultés principales du projet :** La mise en place de la pagination des clients 

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** Une route associe une adresse à une action du programme. Les formulaires envoient des données que le serveur vérifie avant de les enregistrer dans la base de données. Le résultat est ensuite affiché dans une page.

**Points à reprendre avec l'enseignant :** Quelle règle appliquer lorsqu’on veut supprimer un client lié à une commande ou à un panier ?