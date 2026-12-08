## Installation et lancement

1. Installer les dépendances : `composer install`.
2. Vérifier que `app/config/config.php` existe et utilise SQLite.
   Si besoin, le créer à partir de `app/config/config_sample.php`.
3. Créer la base avec **une seule** méthode :
   - méthode migrations : `php runway migrate`
4. Lancer le serveur : `php -S localhost:8000 ` ou `composer start`.
5. Ouvrir `http://localhost:8000`.


### Premier administrateur

L'inscription publique crée uniquement un compte `utilisateur`.
Après l'inscription, attribuer le premier rôle administrateur avec un outil SQLite local :

```sql
UPDATE users
SET role = 'administrateur'
WHERE email = 'votre-adresse@example.com';