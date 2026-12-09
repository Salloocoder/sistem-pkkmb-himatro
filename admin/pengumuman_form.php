<?php
// admin/pengumuman_form.php — Form Tambah/Edit Pengumuman
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';

require_role(['admin', 'panitia']);
$user = current_user();

$id = ctype_digit(get_str('id')) ? (int) get_str('id') : 0;
$isEdit = $id > 0;

$old = [
    'title' => '',
    'category' => 'Umum',
    'body' => '',
    'priority' => 'biasa',
    'status' => 'draft',
    'published_at' => date('Y-m-d\TH:i'),
];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM announcements WHERE id = ?');
    $stmt->execute([$id]);
    $data = $stmt->fetch();
    if (!$data) {
        http_response_code(404);
        exit('Pengumuman tidak ditemukan.');
    }
    $old = [
        'title' => $data['title'],
        'category' => $data['category'],
        'body' => $data['body'],
        'priority' => in_array($data['priority'], ['biasa', 'penting'], true)
            ? $data['priority']
            : 'biasa',
        'status' => $data['status'],
        'published_at' => $data['published_at'] ? date('Y-m-d\TH:i', strtotime($data['published_at'])) : '',
    ];
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid(post_str('csrf_token'))) {
        $errors[] = 'Sesi formulir tidak valid.';
    }

    $old['title'] = post_str('title');
    $old['category'] = post_str('category');
    $old['body'] = post_str('body');
    $old['priority'] = post_str('priority');
    $old['status'] = post_str('status');
    $old['published_at'] = post_str('published_at');

    if ($old['title'] === '') $errors[] = 'Judul wajib diisi.';
    if ($old['body'] === '') $errors[] = 'Isi pengumuman wajib diisi.';
    if (!in_array($old['priority'], ['biasa', 'penting'], true)) $errors[] = 'Prioritas tidak valid.';
    if (!in_array($old['status'], ['draft', 'published'], true)) $errors[] = 'Status tidak valid.';

    if (!$errors) {
        // Format tanggal untuk MySQL
        $publishedAt = $old['published_at'] ? str_replace('T', ' ', $old['published_at']) . ':00' : null;

        try {
            $pdo->beginTransaction();
            
            if ($isEdit) {
                // Update
                $pdo->prepare('UPDATE announcements SET title=?, category=?, body=?, priority=?, status=?, published_at=?, updated_at=NOW() WHERE id=?')
                    ->execute([$old['title'], $old['category'], $old['body'], $old['priority'], $old['status'], $publishedAt, $id]);
                $action = 'announcement.update';
            } else {
                // Insert
                $pdo->prepare('INSERT INTO announcements (title, category, body, priority, status, published_at, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())')
                    ->execute([$old['title'], $old['category'], $old['body'], $old['priority'], $old['status'], $publishedAt, $user['id']]);
                $id = $pdo->lastInsertId();
                $action = 'announcement.create';
            }

            // Audit Log
            $pdo->prepare('INSERT INTO audit_logs (user_id, action, table_name, record_id, new_values, ip_address) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$user['id'], $action, 'announcements', $id, json_encode($old), $_SERVER['REMOTE_ADDR'] ?? null]);

            $pdo->commit();
            flash_set('success', 'Pengumuman berhasil disimpan.');
            redirect(url('admin/pengumuman.php'));

        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            
            // TAMPILKAN ERROR ASLI UNTUK DEBUGGING
            error_log('Error Pengumuman: ' . $ex->getMessage()); 
            $errors[] = 'Terjadi kesalahan database: ' . $ex->getMessage();
        }
    }
}

$pageTitle = $isEdit ? 'Edit Pengumuman' : 'Buat Pengumuman';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4">
    <a href="<?= e(url('admin/pengumuman.php')) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
</div>

<div class="card card-modern mx-auto shadow-sm" style="max-width: 800px;">
    <div class="card-body p-4">
        <h1 class="h4 fw-bold mb-4"><?= e($pageTitle) ?></h1>

        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <?php foreach ($errors as $e): ?><div><?= e($e) ?></div><?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="mb-3">
                <label class="form-label fw-bold">Judul Pengumuman</label>
                <input type="text" class="form-control" name="title" value="<?= e($old['title']) ?>" required>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label class="form-label fw-bold">Kategori</label>
                    <input type="text" class="form-control" name="category" value="<?= e($old['category']) ?>" placeholder="Contoh: Akademik, Umum">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold">Status</label>
                    <select class="form-select" name="status">
                        <option value="draft" <?= $old['status'] === 'draft' ? 'selected' : '' ?>>Draft (Simpan Saja)</option>
                        <option value="published" <?= $old['status'] === 'published' ? 'selected' : '' ?>>Published (Tampilkan)</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold">Prioritas</label>
                    <select class="form-select" name="priority">
                        <option value="biasa" <?= $old['priority'] === 'biasa' ? 'selected' : '' ?>>Biasa</option>
                        <option value="penting" <?= $old['priority'] === 'penting' ? 'selected' : '' ?>>Penting</option>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-bold">Tanggal Publikasi</label>
                <input type="datetime-local" class="form-control" name="published_at" value="<?= e($old['published_at']) ?>">
                <div class="form-text">Kosongkan jika ingin langsung tampil saat status diubah ke Published.</div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-bold">Isi Pengumuman</label>
                <textarea class="form-control" name="body" rows="6" required><?= e($old['body']) ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 fw-bold"><i class="bi bi-save me-2"></i> Simpan Pengumuman</button>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>