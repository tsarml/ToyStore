# Suivi d'avancement du binôme : niveau 3, partie 1 (sécurité du compte et traçabilité)

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.
> L'usage de l'IA est autorisé. Chaque usage se déclare dans la section « Usage de l'IA » et chaque code généré doit être compris, testé et expliqué par les deux membres.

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

## Prérequis : niveau 2 validé

- [x] Produits, commandes et lignes de commande fonctionnent, avec le total recalculé
- [x] Tri, recherche et filtres fonctionnent côté serveur
- [x] La suppression logique (`deleted_at`) fonctionne
- [x] Le tableau de bord, le profil et les retours à l'utilisateur sont en place
- [x] Le `README` et les scripts `schema.sql` et `seed.sql` sont à jour

**Points du niveau 2 encore fragiles à corriger avant de continuer :** …

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Mot de passe oublié | À faire | … |
| 2 | Vérification de l'adresse e-mail | À faire | … |
| 3 | Journal des actions sensibles | À faire | … |
| 4 | Historique des changements de statut des commandes | À faire | … |
| 5 | Tests de sécurité de la partie 1 | À faire | … |
| 6 | Jalon de la partie 1 | À faire | … |

---

## Étape 1 : Mot de passe oublié

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Page de demande de réinitialisation | [x] | 13-12-2026 | ETU 2|
| Jeton aléatoire stocké avec une date d'expiration | [x] | 13-12-2026 | ETU 2|
| Lien de réinitialisation envoyé (envoi réel ou simulé) | [x] | 13-12-2026 | ETU 2 |
| Page de saisie du nouveau mot de passe | [x]   | 13-12-2026 | ETU 2 |
| Jeton à usage unique, invalidé après emploi | [x] | 13-12-2026 | les deux|
| Message identique que le compte existe ou non | [x] | 13-12-2026 | les deux |
| Limite du nombre de demandes par adresse ou par période | [x] | 13-12-2026 | les deux |

**Choix à justifier :**

- Durée de validité du jeton et raison de ce choix : …
- Jeton stocké en clair ou haché, avec la raison : …
- Envoi réel d'e-mail ou envoi simulé (fichier de log, outil de test) : …

**Explication en 3 lignes : pourquoi le jeton doit expirer et ne servir qu'une fois :**

…

---

## Étape 2 : Vérification de l'adresse e-mail

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Champ de suivi de la vérification (`email_verified_at`) | [x] | 2026-12-14 | ETU 1 |
| Lien de vérification envoyé à l'inscription | [x] | 2026-12-14 | ETU 1|
| Renvoi possible du lien | [x] | 2026-12-14 | ETU 1 |
| Accès limité tant que l'adresse n'est pas vérifiée | [x] | 2026-12-14 | ETU 1 |
| Changement d'adresse : nouvelle adresse vérifiée avant remplacement | [x] | 2026-12-14 | ETU 1 |
| Ancienne adresse conservée jusqu'à la confirmation | [x] | 2026-12-14 | ETU 1 |

**Règle retenue pour l'accès avant vérification (fonctions bloquées ou non) et justification :**
Avant vérification, le client peut se connecter, parcourir le catalogue, remplir son panier,
changer son mot de passe et corriger son adresse e-mail. Il ne peut pas valider une commande ni
payer (pages de paiement, création de commande, paiement, modification de ligne). Consulter le
catalogue = pas de risque, mais une commande payée en mobile money liée à une
adresse jamais confirmée peut partir vers la mauvaise personne. On peut changer l'email,
sinon une faute de frappe à l'inscription bloquerait définitivement le compte. La nouvelle adresse
passe par la même vérification. Les administrateurs sont toujours considérés comme vérifiés.
…

---

