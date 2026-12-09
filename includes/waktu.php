<?php
// includes/waktu.php — zona waktu dan fungsi bantu tanggal/jam.
// Muat SETELAH config/database.php supaya zona waktu MySQL ikut diatur.

// Semua perhitungan "sekarang" memakai WITA (waktu Gorontalo), baik di PHP maupun di MySQL.
date_default_timezone_set('Asia/Makassar');
if (isset($pdo) && $pdo instanceof PDO) {
    $pdo->exec("SET time_zone = '+08:00'");
}

const HARI_ID  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const BULAN_ID = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
    7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];

/** Hasil parsing sah hanya kalau tidak ada peringatan (misalnya 31 Februari yang digeser ke Maret). */
function parse_ok($date): bool
{
    if (!$date) {
        return false;
    }
    $errors = DateTimeImmutable::getLastErrors();
    return !$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0);
}

/** "2026-12-03" -> objek tanggal, atau null kalau tidak sah. */
function parse_date_input(string $value): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return parse_ok($date) ? $date : null;
}

/** "08:30" atau "08:30:00" -> "08:30:00", atau null kalau tidak sah. */
function parse_time_input(string $value): ?string
{
    foreach (['!H:i', '!H:i:s'] as $format) {
        $time = DateTimeImmutable::createFromFormat($format, $value);
        if (parse_ok($time)) {
            return $time->format('H:i:s');
        }
    }
    return null;
}

/** Isian <input type="datetime-local"> ("2026-12-03T08:30") atau bentuk dengan spasi -> objek waktu, atau null. */
function parse_datetime_input(string $value): ?DateTimeImmutable
{
    foreach (['!Y-m-d\TH:i', '!Y-m-d\TH:i:s', '!Y-m-d H:i', '!Y-m-d H:i:s'] as $format) {
        $dt = DateTimeImmutable::createFromFormat($format, $value);
        if (parse_ok($dt)) {
            return $dt;
        }
    }
    return null;
}

/** "Kamis, 3 Desember 2026" */
function tanggal_id(string $date, bool $withDay = true): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
    if (!$d) {
        return $date;
    }
    $text = (int) $d->format('j') . ' ' . BULAN_ID[(int) $d->format('n')] . ' ' . $d->format('Y');
    return $withDay ? HARI_ID[(int) $d->format('w')] . ', ' . $text : $text;
}

/** "08:30:00" -> "08:30" */
function jam(string $time): string
{
    return substr($time, 0, 5);
}
