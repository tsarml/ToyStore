<?php
// Usage, depuis le dossier ToyStore : php relier-images.php
// Relie aux jouets les images présentes dans public/images/jouets/
$images = [
    'alphabet-interactif' => [8],
    'avion' => [74, 75, 76],
    'ballon' => [110, 111, 112],
    'bateau' => [77, 78, 79],
    'blocs' => [5],
    'camion-chantier' => [80, 81, 82],
    'camion-miniature' => [7],
    'cerf-volant' => [122, 123, 124],
    'magie' => [170, 171, 172],
    'cuisine' => [62, 63, 64],
    'drone' => [89, 90, 91],
    'deguisement' => [65, 66, 67],
    'dinette' => [59, 60, 61],
    'figurine' => [32, 33, 34],
    'dinosaure' => [10],
    'globe' => [152, 153, 154],
    'hochet' => [38, 39, 40],
    'instrument' => [56, 57, 58],
    'jeu-cooperatif' => [98, 99, 100],
    'jeu-adresse' => [104, 105, 106],
    'jeu-exterieur' => [107, 108, 109],
    'echecs' => [101, 102, 103],
    'jeu-calcul' => [149, 150, 151],
    'jeu-cartes' => [92, 93, 94],
    'jeu-des' => [95, 96, 97],
    'jeu-lettres' => [146, 147, 148],
    'jeu-memoire' => [6],
    'jeu-societe' => [20, 21, 22],
    'jeu-educatif' => [26, 27, 28],
    'jouet-bain' => [41, 42, 43],
    'jouet-voyage' => [173, 174, 175],
    'jouet-bois' => [44, 45, 46],
    'kit-creatif' => [29, 30, 31],
    'bijoux' => [134, 135, 136],
    'kit-dessin' => [9],
    'jardinage' => [167, 168, 169],
    'kit-loisirs' => [137, 138, 139],
    'sciences' => [140, 141, 142],
    'maison-poupee' => [68, 69, 70],
    'mallette-docteur' => [161, 162, 163],
    'marionnette' => [155, 156, 157],
    'microscope' => [143, 144, 145],
    'mobile-musical' => [53, 54, 55],
    'ours-peluche' => [1],
    'peluche' => [11, 12, 13],
    'petite-voiture-rouge' => [3],
    'pistolet-eau' => [119, 120, 121],
    'poupee' => [14, 15, 16],
    'poupee-princesse' => [4],
    'puzzle' => [35, 36, 37],
    'puzzle-500' => [2],
    'pate-a-modeler' => [128, 129, 130],
    'robot' => [86, 87, 88],
    'empilage' => [47, 48, 49],
    'construction' => [17, 18, 19],
    'peinture' => [131, 132, 133],
    'set-plage' => [116, 117, 118],
    'set-sable' => [125, 126, 127],
    'tapis-eveil' => [50, 51, 52],
    'theatre' => [158, 159, 160],
    'toupie' => [176, 177, 178],
    'train' => [71, 72, 73],
    'trottinette' => [113, 114, 115],
    'voiture' => [23, 24, 25],
    'voiture-telecommandee' => [83, 84, 85],
    'etabli' => [164, 165, 166],
];

$db = new PDO('sqlite:' . __DIR__ . '/database.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$maj = $db->prepare('UPDATE jouets SET image = ? WHERE id = ?');
$manquantes = [];

foreach ($images as $nom => $ids) {
    $trouve = null;
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        if (is_file(__DIR__ . "/public/images/jouets/$nom.$ext")) {
            $trouve = "$nom.$ext";
            break;
        }
    }
    if ($trouve === null) {
        $manquantes[] = $nom;
        continue;
    }
    foreach ($ids as $id) {
        $maj->execute([$trouve, $id]);
    }
}

echo (count($images) - count($manquantes)) . ' images reliées, ' . count($manquantes) . " manquantes.\n";
if ($manquantes !== []) {
    echo 'Manquantes : ' . implode(', ', $manquantes) . "\n";
}
