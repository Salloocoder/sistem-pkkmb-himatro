<?php
// index.php — Halaman Depan (Publik)
require __DIR__ . '/config/database.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/waktu.php';

// Jika sudah login, langsung arahkan ke dashboard masing-masing
if (current_user()) {
    redirect(role_home(current_user()['role']));
}

// 1. Ambil Pengumuman Terbaru
$stmt = $pdo->prepare("SELECT title, body, category, created_at FROM announcements WHERE status = 'published' ORDER BY created_at DESC LIMIT 3");
$stmt->execute();
$announcements = $stmt->fetchAll();

// 2. Ambil Agenda/Kegiatan Mendatang
$today = date('Y-m-d');
$stmt = $pdo->prepare("SELECT name, event_date, start_time, end_time, venue_text FROM events WHERE event_date >= ? AND status = 'aktif' ORDER BY event_date ASC LIMIT 3");
$stmt->execute([$today]);
$events = $stmt->fetchAll();

// 3. Ambil Artikel Terbaru
$stmt = $pdo->prepare("SELECT id, title, category, cover_path, created_at FROM articles WHERE status = 'published' ORDER BY created_at DESC LIMIT 3");
$stmt->execute();
$articles = $stmt->fetchAll();

$homeGalleryDir = __DIR__ . '/assets/img/pengurus';
$homeGalleryFiles = glob($homeGalleryDir . DIRECTORY_SEPARATOR . '*');
if ($homeGalleryFiles === false) {
    throw new RuntimeException('Gagal membaca folder foto pengurus.');
}

