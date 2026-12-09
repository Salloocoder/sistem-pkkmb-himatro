<?php
// artikel_baca.php — Halaman baca artikel lengkap (Publik)
require __DIR__ . '/config/database.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/waktu.php';

// Ambil ID dari URL
$id = ctype_digit(get_str('id')) ? (int) get_str('id') : 0;
if ($id < 1) {
    redirect(url('index.php'));
}

// Ambil data artikel yang statusnya 'published'
$stmt = $pdo->prepare(
    'SELECT a.*, u.full_name AS author 
     FROM articles a 
     LEFT JOIN users u ON u.id = a.created_by 
     WHERE a.id = ? AND a.status = "published"'
);
$stmt->execute([$id]);
$artikel = $stmt->fetch();

if (!$artikel) {
    http_response_code(404);
    exit('Artikel tidak ditemukan atau belum dipublikasikan.');
}

$pageTitle = $artikel['title'];
require __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <!-- Tombol Kembali -->
            <a href="<?= e(url('index.php')) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none mb-4">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Beranda
            </a>

            <!-- Judul & Meta -->
            <div class="mb-4">
                <span class="badge text-bg-primary mb-3 px-3 py-2"><?= e($artikel['category'] ?: 'Umum') ?></span>
                <h1 class="fw-bold mb-3" style="color: var(--brand-navy); line-height: 1.3;"><?= e($artikel['title']) ?></h1>
                <div class="text-secondary small d-flex align-items-center gap-3">
                    <span><i class="bi bi-person-circle me-1"></i> <?= e($artikel['author'] ?? 'Admin') ?></span>
                    <span><i class="bi bi-calendar3 me-1"></i> <?= e(tanggal_id(substr($artikel['created_at'],0,10))) ?></span>
                </div>
            </div>

            <!-- Gambar Sampul -->
            <?php if ($artikel['cover_path']): ?>
                <img src="<?= e(url($artikel['cover_path'])) ?>" alt="<?= e($artikel['title']) ?>" class="img-fluid rounded-4 shadow-sm mb-4 w-100" style="max-height: 400px; object-fit: cover;">
            <?php endif; ?>

            <!-- Isi Artikel -->
            <div class="card card-modern border-0 shadow-sm p-4 p-md-5">
                <div class="artikel-content" style="font-size: 1.1rem; line-height: 1.8; color: #334155;">
                    <?= nl2br(e($artikel['body'])) ?>
                </div>
            </div>
            
            <!-- Footer Artikel -->
            <div class="mt-4 text-center">
                <hr>
                <p class="text-muted small">Terima kasih telah membaca informasi ini.</p>
                <a href="<?= e(url('index.php')) ?>" class="btn btn-primary rounded-pill px-4 mt-2">Baca Artikel Lainnya</a>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>