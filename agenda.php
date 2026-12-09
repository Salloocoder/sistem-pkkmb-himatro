<?php
// agenda.php — Daftar Agenda PKKMB (Publik)
require __DIR__ . '/config/database.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/waktu.php';

// Ambil semua kegiatan aktif yang tanggalnya hari ini atau ke depan
$today = date('Y-m-d');
$stmt = $pdo->prepare(
    "SELECT name, event_date, start_time, end_time, venue_text, description 
     FROM events 
     WHERE event_date >= ? AND status = 'aktif' 
     ORDER BY event_date ASC, start_time ASC"
);
$stmt->execute([$today]);
$events = $stmt->fetchAll();

$pageTitle = 'Agenda Kegiatan';
require __DIR__ . '/includes/header.php';
?>

<div class="container py-5 public-content-page agenda-page">
    <header class="public-page-heading">
        <span class="public-page-eyebrow"><i class="bi bi-calendar-week" aria-hidden="true"></i> Jadwal kegiatan</span>
        <h1>Agenda PKKMB</h1>
        <p>Jadwal lengkap rangkaian kegiatan PKKMB Jurusan Teknik Elektro.</p>
    </header>

    <div class="row justify-content-center">
        <div class="col-lg-9">
            <?php if (!$events): ?>
                <div class="public-empty-state agenda-empty-state">
                    <span class="public-empty-icon"><i class="bi bi-calendar2-x" aria-hidden="true"></i></span>
                    <h2>Belum Ada Agenda Terjadwal</h2>
                    <p>Silakan cek kembali nanti untuk pembaruan jadwal.</p>
                </div>
            <?php endif; ?>

            <div class="d-flex flex-column gap-3">
                <?php foreach ($events as $ev): ?>
                    <?php $date = new DateTimeImmutable($ev['event_date']); ?>
                    <article class="card card-modern agenda-event-card border-0 shadow-sm overflow-hidden">
                        <div class="row g-0">
                            <div class="col-md-3 agenda-event-date d-flex flex-column justify-content-center align-items-center p-4 text-center">
                                <div class="agenda-event-day fw-bold lh-1"><?= $date->format('d') ?></div>
                                <div class="agenda-event-month text-uppercase fw-bold"><?= BULAN_ID[(int)$date->format('n')] ?></div>
                                <div class="agenda-event-weekday mt-2 small"><?= HARI_ID[(int)$date->format('w')] ?></div>
                            </div>
                            <div class="col-md-9">
                                <div class="card-body agenda-event-body p-4">
                                    <h2 class="h4 fw-bold mb-3 text-dark"><?= e($ev['name']) ?></h2>
                                    <div class="row g-3 mb-3">
                                        <div class="col-sm-6">
                                            <div class="agenda-event-label text-secondary small mb-1"><i class="bi bi-clock me-1" aria-hidden="true"></i> Waktu</div>
                                            <div class="fw-semibold text-dark"><?= e(jam($ev['start_time'])) ?> - <?= e(jam($ev['end_time'])) ?> WITA</div>
                                        </div>
                                        <div class="col-sm-6">
                                            <div class="agenda-event-label text-secondary small mb-1"><i class="bi bi-geo-alt me-1" aria-hidden="true"></i> Tempat</div>
                                            <div class="fw-semibold text-dark"><?= e($ev['venue_text']) ?></div>
                                        </div>
                                    </div>
                                    <?php if ($ev['description']): ?>
                                        <p class="agenda-event-description text-secondary small mb-0 border-top pt-3 mt-2"><?= nl2br(e($ev['description'])) ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>