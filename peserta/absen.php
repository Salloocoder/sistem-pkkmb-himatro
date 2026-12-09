<?php
// peserta/absen.php — halaman absen: cari lokasi, ambil foto, kirim.
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';
require __DIR__ . '/../includes/absensi.php';

require_role(['peserta']);
$user = current_user();

$sessionId = ctype_digit(get_str('session_id')) ? (int) get_str('session_id') : 0;

$stmt = $pdo->prepare(
    'SELECT s.id, s.name, s.start_at, s.end_at, s.status, e.name AS event_name, e.status AS event_status,
            l.name AS lokasi, l.latitude, l.longitude, l.radius_m
     FROM attendance_sessions s
     JOIN events e ON e.id = s.event_id
     JOIN locations l ON l.id = s.location_id
     WHERE s.id = ?'
);
$stmt->execute([$sessionId]);
$session = $stmt->fetch();
if (!$session) {
    http_response_code(404);
    exit('Sesi tidak ditemukan.');
}

$stmt = $pdo->prepare('SELECT id, registration_status FROM participants WHERE user_id = ?');
$stmt->execute([$user['id']]);
$participant = $stmt->fetch();

$problem = null;
if (!$participant || $participant['registration_status'] !== 'verified') {
    $problem = 'Akun Anda belum terverifikasi panitia, jadi belum bisa absen.';
} else {
    $stmt = $pdo->prepare('SELECT status FROM attendance_records WHERE session_id = ? AND participant_id = ?');
    $stmt->execute([$sessionId, $participant['id']]);
    if ($stmt->fetch()) {
        $problem = 'Anda sudah absen pada sesi ini.';
    } else {
        $problem = session_closed_reason($session, new DateTimeImmutable('now'));
    }
}

$maxAccuracy = (float) get_setting($pdo, 'gps_accuracy_max_m', '40');
$start = new DateTimeImmutable($session['start_at']);
$end   = new DateTimeImmutable($session['end_at']);
$fmt   = fn($v) => rtrim(rtrim(number_format((float) $v, 7, '.', ''), '0'), '.');

$pageTitle   = 'Absen';
$pageScripts = $problem === null ? ['assets/js/absen.js'] : [];
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-3">
    <a href="<?= e(url('peserta/index.php')) ?>" class="btn-back">
        <i class="bi bi-arrow-left"></i><span>Kembali ke Beranda</span>
    </a>
</div>

