<?php
// galeri_detail.php — Lihat Foto dalam Album (Publik)
require __DIR__ . '/config/database.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/waktu.php';

$albumId = ctype_digit(get_str('id')) ? (int) get_str('id') : 0;
if ($albumId < 1) redirect(url('galeri.php'));

$stmt = $pdo->prepare('SELECT * FROM gallery_albums WHERE id = ?');
$stmt->execute([$albumId]);
$album = $stmt->fetch();

if (!$album) {
    http_response_code(404);
    exit('Album tidak ditemukan.');
}

$stmt = $pdo->prepare('SELECT * FROM gallery_items WHERE album_id = ? ORDER BY id DESC');
$stmt->execute([$albumId]);
$photos = $stmt->fetchAll();

$pageTitle = $album['name'];
require __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <!-- Tombol Kembali & Judul -->
    <div class="mb-4">
        <a href="<?= e(url('galeri.php')) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Galeri
        </a>
        <h2 class="fw-bold mt-3" style="color: var(--brand-navy);"><?= e($album['name']) ?></h2>
        <p class="text-secondary"><?= e($album['description']) ?></p>
    </div>

    <!-- Grid Foto -->
    <div class="row g-3">
        <?php if (!$photos): ?>
            <div class="col-12 text-center py-5">
                <p class="text-secondary">Belum ada foto di album ini.</p>
            </div>
        <?php endif; ?>

        <?php foreach ($photos as $p): ?>
            <div class="col-6 col-md-4 col-lg-3">
                <!-- Gunakan data-bs-toggle untuk fitur Lightbox (Zoom) bawaan Bootstrap -->
                <a href="#" data-bs-toggle="modal" data-bs-target="#imageModal" data-img-src="<?= e(url($p['image_path'])) ?>">
                    <img src="<?= e(url($p['image_path'])) ?>" class="img-fluid rounded shadow-sm w-100 hover-scale" style="height: 200px; object-fit: cover;" alt="Foto">
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Modal untuk Zoom Gambar -->
<div class="modal fade" id="imageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content bg-transparent border-0">
            <div class="modal-body text-center p-0 position-relative">
                <button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-3" data-bs-dismiss="modal" aria-label="Close" style="z-index: 10; background-color: rgba(0,0,0,0.5); padding: 1rem;"></button>
                <img src="" id="modalImage" class="img-fluid rounded shadow-lg" style="max-height: 85vh;">
            </div>
        </div>
    </div>
</div>

<!-- Script untuk mengisi Modal dengan Gambar yang diklik -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    var imageModal = document.getElementById('imageModal');
    imageModal.addEventListener('show.bs.modal', function (event) {
        var trigger = event.relatedTarget;
        var imageSrc = trigger.getAttribute('data-img-src');
        var modalImg = document.getElementById('modalImage');
        modalImg.src = imageSrc;
    });
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>