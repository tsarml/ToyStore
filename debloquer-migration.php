<?php
// À lancer une seule fois depuis la racine du projet : php debloquer-migration.php
// Marque la migration en doublon comme déjà appliquée, pour que « php runway migrate » puisse continuer.

$chemin = __DIR__ . '/database.sqlite';
if (!is_file($chemin)) {
    exit("database.sqlite introuvable : placez ce script à la racine du projet.\n");
}

$db = new PDO('sqlite:' . $chemin);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Sur une base qui n'a pas encore la colonne, la migration doit s'exécuter normalement
$colonnes = $db->query('PRAGMA table_info(clients)')->fetchAll(PDO::FETCH_COLUMN, 1);
if (!in_array('email_verified_at', $colonnes, true)) {
    exit("Rien à faire : lancez simplement « php runway migrate ».\n");
}

$sauvegarde = $chemin . '.sauvegarde';
if (!is_file($sauvegarde) && !copy($chemin, $sauvegarde)) {
    exit("Impossible de sauvegarder la base : rien n'a été modifié.\n");
}

$db->exec("INSERT OR IGNORE INTO _migrations (name, applied_at)
           VALUES ('20261214090000_create_email_verification.sql', datetime('now'))");

echo "OK. Lancez maintenant : php runway migrate\n";
