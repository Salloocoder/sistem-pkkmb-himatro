<?php
// includes/helpers.php
// Fungsi bersama yang dipakai hampir semua halaman.

// Session dimulai sekali di sini, jadi setiap halaman yang me-require file ini otomatis punya session.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Escape teks sebelum dicetak ke HTML (pencegah XSS).
 * Pakai: <?= e($variabel) ?>
 */
function e(?string $text): string
{
    return htmlspecialchars($text ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Pindah halaman lalu hentikan skrip.
 */
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/**
 * Ambil isian POST sebagai teks.
 * Kalau yang dikirim bukan teks (misalnya array hasil utak-atik), kembalikan string kosong.
 */
function post_str(string $key, bool $trim = true): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    return $trim ? trim($value) : $value;
}

/**
 * Token CSRF: tanda bahwa form dikirim dari halaman kita sendiri, bukan dari situs lain.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_valid(?string $token): bool
{
    return isset($_SESSION['csrf_token'])
        && is_string($token)
        && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Pesan sekali tampil (flash), misalnya "Registrasi berhasil" setelah redirect.
 */
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Ambil parameter dari alamat (GET) sebagai teks. Bukan teks (misalnya array) menjadi string kosong.
 */
function get_str(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}