<div class="card card-modern mx-auto shadow-sm" style="max-width: 600px;">
    <div class="card-body p-4">
        <h1 class="h4 fw-bold mb-2">Absen Sesi</h1>
        <div class="p-3 bg-light rounded mb-4">
            <div class="fw-bold fs-5 text-primary"><?= e($session['name']) ?></div>
            <div class="text-secondary small mt-1">
                <i class="bi bi-calendar-event me-1"></i> <?= e($session['event_name']) ?> &middot; <?= e($session['lokasi']) ?><br>
                <i class="bi bi-clock me-1"></i> <?= e(tanggal_id($start->format('Y-m-d'))) ?>, <?= e($start->format('H:i')) ?>&ndash;<?= e($end->format('H:i')) ?>
            </div>
        </div>

        <?php if ($problem !== null): ?>
            <div class="alert alert-warning mb-0" role="alert"><?= e($problem) ?></div>
        <?php else: ?>
            <div id="absen-app"
                 data-endpoint="<?= e(url('peserta/absen_kirim.php')) ?>"
                 data-csrf="<?= e(csrf_token()) ?>"
                 data-home="<?= e(url('peserta/index.php')) ?>"
                 data-session-id="<?= (int) $session['id'] ?>"
                 data-target-lat="<?= e($fmt($session['latitude'])) ?>"
                 data-target-lng="<?= e($fmt($session['longitude'])) ?>"
                 data-radius="<?= e(rtrim(rtrim((string) $session['radius_m'], '0'), '.')) ?>"
                 data-max-accuracy="<?= e((string) $maxAccuracy) ?>">

                <div id="secure-warning" class="alert alert-danger d-none" role="alert">
                    Halaman ini harus dibuka lewat alamat HTTPS agar lokasi dan kamera bisa dipakai.
                </div>

                <!-- Langkah 1: lokasi -->
                <section class="mb-4">
                    <h2 class="h6 text-uppercase fw-bold text-muted mb-3"><span class="badge bg-primary me-2">1</span> Lokasi Anda</h2>
                    <button type="button" id="btn-locate" class="btn btn-outline-primary w-100 mb-2"><i class="bi bi-geo-alt me-1"></i> Cari Lokasi Saya</button>
                    <div id="loc-status" class="small text-secondary text-center">Tekan tombol untuk mencari lokasi Anda.</div>
                    <div id="loc-detail" class="small mt-1 text-center"></div>
                </section>

                <!-- Langkah 2: foto -->
                <section class="mb-4 card card-modern p-3">
                    <h2 class="h6 text-uppercase fw-bold text-muted mb-3"><span class="badge bg-primary me-2">2</span> Foto Selfie</h2>
                    
                    <div class="camera-container text-center bg-dark rounded mb-3 position-relative overflow-hidden d-flex justify-content-center align-items-center" style="min-height: 250px;">
                        <video id="video" autoplay playsinline muted class="w-100 d-none" style="max-height: 400px; object-fit: cover;"></video>
                        <img id="preview" class="w-100 d-none" alt="Foto absen" style="max-height: 400px; object-fit: cover;">
                        <canvas id="canvas" class="d-none"></canvas>
                        
                        <!-- Placeholder -->
                        <div id="camera-placeholder" class="text-white-50 position-absolute">
                            <i class="bi bi-camera-video fs-1 d-block mb-2"></i>
                            Kamera belum aktif
                        </div>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        <div class="d-flex justify-content-center gap-3">
                            <button type="button" id="btn-cam" class="btn btn-primary rounded-pill px-4"><i class="bi bi-camera-video me-2"></i>Buka Kamera</button>
                            <button type="button" id="btn-shot" class="btn btn-danger rounded-circle d-none shadow-lg" style="width: 65px; height: 65px; border: 4px solid #fff;">
                                <span class="visually-hidden">Ambil Foto</span>
                            </button>
                        </div>
                        
                        <div class="text-center">
                            <button type="button" id="btn-retake" class="btn btn-outline-secondary btn-sm d-none mt-2"><i class="bi bi-arrow-counterclockwise me-1"></i>Ulangi Foto</button>
                        </div>
                    </div>

                    <div id="fallback" class="d-none mt-3">
                        <label for="file-in" class="form-label small text-secondary">Kamera langsung tidak tersedia. Gunakan aplikasi kamera HP:</label>
                        <input id="file-in" type="file" accept="image/*" capture="user" class="form-control form-control-sm">
                    </div>
                    <div id="photo-status" class="small text-secondary text-center mt-3"><i class="bi bi-info-circle me-1"></i> Belum ada foto.</div>
                </section>

                <!-- Langkah 3: kirim -->
                <section>
                    <h2 class="h6 text-uppercase fw-bold text-muted mb-3"><span class="badge bg-primary me-2">3</span> Kirim Absen</h2>
                    <button type="button" id="btn-submit" class="btn btn-primary w-100 py-3 fw-bold fs-5" disabled>Kirim Absen</button>
                    <div id="submit-message" class="small mt-2 text-center" role="alert"></div>
                </section>

                <div id="success-box" class="d-none text-center py-4">
                    <div class="display-1 text-success mb-3"><i class="bi bi-check-circle-fill"></i></div>
                    <h2 class="fw-bold" id="success-title"></h2>
                    <p class="text-secondary" id="success-detail"></p>
                    <a href="<?= e(url('peserta/index.php')) ?>" class="btn btn-primary mt-3">Kembali ke Beranda</a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>