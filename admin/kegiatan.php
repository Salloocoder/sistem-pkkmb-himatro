<?php
// admin/kegiatan.php — daftar kegiatan (izin: events.manage)
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';

require_permission($pdo, 'events.manage');
$user = current_user();

$statusLabels = [
    'draft'   => ['Draft', 'secondary'],
    'aktif'   => ['Aktif', 'success'],
    'selesai' => ['Selesai', 'dark'],
];

// ---------- Hapus kegiatan (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = url('admin/kegiatan.php');

    if (!csrf_valid(post_str('csrf_token'))) {
        flash_set('danger', 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.');
        redirect($back);
    }
    $id = (int) post_str('event_id');
    if ($id < 1) {
        flash_set('danger', 'Permintaan tidak valid.');
        redirect($back);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT id, name, event_date, status FROM events WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $event = $stmt->fetch();
        if (!$event) {
            $pdo->rollBack();
            flash_set('danger', 'Kegiatan tidak ditemukan.');
            redirect($back);
        }

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM attendance_sessions WHERE event_id = ?');
        $stmt->execute([$id]);
        $jumlahSesi = (int) $stmt->fetchColumn();
        if ($jumlahSesi > 0) {
            $pdo->rollBack();
            flash_set('warning', 'Kegiatan "' . $event['name'] . '" masih punya ' . $jumlahSesi
                . ' sesi absensi, jadi tidak bisa dihapus. Hapus sesinya dulu, atau ubah statusnya menjadi Selesai.');
            redirect($back);
        }

        $pdo->prepare('DELETE FROM events WHERE id = ?')->execute([$id]);
        $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $user['id'], 'event.delete', 'events', $id,
            json_encode(['name' => $event['name'], 'event_date' => $event['event_date'], 'status' => $event['status']]),
            null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);

        $pdo->commit();
        flash_set('success', 'Kegiatan "' . $event['name'] . '" dihapus.');
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($ex->getCode() === '23000') {
            flash_set('warning', 'Kegiatan baru saja mendapat sesi absensi, jadi tidak bisa dihapus.');
        } else {
            error_log($ex->getMessage());
            flash_set('danger', 'Terjadi kesalahan di server. Kegiatan belum dihapus.');
        }
    }
    redirect($back);
}

// ---------- Daftar ----------
$rows = $pdo->query(
    'SELECT e.id, e.name, e.event_date, e.start_time, e.end_time, e.venue_text, e.status, COUNT(s.id) AS sesi
     FROM events e
     LEFT JOIN attendance_sessions s ON s.event_id = e.id
     GROUP BY e.id
     ORDER BY e.event_date DESC, e.start_time DESC, e.id DESC'
)->fetchAll();

$flash     = flash_get();
$pageTitle = 'Kelola kegiatan';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4">
    <a href="<?= e(role_home($user['role'])) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
        <i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard
    </a>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="h4 page-title mb-0">Kelola kegiatan</h1>
    <a href="<?= e(url('admin/kegiatan_form.php')) ?>" class="btn btn-primary btn-sm">Tambah kegiatan</a>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
<?php endif; ?>

<div class="card content-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-uppercase">
                    <th>Kegiatan</th>
                    <th>Waktu</th>
                    <th>Status</th>
                    <th>Sesi</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <?php [$label, $color] = $statusLabels[$r['status']] ?? ['?', 'secondary']; ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e($r['name']) ?></div>
                        <div class="small text-secondary"><?= e($r['venue_text']) ?></div>
                    </td>
                    <td>
                        <div><?= e(tanggal_id($r['event_date'])) ?></div>
                        <div class="small text-secondary"><?= e(jam($r['start_time'])) ?>&ndash;<?= e(jam($r['end_time'])) ?></div>
                    </td>
                    <td><span class="badge text-bg-<?= e($color) ?>"><?= e($label) ?></span></td>
                    <td><?= (int) $r['sesi'] ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-primary"
                           href="<?= e(url('admin/sesi.php?event_id=' . (int) $r['id'])) ?>">Sesi absensi</a>
                        <a class="btn btn-sm btn-outline-primary"
                           href="<?= e(url('admin/kegiatan_form.php?id=' . (int) $r['id'])) ?>">Ubah</a>
                        <form method="post" action="<?= e(url('admin/kegiatan.php')) ?>" class="d-inline"
                              onsubmit="return confirm('Hapus kegiatan <?= e(addslashes($r['name'])) ?>?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="event_id" value="<?= (int) $r['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada kegiatan. Tambahkan kegiatan pertama.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
