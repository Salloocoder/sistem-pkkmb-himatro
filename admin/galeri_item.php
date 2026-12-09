<?php
// admin/galeri_item.php — Upload & Kelola Foto dalam Album
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';

require_role(['admin', 'panitia']);

$albumId = ctype_digit(get_str('album_id')) ? (int) get_str('album_id') : 0;
$stmt = $pdo->prepare('SELECT name FROM gallery_albums WHERE id = ?');
$stmt->execute([$albumId]);
$album = $stmt->fetch();
if (!$album) { exit('Album tidak ditemukan.'); }

$errors = [];

// --- Proses Upload Foto ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['photos'])) {
    if (!csrf_valid(post_str('csrf_token'))) $errors[] = 'CSRF tidak valid.';

    $files = $_FILES['photos'];
    $uploadedCount = 0;
    $uploadDir = dirname(__DIR__) . '/uploads/galeri/';
    
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0775, true);

    // Looping jika user memilih lebih dari 1 file
    foreach ($files['name'] as $i => $name) {
        if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;

        $tmp = $files['tmp_name'][$i];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $tmp);
        
        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array($mime, $allowed)) continue;

        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $newName = 'img_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        
        if (move_uploaded_file($tmp, $uploadDir . $newName)) {
            $path = 'uploads/galeri/' . $newName;
            $pdo->prepare('INSERT INTO gallery_items (album_id, image_path) VALUES (?, ?)')->execute([$albumId, $path]);
            $uploadedCount++;
        }
    }

    if ($uploadedCount > 0) {
        flash_set('success', "$uploadedCount foto berhasil diunggah.");
        redirect(url('admin/galeri_item.php?album_id=' . $albumId));
    } else {
        $errors[] = 'Tidak ada foto valid yang diunggah. Pastikan format JPG/PNG/WEBP.';
    }
}

// --- Proses Hapus Foto ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    if (csrf_valid(post_str('csrf_token'))) {
        $delId = (int) post_str('delete_id');
        $stmt = $pdo->prepare('SELECT image_path FROM gallery_items WHERE id = ? AND album_id = ?');
        $stmt->execute([$delId, $albumId]);
        $path = $stmt->fetchColumn();
        
        if ($path) {
            $pdo->prepare('DELETE FROM gallery_items WHERE id = ?')->execute([$delId]);
            if (file_exists(dirname(__DIR__) . '/' . $path)) @unlink(dirname(__DIR__) . '/' . $path);
            flash_set('success', 'Foto dihapus.');
        }
        redirect(url('admin/galeri_item.php?album_id=' . $albumId));
    }
}

$photos = $pdo->prepare('SELECT * FROM gallery_items WHERE album_id = ? ORDER BY id DESC');
$photos->execute([$albumId]);
$items = $photos->fetchAll();

$flash = flash_get();
$pageTitle = 'Kelola Foto Album';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4">
    <a href="<?= e(url('admin/galeri.php')) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
        <i class="bi bi-arrow-left me-1"></i> Kembali ke Daftar Album
    </a>
</div>

<h1 class="h4 fw-bold mb-1">Album: <?= e($album['name']) ?></h1>
<p class="text-secondary small mb-4">Upload foto-foto kegiatan ke dalam album ini.</p>

<?php if ($flash): ?><div class="alert alert-<?= $flash['type'] ?>"><?= e($flash['message']) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="alert alert-danger"><?= e($errors[0]) ?></div><?php endif; ?>

<div class="card card-modern p-4 mb-4 border-0 shadow-sm">
    <form method="post" enctype="multipart/form-data" class="d-flex gap-3 align-items-end">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="flex-grow-1">
            <label class="form-label fw-bold">Pilih Foto (Bisa pilih banyak sekaligus)</label>
            <input type="file" class="form-control" name="photos[]" multiple accept="image/jpeg, image/png, image/webp" required>
        </div>
        <button type="submit" class="btn btn-primary fw-bold"><i class="bi bi-upload"></i> Unggah</button>
    </form>
</div>

<div class="row g-3">
    <?php if (!$items): ?>
        <div class="col-12 text-center text-secondary py-5">Belum ada foto di album ini.</div>
    <?php endif; ?>
    
    <?php foreach ($items as $img): ?>
        <div class="col-6 col-md-4 col-lg-3">
            <div class="card border-0 shadow-sm position-relative group-hover">
                <img src="<?= e(url($img['image_path'])) ?>" class="card-img-top rounded" style="height: 150px; object-fit: cover;">
                <form method="post" class="position-absolute top-0 end-0 m-2" onsubmit="return confirm('Hapus foto ini?');">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="delete_id" value="<?= $img['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-danger rounded-circle p-1" style="width: 28px; height: 28px;"><i class="bi bi-x-lg" style="font-size: 0.7rem;"></i></button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>