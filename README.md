**Reponse au pistes de recherche :**

Comment stocker un mot de passe en sécurité ? 
> il ne faut jamais stocker les mot de passe en clair. On utiliser les API native de php (password_hash() et password_verify()) car ces fonctions sont conçues spécifiquement pour la sécurité des mots de passe. source : (site php) 

Session ou jeton : quelle différence ?
>Avec une session, le serveur garde les informations de l'utilisateur et donne au navigateur un simple identifiant (cookie). Avec un jeton (JWT), les informations sont dans le jeton lui-même, et le serveur n'a rien à garder. La session est plus simple à annuler, le jeton est pratique pour une API. Pour une application web classique avec CodeIgniter, je choisis la session. source (OWASP)


Authentification et autorisation : quelle différence ?
>L'authentification répond à « Qui es-tu ? » (on vérifie l'identité avec l'e-mail et le mot de passe). L'autorisation répond à « Qu'as-tu le droit de faire ? » (on vérifie le rôle). On fait toujours la première avant la seconde. source (chatgpt)

Où vérifier les droits ?
>Il faut les vérifier côté serveur, à chaque demande. Cacher un bouton dans la page ne suffit pas, parce que quelqu'un peut taper l'adresse à la main. Par défaut, tout est interdit sauf ce qui est permis. source (chatgpt)

Que désigne une route ?
>Une route relie une adresse (par exemple /clients/5) à la fonction du code qui doit répondre. Elle permet d'avoir une adresse claire pour chaque écran. Dans FlightPHP, elles sont écrites dans le fichier app/Config/routes.php. source (URI Routing)


Comment traiter une adresse inexistante ?
>Le serveur doit répondre avec le code 404, qui veut dire « page introuvable ». On affiche une page simple qui explique le problème et propose un lien vers l'accueil. source (MDN)

Pagination côté client ou côté serveur ?
>Côté client, on charge tout et on coupe dans le navigateur, ce qui devient lent quand il y a beaucoup de données. Côté serveur, on ne demande à la base que les lignes de la page affichée, avec LIMIT et OFFSET. source ( site PostgresSQL)

Comment trier et filtrer sans tout charger ?
>On envoie le tri et le filtre dans l'adresse (par exemple ?tri=nom&q=stylo). Le serveur les met dans la requête SQL avec ORDER BY et WHERE, et ne renvoie que le résultat. On vérifie les noms de colonnes autorisés pour éviter les injections SQL. source (site PostgresSQL)


En quoi consiste le problème N+1 ?
>On fait une première requête pour avoir la liste (1), puis une requête de plus pour chaque élément (N), par exemple une par commande pour trouver son client. Si on a 100 commandes, cela fait 101 requêtes, et c'est lent. On le règle en chargeant toutes les données liées d'un coup. source (Vlad Mihalcea)

Comment réagir à un identifiant inexistant ?
>Si on demande /clients/9999 et que ce client n'existe pas, on ne montre pas d'erreur technique. On renvoie un code 404 avec un message simple comme « Client introuvable ». Il faut toujours tester si la base a bien renvoyé un résultat avant d'afficher la fiche. source (MDN)

Où valider les données ?
>Il faut valider des deux côtés. Côté navigateur, c'est pratique pour l'utilisateur, car il voit l'erreur tout de suite. Côté serveur, c'est obligatoire pour la sécurité, car le navigateur peut être contourné. source (OWASP)


Comment éviter le double envoi ?
>On désactive le bouton après le premier clic. Côté serveur, on utilise le modèle « Post/Redirect/Get » : après l'envoi, on redirige vers une autre page, et un rafraîchissement ne renvoie plus le formulaire. On peut aussi utiliser un jeton unique par formulaire. source (Wikipédia)

Suppression logique ou définitive ?
>La suppression définitive efface la ligne pour toujours. La suppression logique garde la ligne et la marque comme supprimée. La logique est plus sûre pour les clients et les commandes, car on peut les récupérer et garder l'historique. Source (Chatgpt)


Que devient une donnée liée ?
>Cela dépend de la règle choisie sur la clé étrangère. RESTRICT interdit de supprimer tant qu'il reste des données liées, CASCADE supprime aussi les données liées. source (Chatgpt)

Quels indicateurs pour ce métier ?
>Pour une boutique de jouets, on choisis peu d'indicateurs, mais utiles : le chiffre d'affaires du mois, le nombre de commandes, les jouets les plus vendus et les jouets presque en rupture de stock. Il vaut mieux 4 indicateurs clairs que 15 confus. source (Tips for designing a great dashboard)


