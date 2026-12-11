<?php
$pdo = new PDO('sqlite:database.sqlite');
foreach (['commandes', 'clients', 'modes_paiement'] as $table) {
    echo "\n== $table ==\n";
    foreach ($pdo->query("PRAGMA table_info($table)") as $col) {
        echo $col['name'] . ' (' . $col['type'] . ")\n";
    }
}
