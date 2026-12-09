<?php
// galeri.php — Daftar Album Galeri (Publik)
require __DIR__ . '/config/database.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/waktu.php';

// Ambil semua album beserta jumlah foto dan cover
$albums = $pdo->query(
    'SELECT a.*, COUNT(i.id) AS total_photos 
     FROM gallery_albums a 
     LEFT JOIN gallery_items i ON i.album_id = a.id
     GROUP BY a.id 
     ORDER BY a.created_at DESC'
)->fetchAll();

$pageTitle = 'Galeri Kegiatan';
require __DIR__ . '/includes/header.php';
?>

<div class="container py-5 public-content-page gallery-page">
    <header class="public-page-heading">
        <span class="public-page-eyebrow"><i class="bi bi-images" aria-hidden="true"></i> Dokumentasi kegiatan</span>
        <h1>Galeri PKKMB</h1>
        <p>Dokumentasi momen-momen seru selama kegiatan PKKMB.</p>
    </header>

    <div class="row g-4">
        <?php if (!$albums): ?>
            <div class="col-12">
                <div class="public-empty-state gallery-empty-state">
                    <span class="public-empty-icon"><i class="bi bi-camera" aria-hidden="true"></i></span>
                    <h2>Belum Ada Album Foto</h2>
                    <p>Dokumentasi kegiatan akan ditampilkan di sini.</p>
                </div>
            </div>
        <?php endif; ?>

        <?php foreach ($albums as $a): ?>
            <?php 
                // Ambil 1 foto sebagai cover
                $cover = $pdo->prepare("SELECT image_path FROM gallery_items WHERE album_id = ? LIMIT 1");
                $cover->execute([$a['id']]);
                $coverImg = $cover->fetchColumn();
            ?>
            <div class="col-md-6 col-lg-4">
                <a href="<?= e(url('galeri_detail.php?id=' . $a['id'])) ?>" class="gallery-album-link">
                    <article class="card gallery-album-card h-100 border-0 shadow-sm overflow-hidden">
                        <div class="gallery-album-cover">
                        <?php if ($coverImg): ?>
                                <img src="<?= e(url($coverImg)) ?>" class="gallery-album-image" alt="<?= e($a['name']) ?>" loading="lazy">
                        <?php else: ?>
                                <div class="gallery-album-placeholder" aria-hidden="true">
                                    <i class="bi bi-camera"></i>
                                    <span>Foto belum tersedia</span>
                                </div>
                        <?php endif; ?>
                        </div>
                        <div class="card-body gallery-album-body p-4">
                            <h2 class="gallery-album-title"><?= e($a['name']) ?></h2>
                            <p class="gallery-album-description"><?= e($a['description'] ?: 'Klik untuk melihat foto.') ?></p>
                            <div class="gallery-album-meta">
                                <span class="gallery-photo-count"><i class="bi bi-camera me-1" aria-hidden="true"></i> <?= (int) $a['total_photos'] ?> Foto</span>
                                <span class="gallery-album-action">Buka Album <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
                            </div>
                        </div>
                    </article>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>