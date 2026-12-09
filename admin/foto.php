<?php
// admin/foto.php — menampilkan foto absensi. Folder uploads/ tertutup dari browser,
// jadi foto hanya bisa dilihat lewat halaman ini, setelah izinnya diperiksa.
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/absensi.php';

require_any_permission($pdo, ['reports.view', 'attendance.correct']);

$id = ctype_digit(get_str('id')) ? (int) get_str('id') : 0;
$stmt = $pdo->prepare('SELECT photo_path FROM attendance_records WHERE id = ?');
$stmt->execute([$id]);
$path = $stmt->fetchColumn();

function foto_tidak_ada(): void
{
    http_response_code(404);
    exit('Foto tidak ditemukan.');
}

if (!$path) {
    foto_tidak_ada();
}

// Berkas yang dibuka harus benar-benar berada di dalam uploads/absensi/ (mencegah jalur seperti ../../config).
$base = realpath(dirname(__DIR__) . '/uploads/absensi');
$full = realpath(dirname(__DIR__) . '/' . $path);
if ($base === false || $full === false || strncmp($full, $base . DIRECTORY_SEPARATOR, strlen($base) + 1) !== 0 || !is_file($full)) {
    foto_tidak_ada();
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($full));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($full);