Quel graphique pour quelle donnée ?
>Une courbe montre une évolution dans le temps, par exemple les ventes par mois, ce qui permet de voir la hausse. Un diagramme en barres compare des catégories, par exemple les ventes par type de jouet (peluches, jeux de société, puzzles). source (site datavizcatalogue)

Quelles modifications demandent une vérification supplémentaire ?
>: Les modifications sensibles : le mot de passe, l'e-mail et la suppression du compte. Avant de les accepter, on demande l'ancien mot de passe. Cela protège le compte si quelqu'un utilise un ordinateur laissé ouvert. source (OWASP)


Quels états prévoir pour chaque écran ?
>Il en faut quatre : chargement , vide , erreur et succès. L'utilisateur doit toujours savoir ce qui se passe. source (Nielsen Norman group)


Comment présenter une erreur sans détail technique ?
>On écrit une phrase simple qui dit ce qui s'est passé et ce qu'on peut faire, par exemple « Impossible d'enregistrer. Réessayez dans un instant ». Le détail technique va dans un fichier de log, que seul le développeur lit. Montrer les détails à l'utilisateur est aussi un risque de sécurité. source (OWASP)


Que désigne un persona ?
>C'est un utilisateur imaginaire, mais réaliste, qui représente un groupe de vrais utilisateurs. Il a un nom, un métier, des besoins et des problèmes. Il aide l'équipe à décider en pensant à des personnes plutôt qu'à « tout le monde ». source (Personas Make Users Memorable)

Que désigne un parcours utilisateur ?
>C'est la suite d'étapes qu'une personne suit pour atteindre un but, par exemple « s'inscrire, créer un client, créer une commande de jouets ». On note aussi ce qu'elle pense et ressent à chaque étape. Cela montre où elle risque de se perdre. source (chatgpt)

Comment organiser un menu ?
>On met peu d'éléments, avec des mots que l'utilisateur comprend, et on groupe ce qui va ensemble (Clients, Jouets, Commandes). Les éléments les plus utilisés viennent en premier. Le menu doit rester au même endroit sur tous les écrans. source (Menu-Design Checklist)

Que montre un tri par cartes ?
>On donne à de vrais utilisateurs des cartes avec les noms des pages, et ils les rangent par groupes à leur façon. Cela montre comment ils pensent, et on peut s'en servir pour construire le menu. source (Card Sorting)

Que contient une charte graphique ?
>Elle fixe l'identité visuelle : le logo, les couleurs, les polices, le style des images et les règles pour les utiliser. Grâce à elle, toutes les pages se ressemblent. source (Wikipédia)

Grille, échelle d'espacement, hiérarchie typographique : quelles pratiques courantes ?
>On utilise une grille de colonnes (souvent 12) pour aligner les éléments. Pour les espaces, on prend des multiples de 8 px (8, 16, 24…). Pour les textes, on a quelques tailles claires : un grand titre, des sous-titres et un texte normal. source (chatgpt)

Quel contraste minimal recommandé ?
>Selon les règles WCAG 2.2 (niveau AA), le rapport de contraste doit être d'au moins 4,5 contre 1 pour un texte normal, et 3 contre 1 pour un grand texte. On peut le mesurer avec un outil de test de contraste. source (critère 1.4.3 Contrast)

Quelle taille pour une zone tactile ?
>WCAG 2.2 demande au minimum 24 × 24 pixels (niveau AA). Une taille de 44 × 44 pixels est recommandée pour être plus confortable (niveau AAA, et aussi conseillée par Apple). source (apple)

Que désigne un design system ?
>C'est un ensemble de règles et de composants réutilisables (boutons, champs, couleurs, espaces) avec leur mode d'emploi. Il garde l'interface cohérente et fait gagner du temps, surtout quand on est plusieurs. source (Design Systems 101)

Quels états faut-il dessiner pour un composant ?
>Au minimum : normal, survol, focus (sélectionné au clavier), actif (cliqué), désactivé et erreur. Chacun doit se voir clairement. source (Material Design 3)

Quels outils de maquette existent ?
>Figma est très utilisé et marche à deux en même temps, ce qui convient bien à un binôme. Penpot est gratuit et open source. Il y a aussi Balsamiq pour de simples croquis. source (chatgpt)

Comment mener un test avec peu d'utilisateurs ?
>On demande à environ 5 personnes de faire des tâches simples, par exemple « crée une commande », pendant qu'on les regarde sans les aider. Avec 5 personnes, on trouve déjà la plupart des gros problèmes. On corrige, puis on refait un petit test. source (chatgpt)