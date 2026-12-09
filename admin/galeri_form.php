<?php
// admin/galeri_form.php — Tambah/Edit Album
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';

require_role(['admin', 'panitia']);
$user = current_user();

$id = ctype_digit(get_str('id')) ? (int) get_str('id') : 0;
$isEdit = $id > 0;
$old = ['name' => '', 'description' => ''];
$errors = [];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM gallery_albums WHERE id = ?');
    $stmt->execute([$id]);
    $data = $stmt->fetch();
    if (!$data) { exit('Album tidak ditemukan.'); }
    $old = ['name' => $data['name'], 'description' => $data['description']];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid(post_str('csrf_token'))) $errors[] = 'CSRF token tidak valid.';
    
    $old['name'] = post_str('name');
    $old['description'] = post_str('description');

    if ($old['name'] === '') $errors[] = 'Nama album wajib diisi.';

    if (!$errors) {
        if ($isEdit) {
            $pdo->prepare('UPDATE gallery_albums SET name=?, description=? WHERE id=?')->execute([$old['name'], $old['description'], $id]);
            flash_set('success', 'Album diperbarui.');
        } else {
            $pdo->prepare('INSERT INTO gallery_albums (name, description, created_by) VALUES (?, ?, ?)')->execute([$old['name'], $old['description'], $user['id']]);
            flash_set('success', 'Album dibuat.');
        }
        redirect(url('admin/galeri.php'));
    }
}

$pageTitle = $isEdit ? 'Edit Album' : 'Buat Album Baru';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4">
    <a href="<?= e(url('admin/galeri.php')) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
</div>

<div class="card card-modern mx-auto shadow-sm" style="max-width: 600px;">
    <div class="card-body p-4">
        <h1 class="h4 fw-bold mb-4"><?= e($pageTitle) ?></h1>

        <?php if ($errors): ?>
            <div class="alert alert-danger"><?= e($errors[0]) ?></div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            
            <div class="mb-3">
                <label class="form-label fw-bold">Nama Album</label>
                <input type="text" class="form-control" name="name" value="<?= e($old['name']) ?>" required placeholder="Contoh: Pembukaan PKKMB 2026">
            </div>

            <div class="mb-4">
                <label class="form-label fw-bold">Deskripsi Singkat (Opsional)</label>
                <textarea class="form-control" name="description" rows="3"><?= e($old['description']) ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary w-100">Simpan Album</button>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>