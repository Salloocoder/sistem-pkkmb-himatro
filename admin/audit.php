<?php
// admin/audit.php — Jejak Audit Sistem
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';

require_role(['admin']); // Hanya Admin yang bisa melihat log
$user = current_user();

// Ambil 100 log terakhir beserta nama user-nya
$logs = $pdo->query(
    'SELECT a.id, a.action, a.table_name, a.record_id, a.old_values, a.new_values, a.reason, a.ip_address, a.created_at, u.full_name
     FROM audit_logs a
     LEFT JOIN users u ON u.id = a.user_id
     ORDER BY a.id DESC
     LIMIT 100'
)->fetchAll();

$pageTitle = 'Audit Log';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4">
    <a href="<?= e(role_home($user['role'])) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
        <i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard
    </a>
</div>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 fw-bold mb-0">Jejak Audit</h1>
    <span class="text-secondary small">Menampilkan 100 aktivitas terakhir</span>
</div>

<div class="card card-modern border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-uppercase">
                    <th>Waktu</th>
                    <th>Pengguna</th>
                    <th>Aksi</th>
                    <th>Data Lama</th>
                    <th>Data Baru</th>
                    <th>IP Address</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($logs as $log): ?>
                <tr>
                    <td class="small" style="width: 120px;"><?= e(tanggal_id(substr($log['created_at'],0,10), false)) ?><br><?= e(substr($log['created_at'],11,5)) ?></td>
                    <td>
                        <div class="fw-semibold"><?= e($log['full_name'] ?? 'Sistem') ?></div>
                        <div class="small text-secondary"><?= e($log['ip_address']) ?></div>
                    </td>
                    <td>
                        <span class="badge text-bg-primary"><?= e($log['action']) ?></span>
                        <div class="small text-secondary mt-1">Tabel: <?= e($log['table_name']) ?> (ID: <?= e($log['record_id']) ?>)</div>
                    </td>
                    <td class="small text-muted" style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                        <?= $log['old_values'] ? e($log['old_values']) : '-' ?>
                    </td>
                    <td class="small text-success" style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                        <?= $log['new_values'] ? e($log['new_values']) : '-' ?>
                    </td>
                    <td class="small text-secondary"><?= e($log['reason'] ?? '-') ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$logs): ?>
                <tr><td colspan="6" class="text-center text-secondary py-4">Belum ada aktivitas yang tercatat.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>