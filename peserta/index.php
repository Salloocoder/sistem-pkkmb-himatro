<?php
// peserta/index.php — beranda peserta: status, sesi yang bisa diabsen, dan riwayat absensi
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';

require_role(['peserta']);
$user = current_user();

$stmt = $pdo->prepare(
    'SELECT p.id, p.nim, p.registration_status, p.interest_academic, p.interest_non_academic, sp.name AS prodi
     FROM participants p
     JOIN study_programs sp ON sp.id = p.study_program_id
     WHERE p.user_id = ?'
);
$stmt->execute([$user['id']]);
$me = $stmt->fetch();

$statusLabel = [
    'pending'  => ['Menunggu verifikasi', 'warning'],
    'verified' => ['Terverifikasi', 'success'],
    'rejected' => ['Ditolak', 'danger'],
];
$recordLabel = [
    'hadir'      => ['Hadir', 'success'],
    'terlambat'  => ['Terlambat', 'warning'],
    'izin'       => ['Izin', 'info'],
    'tidak_hadir' => ['Tidak hadir', 'danger'],
];

$available = $upcoming = $history = [];
if ($me && $me['registration_status'] === 'verified') {
    $now    = new DateTimeImmutable('now');
    $nowSql = $now->format('Y-m-d H:i:s');
    $weekSql = $now->modify('+7 days')->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare(
        "SELECT s.id, s.name, s.start_at, s.end_at, e.name AS event_name, l.name AS lokasi
         FROM attendance_sessions s
         JOIN events e ON e.id = s.event_id
         JOIN locations l ON l.id = s.location_id
         WHERE e.status = 'aktif' AND s.status = 'open'
           AND s.start_at <= ? AND s.end_at >= ?
           AND NOT EXISTS (SELECT 1 FROM attendance_records r WHERE r.session_id = s.id AND r.participant_id = ?)
         ORDER BY s.start_at"
    );
    $stmt->execute([$nowSql, $nowSql, $me['id']]);
    $available = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT s.id, s.name, s.start_at, s.end_at, e.name AS event_name, l.name AS lokasi
         FROM attendance_sessions s
         JOIN events e ON e.id = s.event_id
         JOIN locations l ON l.id = s.location_id
         WHERE e.status = 'aktif' AND s.status = 'open' AND s.start_at > ? AND s.start_at <= ?
         ORDER BY s.start_at
         LIMIT 5"
    );
    $stmt->execute([$nowSql, $weekSql]);
    $upcoming = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        'SELECT r.status, r.checked_in_at, r.distance_m, s.name AS sesi, e.name AS kegiatan
         FROM attendance_records r
         JOIN attendance_sessions s ON s.id = r.session_id
         JOIN events e ON e.id = s.event_id
         WHERE r.participant_id = ?
         ORDER BY r.id DESC
         LIMIT 20'
    );
    $stmt->execute([$me['id']]);
    $history = $stmt->fetchAll();
}

// AMBIL DATA PENGUMUMAN
$stmt = $pdo->prepare("SELECT title, body, category, created_at FROM announcements WHERE status = 'published' ORDER BY created_at DESC LIMIT 3");
$stmt->execute();
$pengumuman = $stmt->fetchAll();

// AMBIL DATA DOKUMEN
$stmt = $pdo->prepare("SELECT title, file_name, file_path, category FROM documents WHERE access IN ('public', 'peserta') ORDER BY created_at DESC");
$stmt->execute();
$dokumen = $stmt->fetchAll();

