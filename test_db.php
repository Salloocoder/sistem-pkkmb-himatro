<?php
require __DIR__ . '/config//database.php';

$rows = $pdo->query('SELECT code, name FROM study_programs')->fetchAll();

foreach ($rows as $row) {
    echo $row['code'] . ' - ' . $row['name'] . '<br>';
}