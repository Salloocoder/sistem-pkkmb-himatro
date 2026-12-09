<?php
// admin/sesi.php — sesi absensi milik satu kegiatan (izin: events.manage)
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';
require __DIR__ . '/../includes/absensi.php';

require_permission($pdo, 'events.manage');
$user = current_user();
$canRekap = has_any_permission($pdo, ['reports.view', 'attendance.correct']);

// ---------- Buka / tutup / hapus sesi (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedEvent = (int) post_str('event_id');
    $back = $postedEvent > 0 ? url('admin/sesi.php?event_id=' . $postedEvent) : url('admin/kegiatan.php');

    if (!csrf_valid(post_str('csrf_token'))) {
        flash_set('danger', 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.');
        redirect($back);
    }

    $sessionId = (int) post_str('session_id');
    $action    = post_str('action');
    if ($sessionId < 1 || !in_array($action, ['open', 'close', 'delete'], true)) {
        flash_set('danger', 'Permintaan tidak valid.');
        redirect($back);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT id, event_id, name, status FROM attendance_sessions WHERE id = ? FOR UPDATE');
        $stmt->execute([$sessionId]);
        $session = $stmt->fetch();
        if (!$session) {
            $pdo->rollBack();
            flash_set('danger', 'Sesi tidak ditemukan.');
            redirect($back);
        }
        $back = url('admin/sesi.php?event_id=' . (int) $session['event_id']);   // tujuan kembali dari data asli

        $audit = $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        if ($action === 'delete') {
            // Sesi yang sudah punya catatan absensi tidak boleh dihapus.
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM attendance_records WHERE session_id = ?');
            $stmt->execute([$sessionId]);
            $catatan = (int) $stmt->fetchColumn();
            if ($catatan > 0) {
                $pdo->rollBack();
                flash_set('warning', 'Sesi "' . $session['name'] . '" masih punya ' . $catatan
                    . ' catatan absensi, jadi tidak bisa dihapus. Tutup saja sesinya.');
                redirect($back);
            }
            $pdo->prepare('DELETE FROM attendance_sessions WHERE id = ?')->execute([$sessionId]);
            $audit->execute([$user['id'], 'session.delete', 'attendance_sessions', $sessionId,
                json_encode(['name' => $session['name'], 'status' => $session['status']]), null,
                $_SERVER['REMOTE_ADDR'] ?? null]);
            $message = 'Sesi "' . $session['name'] . '" dihapus.';
        } else {
            $newStatus = $action === 'open' ? 'open' : 'closed';
            if ($session['status'] === $newStatus) {
                $pdo->rollBack();
                flash_set('warning', 'Sesi itu sudah ' . ($newStatus === 'open' ? 'dibuka' : 'ditutup') . '.');
                redirect($back);
            }
            $pdo->prepare('UPDATE attendance_sessions SET status = ? WHERE id = ?')->execute([$newStatus, $sessionId]);
            $audit->execute([$user['id'], 'session.' . $action, 'attendance_sessions', $sessionId,
                json_encode(['status' => $session['status']]), json_encode(['status' => $newStatus]),
                $_SERVER['REMOTE_ADDR'] ?? null]);
            $message = 'Sesi "' . $session['name'] . '" ' . ($newStatus === 'open' ? 'dibuka.' : 'ditutup.');
        }

        $pdo->commit();
        flash_set('success', $message);
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($ex->getCode() === '23000') {
            flash_set('warning', 'Sesi baru saja mendapat catatan absensi, jadi tidak bisa dihapus.');
        } else {
            error_log($ex->getMessage());
            flash_set('danger', 'Terjadi kesalahan di server. Sesi belum diubah.');
        }
    }
    redirect($back);
}

// ---------- Tampilan ----------
$eventId = ctype_digit(get_str('event_id')) ? (int) get_str('event_id') : 0;
$stmt = $pdo->prepare('SELECT id, name, event_date, start_time, end_time, venue_text, status FROM events WHERE id = ?');
$stmt->execute([$eventId]);
$event = $stmt->fetch();
if (!$event) {
    http_response_code(404);
    exit('Kegiatan tidak ditemukan.');
}

$stmt = $pdo->prepare(
    'SELECT s.id, s.name, s.start_at, s.end_at, s.status, l.name AS lokasi, COUNT(r.id) AS catatan
     FROM attendance_sessions s
     JOIN locations l ON l.id = s.location_id
     LEFT JOIN attendance_records r ON r.session_id = s.id
     WHERE s.event_id = ?
     GROUP BY s.id
     ORDER BY s.start_at, s.id'
);
$stmt->execute([$eventId]);
$rows = $stmt->fetchAll();

