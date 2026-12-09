<?php
// admin/galeri.php — Daftar Album Galeri
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';

require_role(['admin', 'panitia']);
$user = current_user();

// Ambil semua album beserta jumlah fotonya
$albums = $pdo->query(
    'SELECT a.*, u.full_name AS author, COUNT(i.id) AS total_photos 
     FROM gallery_albums a 
     LEFT JOIN users u ON u.id = a.created_by 
     LEFT JOIN gallery_items i ON i.album_id = a.id
     GROUP BY a.id 
     ORDER BY a.created_at DESC'
)->fetchAll();

$pageTitle = 'Galeri Foto';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="h4 fw-bold mb-0">Galeri Foto</h1>
    <a href="<?= e(url('admin/galeri_form.php')) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Buat Album Baru</a>
</div>

<div class="row g-4">
    <?php if (!$albums): ?>
        <div class="col-12"><div class="alert alert-light border text-center">Belum ada album galeri.</div></div>
    <?php endif; ?>
    
    <?php foreach ($albums as $a): ?>
        <div class="col-md-6 col-xl-4">
            <div class="card card-modern h-100 border-0 shadow-sm">
                <!-- Cover menggunakan 1 foto pertama dari album (jika ada) -->
                <?php 
                    $cover = $pdo->prepare("SELECT image_path FROM gallery_items WHERE album_id = ? LIMIT 1");
                    $cover->execute([$a['id']]);
                    $coverImg = $cover->fetchColumn();
                ?>
                <?php if ($coverImg): ?>
                    <img src="<?= e(url($coverImg)) ?>" class="card-img-top" style="height: 180px; object-fit: cover;" alt="Cover">
                <?php else: ?>
                    <div class="bg-secondary d-flex align-items-center justify-content-center" style="height: 180px;"><i class="bi bi-images text-white display-4"></i></div>
                <?php endif; ?>
                
                <div class="card-body p-4">
                    <h5 class="fw-bold mb-1"><?= e($a['name']) ?></h5>
                    <p class="text-secondary small mb-3"><?= e(mb_substr($a['description'], 0, 80)) ?>...</p>
                    
                    <div class="d-flex justify-content-between align-items-center mt-auto">
                        <span class="badge text-bg-primary rounded-pill"><i class="bi bi-camera me-1"></i> <?= $a['total_photos'] ?> Foto</span>
                        <div class="d-flex gap-2">
                            <a href="<?= e(url('admin/galeri_item.php?album_id=' . $a['id'])) ?>" class="btn btn-sm btn-outline-primary">Kelola Foto</a>
                            <a href="<?= e(url('admin/galeri_form.php?id=' . $a['id'])) ?>" class="btn btn-sm btn-light"><i class="bi bi-pencil"></i></a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>