$pageTitle = 'Beranda peserta';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4 participant-dashboard">
    <!-- Kolom Kiri: Profil, Pengumuman & Sesi Aktif -->
    <div class="col-lg-8">
        
        <!-- Kartu Profil -->
        <section class="card card-modern participant-profile-card mb-4">
            <div class="card-body p-4">
                <div class="d-flex justify-content-between align-items-start mb-4 participant-profile-header">
                    <div>
                        <h1 class="h3 fw-bold mb-1">Halo, <?= e(explode(' ', $user['full_name'])[0]) ?>! 👋</h1>
                        <p class="text-secondary mb-0">Selamat datang di portal PKKMB.</p>
                    </div>
                    <div class="text-end participant-profile-status">
                        <?php if ($me): ?>
                            <?php [$label, $color] = $statusLabel[$me['registration_status']] ?? ['Tidak diketahui', 'secondary']; ?>
                            <span class="badge rounded-pill text-bg-<?= e($color) ?> px-3 py-2"><?= e($label) ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!$me): ?>
                    <div class="alert alert-danger mb-0">Data peserta untuk akun ini tidak ditemukan. Hubungi panitia.</div>
                <?php else: ?>
                    <div class="row g-3 bg-light rounded p-3 mx-0 participant-summary">
                        <div class="col-6 col-md-4">
                            <div class="text-muted small">NIM</div>
                            <div class="fw-bold fs-5"><?= e($me['nim']) ?></div>
                        </div>
                        <div class="col-6 col-md-4">
                            <div class="text-muted small">Program Studi</div>
                            <div class="fw-bold fs-6"><?= e($me['prodi']) ?></div>
                        </div>
                        <div class="col-12 col-md-4">
                            <div class="text-muted small mb-1">Pilihan Minat &amp; Bakat</div>
                            <div class="d-flex flex-wrap gap-1">
                                <?php if ($me['interest_academic']): ?>
                                    <span class="badge rounded-pill text-bg-primary">Akademik</span>
                                <?php endif; ?>
                                <?php if ($me['interest_non_academic']): ?>
                                    <span class="badge rounded-pill text-bg-info">Non-akademik</span>
                                <?php endif; ?>
                                <?php if (!$me['interest_academic'] && !$me['interest_non_academic']): ?>
                                    <span class="text-secondary small">Belum diisi</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php if ($me['registration_status'] === 'pending'): ?>
                        <div class="alert alert-warning mt-3 mb-0 small">Panitia sedang memeriksa data Anda. Absensi bisa dilakukan setelah akun terverifikasi.</div>
                    <?php elseif ($me['registration_status'] === 'rejected'): ?>
                        <div class="alert alert-danger mt-3 mb-0 small">Registrasi Anda ditolak. Hubungi panitia untuk memperbaiki data.</div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>

        <!-- BAGIAN PENGUMUMAN -->
        <?php if ($pengumuman): ?>
            <div class="announcement-section-heading mt-4 mb-3">
                <div class="announcement-heading-icon"><i class="bi bi-megaphone"></i></div>
                <div>
                    <h4 class="fw-bold mb-1">Pengumuman Terbaru</h4>
                    <p class="text-secondary small mb-0">Informasi penting dari panitia untuk peserta.</p>
                </div>
            </div>
            <div class="row g-3 mb-4">
                <?php foreach ($pengumuman as $p): ?>
                    <?php
                    $announcementPreview = trim($p['body']);
                    if (mb_strlen($announcementPreview) > 180) {
                        $announcementPreview = mb_substr($announcementPreview, 0, 180) . '...';
                    }
                    ?>
                    <div class="col-12">
                        <article class="card announcement-card h-100">
                            <div class="card-body p-3 p-md-4">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                                    <span class="badge rounded-pill text-bg-primary px-3 py-2">
                                        <i class="bi bi-megaphone-fill me-1"></i><?= e($p['category'] ?: 'Umum') ?>
                                    </span>
                                    <time class="announcement-date text-muted small text-nowrap" datetime="<?= e($p['created_at']) ?>">
                                        <i class="bi bi-calendar3 me-1"></i><?= e(tanggal_id(substr($p['created_at'], 0, 10), false)) ?>
                                    </time>
                                </div>
                                <h5 class="announcement-title fw-bold mb-2"><?= e($p['title']) ?></h5>
                                <p class="announcement-preview text-secondary mb-0"><?= nl2br(e($announcementPreview)) ?></p>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <!-- END BAGIAN PENGUMUMAN -->

        <!-- Sesi Absensi -->
        <?php if ($me && $me['registration_status'] === 'verified'): ?>
            <div class="announcement-section-heading participant-section-heading mt-4 mb-3">
                <div class="announcement-heading-icon"><i class="bi bi-calendar-check" aria-hidden="true"></i></div>
                <div>
                    <h2 class="h4 fw-bold mb-1">Sesi Absensi Tersedia</h2>
                    <p class="text-secondary small mb-0">Sesi yang dapat Anda ikuti saat ini.</p>
                </div>
            </div>
            <?php if (!$available): ?>
                <div class="card card-modern participant-empty-state p-4 text-center mb-4">
                    <i class="bi bi-calendar2-check" aria-hidden="true"></i>
                    <p class="text-secondary mb-0">Belum ada sesi yang dibuka saat ini.</p>
                </div>
            <?php endif; ?>
            
            <?php foreach ($available as $s): ?>
                <?php $start = new DateTimeImmutable($s['start_at']); $end = new DateTimeImmutable($s['end_at']); ?>
                <div class="card card-modern mb-3 border-start border-4 participant-session-card" style="border-left-color: var(--brand-yellow) !important;">
                    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div>
                            <div class="fw-bold fs-5 mb-1"><?= e($s['name']) ?></div>
                            <div class="text-secondary small">
                                <i class="bi bi-calendar-event me-1"></i> <?= e($s['event_name']) ?><br>
                                <i class="bi bi-geo-alt me-1"></i> <?= e($s['lokasi']) ?> &middot; 
                                <i class="bi bi-clock me-1"></i> <?= e($start->format('H:i')) ?>&ndash;<?= e($end->format('H:i')) ?>
                            </div>
                        </div>
                        <a class="btn btn-primary px-4 py-2 participant-session-action" href="<?= e(url('peserta/absen.php?session_id=' . (int) $s['id'])) ?>">
                            Absen Sekarang <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php if ($upcoming): ?>
                <h2 class="participant-upcoming-title mb-2 mt-4"><i class="bi bi-clock-history me-2" aria-hidden="true"></i>Sesi Mendatang</h2>
                <?php foreach ($upcoming as $s): ?>
                    <?php $start = new DateTimeImmutable($s['start_at']); $end = new DateTimeImmutable($s['end_at']); ?>
                    <div class="participant-upcoming-item small mb-2 p-3 border rounded bg-white">
                        <span class="fw-bold"><?= e($s['name']) ?></span>
                        <span class="text-secondary">
                            &middot; <?= e($s['event_name']) ?> &middot; <?= e(tanggal_id($start->format('Y-m-d'))) ?>,
                            <?= e($start->format('H:i')) ?>&ndash;<?= e($end->format('H:i')) ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Kolom Kanan: Dokumen & Riwayat -->
    <div class="col-lg-4">
        <!-- BAGIAN DOKUMEN -->
        <?php if ($dokumen): ?>
        <div class="card card-modern mb-4">
            <div class="card-header bg-white border-0 pt-4 pb-0">
                <h5 class="fw-bold"><i class="bi bi-folder2-open text-primary me-2"></i>Dokumen PKKMB</h5>
            </div>
            <div class="card-body">
                <div class="d-flex flex-column gap-2">
                    <?php foreach ($dokumen as $doc): ?>
                        <a href="<?= e(url($doc['file_path'])) ?>" target="_blank" class="participant-document-link d-flex align-items-center gap-3 p-2 rounded border text-decoration-none text-dark hover-scale">
                            <div class="bg-light rounded p-2 text-primary">
                                <i class="bi bi-file-earmark-arrow-down fs-5"></i>
                            </div>
                            <div class="overflow-hidden">
                                <div class="fw-bold small text-truncate"><?= e($doc['title']) ?></div>
                                <div class="text-secondary" style="font-size: 0.75rem;"><?= e($doc['category'] ?: 'Umum') ?></div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- RIWAYAT ABSENSI -->
        <div class="card card-modern">
            <div class="card-header bg-white border-0 pt-4 pb-0">
                <h5 class="fw-bold"><i class="bi bi-clock-history me-2"></i>Riwayat Absensi</h5>
            </div>
            <div class="card-body">
                <?php if (!$history): ?>
                    <p class="text-secondary small text-center py-4">Belum ada riwayat.</p>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($history as $h): ?>
                            <?php [$label, $color] = $recordLabel[$h['status']] ?? ['?', 'secondary']; ?>
                            <div class="participant-history-item d-flex align-items-center gap-3 p-2 rounded border">
                                <div class="text-bg-<?= e($color) ?> rounded d-flex align-items-center justify-content-center" style="width: 40px; height: 40px; flex-shrink: 0;">
                                    <i class="bi bi-check-lg fs-5"></i>
                                </div>
                                <div class="overflow-hidden">
                                    <div class="fw-bold small text-truncate"><?= e($h['sesi']) ?></div>
                                    <div class="text-secondary" style="font-size: 0.75rem;">
                                        <?= e($h['kegiatan']) ?><br>
                                        <?= $h['checked_in_at'] ? e(substr($h['checked_in_at'], 11, 5)) : '-' ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>