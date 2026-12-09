<?php
// logout.php — keluar. Hanya menerima POST dengan token CSRF yang benar.
require __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid(post_str('csrf_token'))) {
    redirect(current_user() ? role_home(current_user()['role']) : url('login.php'));
}

// Kosongkan data login, lalu ganti ID session dan hapus session lama di server.
// Cookie baru dikirim otomatis, jadi pesan di bawah ikut terbawa ke halaman login.
$_SESSION = [];
session_regenerate_id(true);

flash_set('success', 'Anda sudah keluar.');
redirect(url('login.php'));