// Keadaan sesi saat ini: gabungan status manual (open/closed) dan jendela waktunya.
$now   = new DateTimeImmutable('now');
$state = function (array $s) use ($now): array {
    if ($s['status'] === 'closed') {
        return ['Ditutup', 'secondary'];
    }
    if ($now < new DateTimeImmutable($s['start_at'])) {
        return ['Belum mulai', 'info'];
    }
    if ($now > new DateTimeImmutable($s['end_at'])) {
        return ['Waktu habis', 'warning'];
    }
    return ['Berlangsung', 'success'];
};

$flash     = flash_get();
$pageTitle = 'Sesi absensi';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-3">
    <a href="<?= e(url('admin/kegiatan.php')) ?>" class="small">&larr; Kelola kegiatan</a>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h1 class="h4 page-title mb-0">Sesi absensi</h1>
    <?php if ($event['status'] !== 'selesai'): ?>
        <a href="<?= e(url('admin/sesi_form.php?event_id=' . (int) $event['id'])) ?>" class="btn btn-primary btn-sm">Tambah sesi</a>
    <?php endif; ?>
</div>
<p class="mb-4">
    <span class="fw-semibold"><?= e($event['name']) ?></span><br>
    <span class="text-secondary small">
        <?= e(tanggal_id($event['event_date'])) ?>, <?= e(jam($event['start_time'])) ?>&ndash;<?= e(jam($event['end_time'])) ?>
        &middot; <?= e($event['venue_text']) ?> &middot; Status kegiatan: <?= e($event['status']) ?>
    </span>
</p>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
<?php endif; ?>
<?php if ($event['status'] === 'selesai'): ?>
    <div class="alert alert-secondary" role="alert">Kegiatan ini sudah selesai, jadi sesi baru tidak bisa ditambahkan.</div>
<?php endif; ?>

<div class="card content-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-uppercase">
                    <th>Sesi</th>
                    <th>Waktu</th>
                    <th>Lokasi</th>
                    <th>Keadaan</th>
                    <th>Catatan</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <?php
                [$label, $color] = $state($r);
                $start = new DateTimeImmutable($r['start_at']);
                $end   = new DateTimeImmutable($r['end_at']);
                $toggleAction = $r['status'] === 'open' ? 'close' : 'open';
                ?>
                <tr>
                    <td class="fw-semibold"><?= e($r['name']) ?></td>
                    <td>
                        <div><?= e($start->format('H:i')) ?>&ndash;<?= e($end->format('H:i')) ?></div>
                        <div class="small text-secondary"><?= e(tanggal_id($start->format('Y-m-d'), false)) ?></div>
                    </td>
                    <td><?= e($r['lokasi']) ?></td>
                    <td><span class="badge text-bg-<?= e($color) ?>"><?= e($label) ?></span></td>
                    <td><?= (int) $r['catatan'] ?></td>
                    <td class="text-end text-nowrap">
                        <form method="post" action="<?= e(url('admin/sesi.php')) ?>" class="d-inline">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="event_id" value="<?= (int) $event['id'] ?>">
                            <input type="hidden" name="session_id" value="<?= (int) $r['id'] ?>">
                            <input type="hidden" name="action" value="<?= e($toggleAction) ?>">
                            <button type="submit" class="btn btn-sm <?= $toggleAction === 'close' ? 'btn-outline-secondary' : 'btn-outline-success' ?>">
                                <?= $toggleAction === 'close' ? 'Tutup' : 'Buka' ?>
                            </button>
                        </form>
                        <?php if ($canRekap): ?>
                            <a class="btn btn-sm btn-primary"
                               href="<?= e(url('admin/rekap.php?session_id=' . (int) $r['id'])) ?>">Rekap</a>
                        <?php endif; ?>
                        <a class="btn btn-sm btn-outline-primary"
                           href="<?= e(url('admin/sesi_form.php?id=' . (int) $r['id'])) ?>">Ubah</a>
                        <form method="post" action="<?= e(url('admin/sesi.php')) ?>" class="d-inline"
                              onsubmit="return confirm('Hapus sesi <?= e(addslashes($r['name'])) ?>?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="event_id" value="<?= (int) $event['id'] ?>">
                            <input type="hidden" name="session_id" value="<?= (int) $r['id'] ?>">
                            <input type="hidden" name="action" value="delete">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="6" class="text-center text-secondary py-4">Belum ada sesi absensi untuk kegiatan ini.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