$homeGalleryPhotos = [];
foreach ($homeGalleryFiles as $photoPath) {
    if (is_file($photoPath) && in_array(strtolower(pathinfo($photoPath, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)) {
        $homeGalleryPhotos[] = $photoPath;
    }
}
sort($homeGalleryPhotos, SORT_NATURAL | SORT_FLAG_CASE);
$homeGalleryIndicatorCount = min(3, count($homeGalleryPhotos) + 1);

$pageTitle = 'Beranda';
$pageScripts = ['assets/js/home-gallery.js'];
require __DIR__ . '/includes/header.php';
?>

<!-- Hero Section -->
<div class="container home-hero">
    <section class="home-hero-panel mb-5">
        <div class="row align-items-center g-4">
            <div class="col-lg-7 home-hero-copy">
                <span class="home-hero-badge"><i class="bi bi-lightning-charge-fill" aria-hidden="true"></i> PKKMB HIMATRO 2026</span>
                <h1 class="home-hero-title">
                    <span class="home-hero-welcome">Selamat Datang di</span>
                    <span class="home-hero-brand">PKKMB HIMATRO</span>
                    <span class="home-hero-org">Fakultas Teknik, UNG</span>
                </h1>
                <p class="lead home-hero-description">
                Pusat informasi, registrasi peserta, dan manajemen kehadiran berbasis web untuk mahasiswa baru Jurusan Teknik Elektro dan Komputer.
                </p>
                <div class="d-flex gap-3 home-hero-actions">
                    <a href="<?= e(url('register.php')) ?>" class="btn btn-primary home-hero-primary">Daftar Sekarang <i class="bi bi-arrow-right ms-2" aria-hidden="true"></i></a>
                    <a href="<?= e(url('login.php')) ?>" class="btn btn-outline-light home-hero-secondary">Masuk Akun</a>
                </div>
            </div>
            <div class="col-lg-5 home-hero-visual">
                <div class="home-hero-gallery">
                    <div id="home-committee-carousel" class="carousel slide home-hero-photo-carousel<?= $homeGalleryPhotos ? ' is-draggable' : '' ?>" data-bs-touch="true" data-bs-interval="false" aria-label="Logo dan foto pengurus HIMATRO">
                        <div class="carousel-inner">
                            <div class="carousel-item active">
                                <img src="<?= e(url('assets/img/logo-himatro.png')) ?>" class="home-hero-photo home-hero-photo-logo" alt="Logo HIMATRO">
                            </div>
                            <?php foreach ($homeGalleryPhotos as $index => $photoPath): ?>
                                <div class="carousel-item">
                                    <img src="<?= e(url('assets/img/pengurus/' . rawurlencode(basename($photoPath)))) ?>" class="home-hero-photo" alt="Foto pengurus HIMATRO <?= e((string) ($index + 1)) ?>">
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php if ($homeGalleryPhotos): ?>
                        <div id="home-committee-indicators" class="home-hero-gallery-indicators" role="group" aria-label="Pilih slide foto">
                            <?php for ($dotIndex = 0; $dotIndex < $homeGalleryIndicatorCount; $dotIndex++): ?>
                                <button
                                    class="home-hero-gallery-indicator<?= $dotIndex === 0 ? ' active' : '' ?>"
                                    type="button"
                                    data-bs-target="#home-committee-carousel"
                                    data-bs-slide-to="<?= $dotIndex ?>"
                                    aria-label="Tampilkan slide <?= $dotIndex + 1 ?>"
                                    <?= $dotIndex === 0 ? 'aria-current="true"' : '' ?>
                                ></button>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- Section Pengumuman -->
    <div class="mb-5">
        <div class="announcement-section-heading mb-4">
            <div class="announcement-heading-icon"><i class="bi bi-megaphone"></i></div>
            <div>
                <h2 class="h4 fw-bold mb-1">Pengumuman Terbaru</h2>
                <p class="text-secondary mb-0">Informasi resmi seputar pelaksanaan PKKMB.</p>
            </div>
        </div>
        <div class="row g-4">
            <?php if (!$announcements): ?>
                <div class="col-12"><div class="alert alert-light border">Belum ada pengumuman terbaru.</div></div>
            <?php endif; ?>
            <?php foreach ($announcements as $a): ?>
                <div class="col-md-4">
                    <div class="card card-modern h-100 border-0 shadow-sm">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between mb-3">
                                <span class="badge text-bg-primary"><?= e($a['category'] ?: 'Umum') ?></span>
                                <small class="text-muted"><?= e(tanggal_id(substr($a['created_at'],0,10), false)) ?></small>
                            </div>
                            <h5 class="fw-bold mb-2"><?= e($a['title']) ?></h5>
                            <p class="text-secondary small mb-0"><?= nl2br(e(mb_substr($a['body'], 0, 100))) ?>...</p>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Section Agenda -->
    <div class="mb-5">
        <div class="announcement-section-heading mb-4">
            <div class="announcement-heading-icon"><i class="bi bi-calendar-event"></i></div>
            <div>
                <h2 class="h4 fw-bold mb-1">Agenda Mendatang</h2>
                <p class="text-secondary mb-0">Jadwal kegiatan PKKMB yang akan datang.</p>
            </div>
        </div>
        <div class="row g-4">
            <?php if (!$events): ?>
                <div class="col-12"><div class="alert alert-light border">Belum ada agenda terjadwal.</div></div>
            <?php endif; ?>
            <?php foreach ($events as $ev): ?>
                <div class="col-md-4">
                    <div class="card card-modern h-100 border-0 shadow-sm border-start border-4" style="border-left-color: var(--brand-yellow) !important;">
                        <div class="card-body p-4">
                            <div class="text-primary fw-bold mb-2"><?= e(tanggal_id($ev['event_date'])) ?></div>
                            <h5 class="fw-bold mb-2"><?= e($ev['name']) ?></h5>
                            <div class="text-secondary small mb-2"><i class="bi bi-clock me-1"></i> <?= e(jam($ev['start_time'])) ?> - <?= e(jam($ev['end_time'])) ?></div>
                            <div class="text-secondary small"><i class="bi bi-geo-alt me-1"></i> <?= e($ev['venue_text']) ?></div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Section Artikel -->
    <div class="mb-5">
        <div class="announcement-section-heading mb-4">
            <div class="announcement-heading-icon"><i class="bi bi-journal-text"></i></div>
            <div>
                <h2 class="h4 fw-bold mb-1">Informasi & Artikel</h2>
                <p class="text-secondary mb-0">Baca informasi pengenalan seputar jurusan.</p>
            </div>
        </div>
        <div class="row g-4">
            <?php if (!$articles): ?>
                <div class="col-12"><div class="alert alert-light border">Belum ada artikel.</div></div>
            <?php endif; ?>
            <?php foreach ($articles as $art): ?>
                <div class="col-md-4">
                    <a href="<?= e(url('artikel_baca.php?id=' . (int) $art['id'])) ?>" class="article-card-link">
                        <article class="card article-card border-0 shadow-sm overflow-hidden">
                            <?php if ($art['cover_path']): ?>
                                <img src="<?= e(url($art['cover_path'])) ?>" class="article-card-image" alt="<?= e($art['title']) ?>" loading="lazy">
                            <?php else: ?>
                                <div class="article-card-image article-card-placeholder" aria-hidden="true"><i class="bi bi-image"></i></div>
                            <?php endif; ?>
                            <div class="card-body p-4 d-flex flex-column">
                                <span class="badge text-bg-light border mb-3 text-dark align-self-start"><?= e($art['category'] ?: 'Umum') ?></span>
                                <h5 class="article-card-title fw-bold mb-3 text-dark"><?= e($art['title']) ?></h5>
                                <div class="d-flex justify-content-between align-items-center mt-auto pt-2">
                                    <small class="text-muted"><i class="bi bi-calendar3 me-1"></i> <?= e(tanggal_id(substr($art['created_at'],0,10), false)) ?></small>
                                    <span class="text-primary fw-bold small">Baca <i class="bi bi-arrow-right ms-1"></i></span>
                                </div>
                            </div>
                        </article>
                    </a>
                </div>
            <?php endforeach; ?>        
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>