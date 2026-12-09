<?php
// peserta/absen_kirim.php — menerima kiriman absen (JSON). Semua aturan diperiksa ulang di sini.
// Data dari HP (lokasi, akurasi, foto) hanya bahan pertimbangan; keputusan diambil oleh server.
// Endpoint ini membalas JSON murni. Peringatan atau pemberitahuan PHP (misalnya "deprecated" di PHP versi baru)
// tidak boleh ikut tercetak ke respons, karena akan merusak JSON. Semuanya dicatat ke log server saja.
ini_set('display_errors', '0');
ob_start();

require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';
require __DIR__ . '/../includes/absensi.php';

function json_out(int $status, array $data): void
{
    // Buang keluaran tak terduga (peringatan, spasi, dan sebagainya) supaya balasan tetap JSON murni.
    $stray = ob_get_level() > 0 ? ob_get_contents() : '';
    if ($stray !== '' && $stray !== false) {
        error_log('absen_kirim: keluaran tak terduga dibuang: ' . substr($stray, 0, 300));
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function fail(int $status, string $message): void
{
    json_out($status, ['ok' => false, 'message' => $message]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail(405, 'Metode tidak diizinkan.');
}

// Kiriman yang melebihi post_max_size dibuang PHP seluruhnya (POST dan FILES kosong).
if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    fail(413, 'Ukuran kiriman terlalu besar. Ambil foto lagi.');
}

// ---------- 1. Siapa yang mengirim ----------
$user = current_user();
if (!$user) {
    fail(401, 'Sesi login habis. Muat ulang halaman, lalu masuk lagi.');
}
if ($user['role'] !== 'peserta') {
    fail(403, 'Hanya peserta yang bisa melakukan absen.');
}
if (!csrf_valid(post_str('csrf_token'))) {
    fail(403, 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.');
}

$stmt = $pdo->prepare(
    'SELECT p.id, p.registration_status, u.is_active
     FROM participants p JOIN users u ON u.id = p.user_id
     WHERE p.user_id = ?'
);
$stmt->execute([$user['id']]);
$participant = $stmt->fetch();
if (!$participant || !(int) $participant['is_active']) {
    fail(403, 'Akun Anda tidak aktif. Hubungi panitia.');
}
if ($participant['registration_status'] !== 'verified') {
    fail(403, 'Akun Anda belum terverifikasi panitia, jadi belum bisa absen.');
}
$participantId = (int) $participant['id'];

// ---------- 2. Sesi yang diabsen ----------
$sessionIdText = post_str('session_id');
if (!ctype_digit($sessionIdText)) {
    fail(422, 'Sesi tidak valid.');
}
$stmt = $pdo->prepare(
    'SELECT s.id, s.status, s.start_at, s.end_at, e.status AS event_status,
            l.latitude, l.longitude, l.radius_m
     FROM attendance_sessions s
     JOIN events e ON e.id = s.event_id
     JOIN locations l ON l.id = s.location_id
     WHERE s.id = ?'
);
$stmt->execute([(int) $sessionIdText]);
$session = $stmt->fetch();
if (!$session) {
    fail(404, 'Sesi tidak ditemukan.');
}
$sessionId = (int) $session['id'];

$now    = new DateTimeImmutable('now');
$reason = session_closed_reason($session, $now);
if ($reason !== null) {
    fail(422, $reason);
}

$stmt = $pdo->prepare('SELECT id FROM attendance_records WHERE session_id = ? AND participant_id = ?');
$stmt->execute([$sessionId, $participantId]);
if ($stmt->fetch()) {
    fail(409, 'Anda sudah absen pada sesi ini.');
}

// ---------- 3. Lokasi ----------
$latText = post_str('latitude');
$lngText = post_str('longitude');
$accText = post_str('accuracy');
$ageText = post_str('fix_age_s');
foreach ([$latText, $lngText, $accText, $ageText] as $value) {
    if (!is_numeric($value)) {
        fail(422, 'Data lokasi tidak lengkap. Cari lokasi lagi.');
    }
}
$lat = (float) $latText;
$lng = (float) $lngText;
$acc = (float) $accText;
$age = (float) $ageText;

if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || $acc <= 0 || $acc > 100000) {
    fail(422, 'Data lokasi tidak valid. Cari lokasi lagi.');
}

// Lokasi yang sudah terlalu lama diambil bisa berasal dari tempat lain.
if ($age > 120) {
    fail(422, 'Lokasi sudah terlalu lama diambil. Cari lokasi lagi, lalu kirim.');
}

$maxAccuracy = (float) get_setting($pdo, 'gps_accuracy_max_m', '40');
if ($acc > $maxAccuracy) {
    fail(422, 'Akurasi lokasi ' . round($acc) . ' m terlalu besar (batas ' . round($maxAccuracy)
        . ' m). Coba di tempat yang lebih terbuka, lalu cari lokasi lagi.');
}

$distance = haversine_m((float) $session['latitude'], (float) $session['longitude'], $lat, $lng);
$radius   = (float) $session['radius_m'];
if ($distance > $radius) {
    fail(422, 'Anda berada sekitar ' . round($distance) . ' m dari titik absensi (batas ' . round($radius)
        . ' m). Mendekatlah ke lokasi kegiatan.');
}

// ---------- 4. Foto ----------
$file = $_FILES['photo'] ?? null;
if (!is_array($file) || is_array($file['name'] ?? null)) {
    fail(422, 'Foto belum terkirim. Ambil foto lagi.');
}
try {
    $photoPath = save_attendance_photo($file, $sessionId, $participantId);
} catch (RuntimeException $ex) {
    fail(422, $ex->getMessage());
}

// ---------- 5. Status hadir atau terlambat, lalu simpan ----------
$tolerance = (int) get_setting($pdo, 'late_tolerance_minutes', '15');
$lateAfter = (new DateTimeImmutable($session['start_at']))->modify('+' . $tolerance . ' minutes');
$status    = $now > $lateAfter ? 'terlambat' : 'hadir';

try {
    $pdo->prepare(
        'INSERT INTO attendance_records
            (session_id, participant_id, status, checked_in_at, latitude, longitude, accuracy_m, distance_m, photo_path)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $sessionId,
        $participantId,
        $status,
        $now->format('Y-m-d H:i:s'),
        number_format($lat, 7, '.', ''),
        number_format($lng, 7, '.', ''),
        number_format($acc, 2, '.', ''),
        number_format($distance, 2, '.', ''),
        $photoPath,
    ]);
} catch (PDOException $ex) {
    @unlink(dirname(__DIR__) . '/' . $photoPath);   // jangan tinggalkan foto tanpa catatan
    if ($ex->getCode() === '23000') {
        fail(409, 'Anda sudah absen pada sesi ini.');
    }
    error_log($ex->getMessage());
    fail(500, 'Terjadi kesalahan di server. Absen belum tercatat, coba lagi.');
}

json_out(200, [
    'ok'            => true,
    'status'        => $status,
    'status_label'  => $status === 'hadir' ? 'Hadir' : 'Terlambat',
    'distance_m'    => round($distance, 1),
    'accuracy_m'    => round($acc, 1),
    'checked_in_at' => $now->format('H:i'),
    'message'       => 'Absen tercatat.',
]);
