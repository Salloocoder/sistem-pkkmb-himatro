<?php
// admin/dokumen_form.php — Form Upload/Edit Dokumen
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';

require_role(['admin', 'panitia']);
$user = current_user();

$id = ctype_digit(get_str('id')) ? (int) get_str('id') : 0;
$isEdit = $id > 0;

$old = ['title' => '', 'category' => 'Umum', 'access' => 'peserta', 'file_path' => '', 'file_name' => ''];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM documents WHERE id = ?');
    $stmt->execute([$id]);
    $data = $stmt->fetch();
    if (!$data) { http_response_code(404); exit('Dokumen tidak ditemukan.'); }
    $old = $data;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid(post_str('csrf_token'))) $errors[] = 'Sesi formulir tidak valid.';

    $old['title'] = post_str('title');
    $old['category'] = post_str('category');
    $old['access'] = post_str('access');

    if ($old['title'] === '') $errors[] = 'Judul dokumen wajib diisi.';

    $newFilePath = $old['file_path'];
    $newFileName = $old['file_name'];

    // Proses Upload File
    if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['file'];
        $allowed = [
            'application/pdf', 
            'application/msword', 
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 
            'application/zip',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        ];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);
        
        if (!in_array($mime, $allowed)) {
            $errors[] = 'Format file harus PDF, DOCX, XLSX, atau ZIP.';
        } elseif ($file['size'] > 5 * 1024 * 1024) { // Max 5MB
            $errors[] = 'Ukuran file maksimal 5MB.';
        } else {
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'doc_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $uploadDir = dirname(__DIR__) . '/uploads/dokumen/';
            
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0775, true);
            
            if (move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
                // Hapus file lama jika edit
                if ($isEdit && $old['file_path'] && file_exists(dirname(__DIR__) . '/' . $old['file_path'])) {
                    @unlink(dirname(__DIR__) . '/' . $old['file_path']);
                }
                $newFilePath = 'uploads/dokumen/' . $filename;
                $newFileName = $file['name'];
            } else {
                $errors[] = 'Gagal mengunggah file.';
            }
        }
    } elseif (!$isEdit) {
        $errors[] = 'File dokumen wajib diunggah.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            
            if ($isEdit) {
                $pdo->prepare('UPDATE documents SET title=?, category=?, access=?, file_path=?, file_name=?, updated_at=NOW() WHERE id=?')
                    ->execute([$old['title'], $old['category'], $old['access'], $newFilePath, $newFileName, $id]);
                $action = 'document.update';
            } else {
                $pdo->prepare('INSERT INTO documents (title, category, access, file_path, file_name, uploaded_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())')
                    ->execute([$old['title'], $old['category'], $old['access'], $newFilePath, $newFileName, $user['id']]);
                $id = $pdo->lastInsertId();
                $action = 'document.create';
            }

            $pdo->prepare('INSERT INTO audit_logs (user_id, action, table_name, record_id, new_values, ip_address) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$user['id'], $action, 'documents', $id, json_encode($old), $_SERVER['REMOTE_ADDR'] ?? null]);

            $pdo->commit();
            flash_set('success', 'Dokumen berhasil disimpan.');
            redirect(url('admin/dokumen.php'));
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Kesalahan DB: ' . $ex->getMessage();
        }
    }
}

$pageTitle = $isEdit ? 'Edit Dokumen' : 'Unggah Dokumen';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4">
    <a href="<?= e(url('admin/dokumen.php')) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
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
                <label class="form-label fw-bold">Judul Dokumen</label>
                <input type="text" class="form-control" name="title" value="<?= e($old['title']) ?>" required>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-bold">Kategori</label>
                    <input type="text" class="form-control" name="category" value="<?= e($old['category']) ?>" placeholder="Contoh: Panduan, Tata Tertib">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-bold">Hak Akses</label>
                    <select class="form-select" name="access">
                        <option value="public" <?= $old['access'] === 'public' ? 'selected' : '' ?>>Publik (Bisa diakses siapa saja)</option>
                        <option value="peserta" <?= $old['access'] === 'peserta' ? 'selected' : '' ?>>Peserta (Harus login)</option>
                    </select>
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-bold">File Dokumen (PDF, DOCX, XLSX, ZIP)</label>
                <?php if ($isEdit && $old['file_path']): ?>
                    <div class="mb-2 text-success small"><i class="bi bi-file-earmark-check"></i> File saat ini: <?= e($old['file_name']) ?></div>
                <?php endif; ?>
                <input type="file" class="form-control" name="file" accept=".pdf, .doc, .docx, .zip, .xls, .xlsx" <?= $isEdit ? '' : 'required' ?>>
                <div class="form-text">Maksimal 5MB.</div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 fw-bold"><i class="bi bi-save me-2"></i> Simpan Dokumen</button>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>