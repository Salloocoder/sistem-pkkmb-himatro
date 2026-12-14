<?php
// config/app.php
define('APP_NAME', 'PKKMB Himatro UNG');
define('APP_ORG', 'Teknik Elektro & Komputer');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$scheme  = $isHttps ? 'https' : 'http';
$host    = $_SERVER['HTTP_HOST'] ?? 'localhost';

define('BASE_URL', rtrim(getenv('APP_URL') ?: ($scheme . '://' . $host), '/'));