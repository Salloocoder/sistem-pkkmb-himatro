<?php
// admin/artikel.php — Daftar Artikel/Informasi
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';

require_role(['admin', 'panitia']);
$user = current_user();

// Proses Hapus
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!csrf_valid(post_str('csrf_token'))) {
        flash_set('danger', 'Sesi formulir tidak valid.');
        redirect(url('admin/artikel.php'));
    }

    $id = (int) post_str('id');
    try {
        $stmt = $pdo->prepare('SELECT title, cover_path FROM articles WHERE id = ?');
        $stmt->execute([$id]);
        $article = $stmt->fetch();

        if ($article) {
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM articles WHERE id = ?')->execute([$id]);
            
            // Hapus file gambar jika ada
            if ($article['cover_path'] && file_exists(dirname(__DIR__) . '/' . $article['cover_path'])) {
                @unlink(dirname(__DIR__) . '/' . $article['cover_path']);
            }

            // Audit Log
            $pdo->prepare(
                'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([
                $user['id'], 'article.delete', 'articles', $id,
                json_encode(['title' => $article['title']]), $_SERVER['REMOTE_ADDR'] ?? null
            ]);
            $pdo->commit();
            flash_set('success', 'Artikel berhasil dihapus.');
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash_set('danger', 'Gagal menghapus artikel.');
    }
    redirect(url('admin/artikel.php'));
}

// Ambil data
$rows = $pdo->query(
    'SELECT a.*, u.full_name AS author 
     FROM articles a 
     LEFT JOIN users u ON u.id = a.created_by 
     ORDER BY a.created_at DESC'
)->fetchAll();

$flash = flash_get();
$pageTitle = 'Manajemen Artikel';
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="h4 fw-bold mb-0">Manajemen Artikel / Info</h1>
    <a href="<?= e(url('admin/artikel_form.php')) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Tulis Artikel</a>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
<?php endif; ?>

<div class="card card-modern border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-uppercase">
                    <th>Judul & Sampul</th>
                    <th>Kategori</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td>
                        <div class="d-flex align-items-center gap-3">
                            <?php if ($r['cover_path']): ?>
                                <img src="<?= e(url($r['cover_path'])) ?>" alt="Cover" class="rounded" style="width: 60px; height: 40px; object-fit: cover;">
                            <?php else: ?>
                                <div class="bg-secondary rounded d-flex align-items-center justify-content-center text-white" style="width: 60px; height: 40px;"><i class="bi bi-image"></i></div>
                            <?php endif; ?>
                            <div>
                                <div class="fw-bold"><?= e($r['title']) ?></div>
                                <div class="small text-secondary">Oleh: <?= e($r['author']) ?></div>
                            </div>
                        </div>
                    </td>
                    <td><span class="badge text-bg-secondary"><?= e($r['category'] ?: 'Umum') ?></span></td>
                    <td>
                        <?php if ($r['status'] === 'published'): ?>
                            <span class="badge text-bg-success">Terbit</span>
                        <?php else: ?>
                            <span class="badge text-bg-warning">Draft</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="<?= e(url('admin/artikel_form.php?id=' . $r['id'])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                        <form method="post" class="d-inline" onsubmit="return confirm('Hapus artikel ini?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= $r['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada artikel.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>