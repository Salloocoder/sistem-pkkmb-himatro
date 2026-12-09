<?php
// admin/panitia.php — daftar akun panitia dan izinnya (hanya Admin)
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';

require_role(['admin']);
$admin = current_user();

// ---------- Aktifkan / nonaktifkan akun (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = url('admin/panitia.php');

    if (!csrf_valid(post_str('csrf_token'))) {
        flash_set('danger', 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.');
        redirect($back);
    }

    $targets = ['activate' => 1, 'deactivate' => 0];
    $id      = (int) post_str('user_id');
    $action  = post_str('action');

    if ($id < 1 || !isset($targets[$action])) {
        flash_set('danger', 'Permintaan tidak valid.');
        redirect($back);
    }
    $newActive = $targets[$action];

    try {
        $pdo->beginTransaction();

        // Hanya akun berperan panitia yang boleh diubah lewat halaman ini.
        $stmt = $pdo->prepare("SELECT is_active FROM users WHERE id = ? AND role = 'panitia' FOR UPDATE");
        $stmt->execute([$id]);
        $oldActive = $stmt->fetchColumn();

        if ($oldActive === false) {
            $pdo->rollBack();
            flash_set('danger', 'Akun panitia tidak ditemukan.');
            redirect($back);
        }
        if ((int) $oldActive === $newActive) {
            $pdo->rollBack();
            flash_set('warning', 'Status akun itu sudah ' . ($newActive ? 'aktif' : 'nonaktif') . '.');
            redirect($back);
        }

        $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$newActive, $id]);
        $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $admin['id'],
            'panitia.' . $action,
            'users',
            $id,
            json_encode(['is_active' => (int) $oldActive]),
            json_encode(['is_active' => $newActive]),
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);

        $pdo->commit();
        flash_set('success', 'Akun panitia ' . ($newActive ? 'diaktifkan.' : 'dinonaktifkan.'));
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($ex->getMessage());
        flash_set('danger', 'Terjadi kesalahan di server. Akun belum diubah.');
    }
    redirect($back);
}

// ---------- Daftar panitia beserta izinnya ----------
$permLabels = array_column(
    $pdo->query('SELECT code, description FROM permissions')->fetchAll(),
    'description',
    'code'
);

$rows = $pdo->query(
    "SELECT u.id, u.full_name, u.email, u.is_active,
            GROUP_CONCAT(p.code ORDER BY p.code SEPARATOR ',') AS perms
     FROM users u
     LEFT JOIN user_permissions up ON up.user_id = u.id
     LEFT JOIN permissions p ON p.id = up.permission_id
     WHERE u.role = 'panitia'
     GROUP BY u.id
     ORDER BY u.full_name"
)->fetchAll();

$flash     = flash_get();
$pageTitle = 'Kelola panitia';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4">
    <a href="<?= e(role_home($admin['role'])) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
        <i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard
    </a>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="h4 page-title mb-0">Kelola panitia</h1>
    <a href="<?= e(url('admin/panitia_form.php')) ?>" class="btn btn-primary btn-sm">Tambah panitia</a>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
<?php endif; ?>

<div class="card content-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-uppercase">
                    <th>Nama</th>
                    <th>Izin</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <?php $codes = $r['perms'] !== null ? explode(',', $r['perms']) : []; ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e($r['full_name']) ?></div>
                        <div class="small text-secondary"><?= e($r['email']) ?></div>
                    </td>
                    <td>
                        <?php if (!$codes): ?>
                            <span class="text-secondary small">Belum ada izin</span>
                        <?php endif; ?>
                        <?php foreach ($codes as $code): ?>
                            <span class="badge text-bg-light border fw-normal"><?= e($permLabels[$code] ?? $code) ?></span>
                        <?php endforeach; ?>
                    </td>
                    <td>
                        <?php if ($r['is_active']): ?>
                            <span class="badge text-bg-success">Aktif</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">Nonaktif</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-primary"
                           href="<?= e(url('admin/panitia_form.php?id=' . (int) $r['id'])) ?>">Ubah</a>
                        <form method="post" action="<?= e(url('admin/panitia.php')) ?>" class="d-inline"
                              <?= $r['is_active'] ? 'onsubmit="return confirm(\'Nonaktifkan akun ' . e($r['full_name']) . '?\');"' : '' ?>>
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="user_id" value="<?= (int) $r['id'] ?>">
                            <input type="hidden" name="action" value="<?= $r['is_active'] ? 'deactivate' : 'activate' ?>">
                            <button type="submit" class="btn btn-sm <?= $r['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                <?= $r['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada akun panitia.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
