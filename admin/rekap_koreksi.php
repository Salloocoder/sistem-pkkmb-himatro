<?php
// admin/rekap_koreksi.php — koreksi status absensi seorang peserta pada satu sesi (izin: attendance.correct)
// Berlaku untuk peserta yang sudah punya catatan maupun yang belum. Alasan wajib dan dicatat di audit_logs.
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';
require __DIR__ . '/../includes/absensi.php';

require_permission($pdo, 'attendance.correct');
$user = current_user();

$sessionId     = ctype_digit(get_str('session_id')) ? (int) get_str('session_id') : 0;
$participantId = ctype_digit(get_str('participant_id')) ? (int) get_str('participant_id') : 0;

$stmt = $pdo->prepare(
    'SELECT s.id, s.name, s.start_at, s.end_at, e.name AS event_name
     FROM attendance_sessions s JOIN events e ON e.id = s.event_id WHERE s.id = ?'
);
$stmt->execute([$sessionId]);
$session = $stmt->fetch();
if (!$session) {
    http_response_code(404);
    exit('Sesi tidak ditemukan.');
}

$stmt = $pdo->prepare(
    'SELECT p.id, p.nim, p.registration_status, u.full_name, sp.code AS prodi_code
     FROM participants p
     JOIN users u ON u.id = p.user_id
     JOIN study_programs sp ON sp.id = p.study_program_id
     WHERE p.id = ?'
);
$stmt->execute([$participantId]);
$participant = $stmt->fetch();
if (!$participant) {
    http_response_code(404);
    exit('Peserta tidak ditemukan.');
}

$stmt = $pdo->prepare(
    'SELECT id, status, checked_in_at, distance_m, accuracy_m, photo_path, note
     FROM attendance_records WHERE session_id = ? AND participant_id = ?'
);
$stmt->execute([$sessionId, $participantId]);
$record = $stmt->fetch();

$statuses = ['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'izin' => 'Izin', 'tidak_hadir' => 'Tidak hadir'];
$back     = url('admin/rekap.php?session_id=' . $sessionId);

$errors = [];
$old    = ['status' => $record['status'] ?? '', 'reason' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_valid(post_str('csrf_token'))) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    }

    $old = ['status' => post_str('status'), 'reason' => post_str('reason')];

    if (!isset($statuses[$old['status']])) {
        $errors[] = 'Pilih status yang baru.';
    }
    if ($old['reason'] === '') {
        $errors[] = 'Alasan koreksi wajib diisi.';
    } elseif (mb_strlen($old['reason']) < 5) {
        $errors[] = 'Alasan terlalu singkat (minimal 5 karakter).';
    } elseif (mb_strlen($old['reason']) > 240) {
        $errors[] = 'Alasan maksimal 240 karakter.';
    }
    if ($record && $old['status'] === $record['status']) {
        $errors[] = 'Status tidak berubah. Pilih status yang berbeda dari status sekarang.';
    }

    if (!$errors) {
        $note = 'Koreksi: ' . $old['reason'];

        try {
            $pdo->beginTransaction();

            // Baca ulang dengan kunci, supaya yang tercatat sebagai "status lama" tidak basi
            // kalau ada orang lain yang mengoreksi atau peserta baru saja absen.
            $stmt = $pdo->prepare('SELECT id, status, note FROM attendance_records WHERE session_id = ? AND participant_id = ? FOR UPDATE');
            $stmt->execute([$sessionId, $participantId]);
            $current = $stmt->fetch();

            if ($current && $current['status'] === $old['status']) {
                // Sudah berstatus sama (misalnya baru dikoreksi orang lain): tidak ada yang perlu diubah.
                $pdo->rollBack();
                $errors[] = 'Status tidak berubah. Muat ulang halaman untuk melihat status terbaru.';
            } else {
                if ($current) {
                    $pdo->prepare('UPDATE attendance_records SET status = ?, note = ? WHERE id = ?')
                        ->execute([$old['status'], $note, $current['id']]);
                    $recordId = (int) $current['id'];
                    $before   = ['status' => $current['status'], 'note' => $current['note']];
                } else {
                    $pdo->prepare('INSERT INTO attendance_records (session_id, participant_id, status, note) VALUES (?, ?, ?, ?)')
                        ->execute([$sessionId, $participantId, $old['status'], $note]);
                    $recordId = (int) $pdo->lastInsertId();
                    $before   = null;
                }

                $pdo->prepare(
                    'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, reason, ip_address)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $user['id'], 'attendance.correct', 'attendance_records', $recordId,
                    $before === null ? null : json_encode($before),
                    json_encode(['status' => $old['status'], 'note' => $note, 'participant_id' => $participantId, 'session_id' => $sessionId]),
                    $old['reason'],
                    $_SERVER['REMOTE_ADDR'] ?? null,
                ]);

                $pdo->commit();
                flash_set('success', 'Status ' . $participant['full_name'] . ' dikoreksi menjadi ' . $statuses[$old['status']] . '.');
                redirect($back);
            }

        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($ex->getCode() === '23000') {
                $errors[] = 'Peserta ini baru saja mendapat catatan. Muat ulang halaman, lalu coba lagi.';
            } else {
                error_log($ex->getMessage());
                $errors[] = 'Terjadi kesalahan di server. Koreksi belum disimpan.';
            }
        }
    }
}

