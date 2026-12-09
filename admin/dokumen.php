<?php
// admin/dokumen.php — Daftar Dokumen
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';

require_role(['admin', 'panitia']);
$user = current_user();

// Proses Hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!csrf_valid(post_str('csrf_token'))) {
        flash_set('danger', 'Sesi formulir tidak valid.');
        redirect(url('admin/dokumen.php'));
    }

    $id = (int) post_str('id');
    try {
        $stmt = $pdo->prepare('SELECT title, file_path FROM documents WHERE id = ?');
        $stmt->execute([$id]);
        $doc = $stmt->fetch();

        if ($doc) {
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM documents WHERE id = ?')->execute([$id]);
            
            // Hapus file fisik
            if ($doc['file_path'] && file_exists(dirname(__DIR__) . '/' . $doc['file_path'])) {
                @unlink(dirname(__DIR__) . '/' . $doc['file_path']);
            }

            // Audit Log
            $pdo->prepare(
                'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([
                $user['id'], 'document.delete', 'documents', $id,
                json_encode(['title' => $doc['title']]), $_SERVER['REMOTE_ADDR'] ?? null
            ]);
            $pdo->commit();
            flash_set('success', 'Dokumen berhasil dihapus.');
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash_set('danger', 'Gagal menghapus dokumen.');
    }
    redirect(url('admin/dokumen.php'));
}

// Ambil data
$rows = $pdo->query(
    'SELECT d.*, u.full_name AS author 
     FROM documents d 
     LEFT JOIN users u ON u.id = d.uploaded_by 
     ORDER BY d.created_at DESC'
)->fetchAll();

$flash = flash_get();
$pageTitle = 'Manajemen Dokumen';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="h4 fw-bold mb-0">Manajemen Dokumen</h1>
    <a href="<?= e(url('admin/dokumen_form.php')) ?>" class="btn btn-primary btn-sm"><i class="bi bi-upload"></i> Unggah Dokumen</a>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>

<div class="card card-modern border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-uppercase">
                    <th>Nama Dokumen</th>
                    <th>Kategori</th>
                    <th>Hak Akses</th>
                    <th>Tanggal Unggah</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-3">
                            <div class="bg-light rounded p-2 text-primary"><i class="bi bi-file-earmark-text fs-4"></i></div>
                            <div>
                                <div class="fw-bold"><?= e($r['title']) ?></div>
                                <div class="small text-secondary"><?= e($r['file_name']) ?></div>
                            </div>
                        </div>
                    </td>
                    <td><span class="badge text-bg-secondary"><?= e($r['category'] ?: 'Umum') ?></span></td>
                    <td>
                        <?php if ($r['access'] === 'public'): ?>
                            <span class="badge text-bg-success"><i class="bi bi-globe"></i> Publik</span>
                        <?php else: ?>
                            <span class="badge text-bg-warning"><i class="bi bi-person-lock"></i> Peserta</span>
                        <?php endif; ?>
                    </td>
                    <td class="small"><?= e(tanggal_id(substr($r['created_at'],0,10), false)) ?></td>
                    <td class="text-end text-nowrap">
                        <a href="<?= e(url($r['file_path'])) ?>" target="_blank" class="btn btn-sm btn-outline-success" title="Unduh"><i class="bi bi-download"></i></a>
                        <a href="<?= e(url('admin/dokumen_form.php?id=' . $r['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
                        <form method="post" class="d-inline" onsubmit="return confirm('Hapus dokumen ini?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= $r['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada dokumen.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>