<?php
// Démarrage : php -S localhost:8000 router.php
// Envoie les images de public/images/, et confie tout le reste à l'application.
// Aucun autre fichier du projet (.env, database.sqlite) n'est accessible.
$chemin = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

if (preg_match('#^/images/(jouets/)?[\w.-]+\.(jpe?g|png|webp)$#i', $chemin, $m)) {
    $fichier = __DIR__ . '/public' . $chemin;
    if (is_file($fichier)) {
        $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        header('Content-Type: ' . $types[strtolower($m[2])]);
        readfile($fichier);
        return true;
    }
}

require __DIR__ . '/public/index.php';
