<?php
// includes/absensi.php — aturan inti absensi: jarak, jendela waktu, pengaturan, dan penyimpanan foto.
// Dipakai oleh halaman peserta dan oleh endpoint yang menerima kiriman absen.

const PHOTO_MAX_BYTES = 1048576;   // 1 MB. Foto dari halaman absen hanya sekitar 30 KB.

/**
 * Jarak dua titik di permukaan bumi dalam meter (rumus Haversine).
 */
function haversine_m(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $r    = 6371000.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a    = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    return 2 * $r * asin(sqrt($a));
}

/**
 * Nilai dari tabel settings. Kalau barisnya tidak ada, dipakai nilai bawaan.
 */
function get_setting(PDO $pdo, string $key, string $default): string
{
    $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return $value === false ? $default : (string) $value;
}

/**
 * Alasan sebuah sesi tidak bisa diabsen sekarang, atau null kalau bisa.
 * $s harus memuat: event_status, status, start_at, end_at.
 */
function session_closed_reason(array $s, DateTimeImmutable $now): ?string
{
    if ($s['event_status'] !== 'aktif') {
        return 'Kegiatan ini belum aktif.';
    }
    if ($s['status'] !== 'open') {
        return 'Sesi sudah ditutup.';
    }
    $start = new DateTimeImmutable($s['start_at']);
    $end   = new DateTimeImmutable($s['end_at']);
    if ($now < $start) {
        return 'Sesi belum dimulai. Mulai pukul ' . $start->format('H:i') . '.';
    }
    if ($now > $end) {
        return 'Waktu absen sudah habis.';
    }
    return null;
}

/**
 * Periksa foto kiriman, lalu simpan ke uploads/absensi/<id sesi>/. Mengembalikan jalur relatif.
 * Melempar RuntimeException berisi pesan yang aman ditampilkan ke peserta.
 *
 * Foto dibaca ulang dan ditulis ulang sebagai JPEG baru (kalau ekstensi GD ada). Dengan begitu isi
 * yang tersisip di berkas, juga data EXIF seperti lokasi, tidak ikut tersimpan.
 */
function save_attendance_photo(array $file, int $sessionId, int $participantId): string
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        // Melebihi batas upload_max_filesize di php.ini.
        throw new RuntimeException('Ukuran foto terlalu besar. Ambil foto lagi.');
    }
    if ($error !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
        throw new RuntimeException('Foto belum terkirim. Ambil foto lagi.');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Foto tidak valid.');
    }
    if ($file['size'] > PHOTO_MAX_BYTES) {
        throw new RuntimeException('Ukuran foto terlalu besar. Ambil foto lagi.');
    }

    // Jenis berkas ditentukan dari isinya, bukan dari nama atau tipe yang dikirim browser.
    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[2] !== IMAGETYPE_JPEG) {
        throw new RuntimeException('Foto harus berformat JPEG.');
    }
    [$width, $height] = $info;
    if ($width < 100 || $height < 100 || $width > 4000 || $height > 4000) {
        throw new RuntimeException('Ukuran foto tidak wajar. Ambil foto lagi.');
    }

    $dir = dirname(__DIR__) . '/uploads/absensi/' . $sessionId;
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Foto gagal disimpan. Coba lagi.');
    }

    $name = 'p' . $participantId . '_' . bin2hex(random_bytes(6)) . '.jpg';
    $dest = $dir . '/' . $name;

    if (function_exists('imagecreatefromjpeg')) {
        $image = @imagecreatefromjpeg($file['tmp_name']);
        if (!$image) {
            throw new RuntimeException('Foto rusak. Ambil foto lagi.');
        }
        $ok = imagejpeg($image, $dest, 80);
        if (PHP_VERSION_ID < 80000) {
            imagedestroy($image);   // sejak PHP 8.0 gambar dibebaskan otomatis; fungsi ini deprecated di PHP 8.5
        }
    } else {
        $ok = move_uploaded_file($file['tmp_name'], $dest);
    }
    if (!$ok) {
        throw new RuntimeException('Foto gagal disimpan. Coba lagi.');
    }

    return 'uploads/absensi/' . $sessionId . '/' . $name;
}

/**
 * Apakah pengguna punya salah satu izin dalam daftar? Admin selalu lolos.
 * Contoh: has_any_permission($pdo, ['reports.view', 'attendance.correct'])
 */
function has_any_permission(PDO $pdo, array $codes): bool
{
    foreach ($codes as $code) {
        if (has_permission($pdo, $code)) {
            return true;
        }
    }
    return false;
}

/**
 * Halaman ini cukup dengan salah satu izin dalam daftar.
 */
function require_any_permission(PDO $pdo, array $codes): void
{
    require_login();

    if (!has_any_permission($pdo, $codes)) {
        http_response_code(403);
        exit('Anda tidak punya izin untuk membuka halaman ini.');
    }
}
