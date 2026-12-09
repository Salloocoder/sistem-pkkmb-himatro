<?php
// config/app.php — pengaturan umum aplikasi

// Awalan alamat situs.
// Otomatis mendukung virtual host maupun akses melalui http://localhost/pkkmb.
$documentRoot = isset($_SERVER['DOCUMENT_ROOT'])
    ? str_replace('\\', '/', rtrim(realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT'], '/'))
    : '';
$projectRoot = str_replace('\\', '/', rtrim(realpath(dirname(__DIR__)) ?: dirname(__DIR__), '/'));

if ($documentRoot !== '' && $projectRoot === $documentRoot) {
    $baseUrl = '';
} elseif ($documentRoot !== '' && substr($projectRoot, 0, strlen($documentRoot) + 1) === $documentRoot . '/') {
    $baseUrl = substr($projectRoot, strlen($documentRoot));
} else {
    $baseUrl = '';
}

define('BASE_URL', $baseUrl);

const APP_NAME = 'PKKMB Jurusan';   // judul besar di navbar
const APP_ORG  = 'Teknik Elektro & Komputer'; // teks kecil di bawah judul navbar
