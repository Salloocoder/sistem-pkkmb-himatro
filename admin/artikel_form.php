<?php
// admin/artikel_form.php — Form Tambah/Edit Artikel
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';

require_role(['admin', 'panitia']);
$user = current_user();

$id = ctype_digit(get_str('id')) ? (int) get_str('id') : 0;
$isEdit = $id > 0;

$old = [
    'title' => '', 'category' => 'Umum', 'body' => '', 'status' => 'draft', 'cover_path' => ''
];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM articles WHERE id = ?');
    $stmt->execute([$id]);
    $data = $stmt->fetch();
    if (!$data) { http_response_code(404); exit('Artikel tidak ditemukan.'); }
    $old = [
        'title' => $data['title'], 'category' => $data['category'], 
        'body' => $data['body'], 'status' => $data['status'], 'cover_path' => $data['cover_path']
    ];
}

$errors = [];
function createSlug($string) {
    $string = strtolower($string);
    $string = preg_replace('/[^a-z0-9-]/', '-', $string);
    return trim(preg_replace('/-+/', '-', $string), '-');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid(post_str('csrf_token'))) $errors[] = 'Sesi formulir tidak valid.';

    $old['title'] = post_str('title');
    $old['category'] = post_str('category');
    $old['body'] = post_str('body');
    $old['status'] = post_str('status');

    if ($old['title'] === '') $errors[] = 'Judul wajib diisi.';
    if ($old['body'] === '') $errors[] = 'Isi artikel wajib diisi.';

    // Proses Upload Gambar
    $newCoverPath = $old['cover_path'];
    if (isset($_FILES['cover']) && $_FILES['cover']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['cover'];
        $allowed = ['image/jpeg', 'image/png', 'image/webp'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        
        if (!in_array($mime, $allowed)) {
            $errors[] = 'Format gambar harus JPG, PNG, atau WEBP.';
        } elseif ($file['size'] > 2 * 1024 * 1024) { // Max 2MB
            $errors[] = 'Ukuran gambar maksimal 2MB.';
        } else {
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'artikel_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $uploadDir = dirname(__DIR__) . '/uploads/artikel/';
            
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0775, true);
            
            if (move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
                // Hapus gambar lama jika ada
                if ($isEdit && $old['cover_path'] && file_exists(dirname(__DIR__) . '/' . $old['cover_path'])) {
                    @unlink(dirname(__DIR__) . '/' . $old['cover_path']);
                }
                $newCoverPath = 'uploads/artikel/' . $filename;
            } else {
                $errors[] = 'Gagal mengunggah gambar.';
            }
        }
    }

    if (!$errors) {
        $slug = createSlug($old['title']);
        $publishedAt = $old['status'] === 'published' ? date('Y-m-d H:i:s') : null;

        try {
            $pdo->beginTransaction();
            
            if ($isEdit) {
                // Jika sebelumnya draft dan sekarang published, set published_at
                $pubSql = $old['status'] === 'published' && !$data['published_at'] ? ', published_at = NOW()' : '';
                $pdo->prepare("UPDATE articles SET title=?, slug=?, category=?, body=?, cover_path=?, status=? $pubSql, updated_at=NOW() WHERE id=?")
                    ->execute([$old['title'], $slug, $old['category'], $old['body'], $newCoverPath, $old['status'], $id]);
                $action = 'article.update';
            } else {
                $pdo->prepare('INSERT INTO articles (title, slug, category, body, cover_path, status, published_at, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())')
                    ->execute([$old['title'], $slug, $old['category'], $old['body'], $newCoverPath, $old['status'], $publishedAt, $user['id']]);
                $id = $pdo->lastInsertId();
                $action = 'article.create';
            }

            $pdo->prepare('INSERT INTO audit_logs (user_id, action, table_name, record_id, new_values, ip_address) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$user['id'], $action, 'articles', $id, json_encode($old), $_SERVER['REMOTE_ADDR'] ?? null]);

            $pdo->commit();
            flash_set('success', 'Artikel berhasil disimpan.');
            redirect(url('admin/artikel.php'));
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Kesalahan DB: ' . $ex->getMessage();
        }
    }
}

$pageTitle = $isEdit ? 'Edit Artikel' : 'Tulis Artikel';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4">
    <a href="<?= e(url('admin/artikel.php')) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
</div>

<div class="card card-modern mx-auto shadow-sm" style="max-width: 800px;">
    <div class="card-body p-4">
        <h1 class="h4 fw-bold mb-4"><?= e($pageTitle) ?></h1>

        <?php if ($errors): ?>
            <div class="alert alert-danger"><?php foreach ($errors as $e): ?><div><?= e($e) ?></div><?php endforeach; ?></div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="mb-3">
                <label class="form-label fw-bold">Judul Artikel</label>
                <input type="text" class="form-control" name="title" value="<?= e($old['title']) ?>" required>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-bold">Kategori</label>
                    <input type="text" class="form-control" name="category" value="<?= e($old['category']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold">Status</label>
                    <select class="form-select" name="status">
                        <option value="draft" <?= $old['status'] === 'draft' ? 'selected' : '' ?>>Draft</option>
                        <option value="published" <?= $old['status'] === 'published' ? 'selected' : '' ?>>Published</option>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-bold">Gambar Sampul (Opsional)</label>
                <?php if ($old['cover_path']): ?>
                    <div class="mb-2"><img src="<?= e(url($old['cover_path'])) ?>" class="rounded" style="height: 100px;"></div>
                <?php endif; ?>
                <input type="file" class="form-control" name="cover" accept="image/jpeg, image/png, image/webp">
                <div class="form-text">Maksimal 2MB. Format: JPG, PNG, WEBP.</div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-bold">Isi Artikel</label>
                <textarea class="form-control" name="body" rows="8" required><?= e($old['body']) ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 fw-bold"><i class="bi bi-save me-2"></i> Simpan Artikel</button>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>