Étape 3 : Journal des actions sensibles

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Table `AuditLog` ajoutée au schéma (table `audit_log`) | [x] | 2026-12-14 | les deux |
| Connexions échouées enregistrées | [x] | 2026-12-14 | les deux |
| Suppressions (logiques et définitives) enregistrées | [x] | 2026-12-14 | ETU 1 |
| Changements de rôle enregistrés | [x] | 2026-12-14 | les deux |
| Écran `/admin/journal` réservé à l'administrateur | [x] | 2026-12-14 | ETU 1 |
| Liste paginée avec filtre par action, utilisateur et date | [x] | 2026-12-14 | ETU 1|
| Aucune donnée sensible écrite dans le journal (mots de passe, jetons) | [x] | 2026-12-14 | ETU 1 |

**Liste des actions journalisées et justification de chacune :**

| Action | Raison de la journaliser |
|---|---|
| Connexion échouée | Repérer les tentatives de deviner un mot de passe : on voit le compte visé et l'empreinte de l'IP, jamais le mot de passe ni l'adresse tapée. |
| Client / jouet / catégorie déplacé dans la corbeille | Savoir qui a retiré une donnée de la boutique et quand, tant qu'elle peut encore être récupérée. |
| Client / jouet restauré | Une restauration annule une suppression : elle doit se voir aussi. |
| Client / jouet / catégorie supprimé définitivement | Action irréversible : seule trace de ce qui a disparu et de qui l'a fait. |
| Commande annulée | Une annulation change de l'argent et du stock, il faut pouvoir dire qui l'a décidée. |
| Rôle modifié (y compris la création d'un compte admin) | Donner le rôle admin donne tous les pouvoirs : c'est le premier signe d'une prise de contrôle. |
---

## Étape 4 : Historique des changements de statut des commandes

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Table d'historique (commande, ancien statut, nouveau statut, utilisateur, date) | [x] | ETU004274 | 14-12-2026 |
| Enregistrement automatique à chaque changement de statut | [x] | ETU004274 | 14-12-2026 |
| Affichage chronologique dans le détail d'une commande | [x] | ETU004274 | 14-12-2026 |
| Transitions de statut autorisées définies et contrôlées côté serveur | [x] | ETU004274 | 14-12-2026 |

**Transitions autorisées (à compléter) :**

| Statut de départ | Statuts possibles ensuite | Rôle autorisé |
|---|---|---|
| … | … | … |

---

## Étape 5 : Tests de sécurité de la partie 1

| Test | Résultat attendu | Résultat constaté |
|---|---|---|
| Jeton de réinitialisation expiré | Refusé avec un message clair | … |
| Jeton de réinitialisation déjà utilisé | Refusé | … |
| Demande de réinitialisation pour une adresse inconnue | Même message que pour une adresse connue | … |
| Plusieurs demandes rapprochées | Limite appliquée | … |
| Accès au journal avec un compte non administrateur | Refus (403) | … |
| Changement de statut non autorisé par un utilisateur | Refus | … |

**Autres tests réalisés :** …

---

## Étape 6 : Jalon de la partie 1

- [ ] Dépôt Git propre, avec un historique de commits lisible
- [ ] `README` à jour (installation, lancement, comptes de démonstration, méthode d'envoi des e-mails)
- [ ] `schema.sql` et `seed.sql` à jour
- [ ] Les trois fonctions (mot de passe oublié, vérification de l'e-mail, journal) présentables en démonstration

**Adresse du dernier commit : …**

---

## Usage de l'IA

Une ligne par usage significatif (génération de code, correction d'erreur, explication, idée de conception).

| Étape | Outil utilisé | Demande faite (résumée) | Vérification effectuée | Modifications apportées au résultat |
|---|---|---|---|---|
| … | … | … | … | … |

**Un exemple où la réponse de l'IA était fausse ou inadaptée, et la façon de le repérer :**

…

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| … | … | … | … | … |

---

## Répartition du travail pour la partie 1

| Membre | Principales contributions |
|---|---|
| Membre 1 (ETU 1) | … |
| Membre 2 (ETU 2) | … |

---

## Bilan de la partie 1

**Points réussis :** …

**Difficultés principales :** …

**Notion de sécurité mieux comprise après cette partie, expliquée avec les mots du binôme :** …

**Points à reprendre avec l'enseignant :** …
