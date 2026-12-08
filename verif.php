<?php
$db = new PDO('sqlite:' . __DIR__ . '/database.sqlite');
foreach ($db->query('SELECT id, email, role FROM clients') as $r) {
    echo $r['id'] . ' | ' . $r['email'] . ' | ' . $r['role'] . "\n";
}