$start = new DateTimeImmutable($session['start_at']);
$end   = new DateTimeImmutable($session['end_at']);
$pageTitle = 'Koreksi absensi';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-3">
    <a href="<?= e($back) ?>" class="small">&larr; Rekap sesi</a>
</div>

<div class="card form-card mx-auto shadow-sm">
    <div class="card-body p-4">
        <h1 class="h4 page-title mb-3">Koreksi absensi</h1>

        <dl class="row small mb-3">
            <dt class="col-sm-3">Peserta</dt>
            <dd class="col-sm-9"><?= e($participant['full_name']) ?> (<?= e($participant['nim']) ?> &middot; <?= e($participant['prodi_code']) ?>)</dd>
            <dt class="col-sm-3">Sesi</dt>
            <dd class="col-sm-9">
                <?= e($session['name']) ?> &middot; <?= e($session['event_name']) ?><br>
                <?= e(tanggal_id($start->format('Y-m-d'))) ?>, <?= e($start->format('H:i')) ?>&ndash;<?= e($end->format('H:i')) ?>
            </dd>
            <dt class="col-sm-3">Sekarang</dt>
            <dd class="col-sm-9">
                <?php if ($record): ?>
                    <strong><?= e($statuses[$record['status']] ?? $record['status']) ?></strong>
                    <?php if ($record['distance_m'] !== null): ?>
                        &middot; jarak <?= e(rtrim(rtrim($record['distance_m'], '0'), '.')) ?> m,
                        akurasi &plusmn;<?= e(rtrim(rtrim($record['accuracy_m'], '0'), '.')) ?> m
                    <?php endif; ?>
                    <?php if ($record['note']): ?><br><?= e($record['note']) ?><?php endif; ?>
                    <?php if ($record['photo_path']): ?>
                        <br><a href="<?= e(url('admin/foto.php?id=' . (int) $record['id'])) ?>" target="_blank" rel="noopener">Lihat foto</a>
                    <?php endif; ?>
                <?php else: ?>
                    <strong>Belum ada catatan</strong>
                <?php endif; ?>
            </dd>
        </dl>

        <?php if ($errors): ?>
            <div class="alert alert-danger" role="alert">
                <p class="mb-1 fw-semibold">Koreksi belum bisa disimpan:</p>
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('admin/rekap_koreksi.php?session_id=' . $sessionId . '&participant_id=' . $participantId)) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="mb-3">
                <label for="status" class="form-label">Status baru</label>
                <select class="form-select" id="status" name="status" required>
                    <option value="">Pilih status</option>
                    <?php foreach ($statuses as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $old['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-4">
                <label for="reason" class="form-label">Alasan koreksi</label>
                <textarea class="form-control" id="reason" name="reason" rows="3" maxlength="240" required
                          placeholder="Contoh: Peserta sakit, surat dokter diterima panitia"><?= e($old['reason']) ?></textarea>
                <div class="form-text">Alasan tersimpan di catatan absensi dan di jejak audit.</div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-fill">Simpan koreksi</button>
                <a href="<?= e($back) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
