<?php
// admin/sesi_form.php — tambah atau ubah sesi absensi (izin: events.manage)
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';

require_permission($pdo, 'events.manage');
$user = current_user();

$id     = ctype_digit(get_str('id')) ? (int) get_str('id') : 0;
$isEdit = $id > 0;

$session = null;
if ($isEdit) {
    $stmt = $pdo->prepare('SELECT id, event_id, location_id, name, start_at, end_at, status FROM attendance_sessions WHERE id = ?');
    $stmt->execute([$id]);
    $session = $stmt->fetch();
    if (!$session) {
        http_response_code(404);
        exit('Sesi tidak ditemukan.');
    }
    $eventId = (int) $session['event_id'];
} else {
    $eventId = ctype_digit(get_str('event_id')) ? (int) get_str('event_id') : 0;
}

$stmt = $pdo->prepare('SELECT id, name, event_date, start_time, end_time, status FROM events WHERE id = ?');
$stmt->execute([$eventId]);
$event = $stmt->fetch();
if (!$event) {
    http_response_code(404);
    exit('Kegiatan tidak ditemukan.');
}

$locations   = $pdo->query('SELECT id, name, radius_m FROM locations ORDER BY name')->fetchAll();
$locationIds = array_map('intval', array_column($locations, 'id'));
$tolerance   = (int) ($pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'late_tolerance_minutes'")->fetchColumn() ?: 15);

// Banyak catatan absensi yang sudah masuk ke sesi ini (hanya relevan saat mengubah).
$jumlahCatatan = 0;
if ($isEdit) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM attendance_records WHERE session_id = ?');
    $stmt->execute([$id]);
    $jumlahCatatan = (int) $stmt->fetchColumn();
}

$errors = [];
if ($isEdit) {
    $old = [
        'name'        => $session['name'],
        'location_id' => (string) $session['location_id'],
        'start_at'    => (new DateTimeImmutable($session['start_at']))->format('Y-m-d\TH:i'),
        'end_at'      => (new DateTimeImmutable($session['end_at']))->format('Y-m-d\TH:i'),
        'status'      => $session['status'],
    ];
} else {
    // Isian awal mengikuti tanggal dan jam kegiatan.
    $old = [
        'name'        => '',
        'location_id' => '',
        'start_at'    => $event['event_date'] . 'T' . jam($event['start_time']),
        'end_at'      => $event['event_date'] . 'T' . jam($event['end_time']),
        'status'      => 'open',
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_valid(post_str('csrf_token'))) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    }

    $old = [
        'name'        => post_str('name'),
        'location_id' => post_str('location_id'),
        'start_at'    => post_str('start_at'),
        'end_at'      => post_str('end_at'),
        'status'      => post_str('status'),
    ];

    if (!$isEdit && $event['status'] === 'selesai') {
        $errors[] = 'Kegiatan sudah selesai, sesi baru tidak bisa ditambahkan.';
    }

    // Nama: wajib, dan tidak kembar di dalam satu kegiatan.
    if ($old['name'] === '') {
        $errors[] = 'Nama sesi wajib diisi.';
    } elseif (mb_strlen($old['name']) > 100) {
        $errors[] = 'Nama sesi maksimal 100 karakter.';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM attendance_sessions WHERE event_id = ? AND name = ? AND id <> ?');
        $stmt->execute([$eventId, $old['name'], $id]);
        if ($stmt->fetch()) {
            $errors[] = 'Nama sesi ini sudah dipakai di kegiatan yang sama.';
        }
    }

    // Lokasi: harus ada di database. Setelah ada catatan absensi, lokasi dikunci
    // karena jarak pada catatan lama dihitung terhadap lokasi yang lama.
    if (!ctype_digit($old['location_id']) || !in_array((int) $old['location_id'], $locationIds, true)) {
        $errors[] = 'Pilih lokasi absensi.';
    } elseif ($isEdit && $jumlahCatatan > 0 && (int) $old['location_id'] !== (int) $session['location_id']) {
        $errors[] = 'Lokasi tidak bisa diganti karena sesi sudah punya ' . $jumlahCatatan . ' catatan absensi.';
    }

    // Waktu: sah, mulai lebih awal dari selesai, dan keduanya di tanggal kegiatan.
    $start = parse_datetime_input($old['start_at']);
    $end   = parse_datetime_input($old['end_at']);
    if (!$start) {
        $errors[] = 'Waktu mulai tidak valid.';
    }
    if (!$end) {
        $errors[] = 'Waktu selesai tidak valid.';
    }
    if ($start && $end) {
        if ($end <= $start) {
            $errors[] = 'Waktu selesai harus lebih akhir dari waktu mulai.';
        }
        if ($start->format('Y-m-d') !== $event['event_date'] || $end->format('Y-m-d') !== $event['event_date']) {
            $errors[] = 'Sesi harus berada di tanggal kegiatan (' . tanggal_id($event['event_date'], false) . ').';
        }
    }

    if (!in_array($old['status'], ['open', 'closed'], true)) {
        $errors[] = 'Pilih status sesi.';
    }

    if (!$errors) {
        $row = [
            'location_id' => (int) $old['location_id'],
            'name'        => $old['name'],
            'start_at'    => $start->format('Y-m-d H:i:s'),
            'end_at'      => $end->format('Y-m-d H:i:s'),
            'status'      => $old['status'],
        ];

        try {
            $pdo->beginTransaction();

            if ($isEdit) {
                $before = [
                    'location_id' => (int) $session['location_id'], 'name' => $session['name'],
                    'start_at' => $session['start_at'], 'end_at' => $session['end_at'], 'status' => $session['status'],
                ];
                $pdo->prepare(
                    'UPDATE attendance_sessions SET location_id = ?, name = ?, start_at = ?, end_at = ?, status = ? WHERE id = ?'
                )->execute([...array_values($row), $id]);
                $sessionId = $id;
            } else {
                $before = null;
                $pdo->prepare(
                    'INSERT INTO attendance_sessions (event_id, location_id, name, start_at, end_at, status)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([$eventId, ...array_values($row)]);
                $sessionId = (int) $pdo->lastInsertId();
            }

            $pdo->prepare(
                'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $user['id'],
                $isEdit ? 'session.update' : 'session.create',
                'attendance_sessions',
                $sessionId,
                $before === null ? null : json_encode($before),
                json_encode($row),
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);

            $pdo->commit();
            flash_set('success', $isEdit ? 'Sesi diperbarui.' : 'Sesi ditambahkan.');
            redirect(url('admin/sesi.php?event_id=' . $eventId));

        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($ex->getMessage());
            $errors[] = 'Terjadi kesalahan di server. Data belum disimpan.';
        }
    }
}

$pageTitle = $isEdit ? 'Ubah sesi' : 'Tambah sesi';
$action    = url('admin/sesi_form.php?' . ($isEdit ? 'id=' . $id : 'event_id=' . $eventId));
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-3">
    <a href="<?= e(url('admin/sesi.php?event_id=' . $eventId)) ?>" class="btn-back">
        <i class="bi bi-arrow-left"></i><span>Sesi absensi</span>
    </a>
</div>

<div class="card form-card mx-auto shadow-sm">
    <div class="card-body p-4">
        <h1 class="h4 page-title mb-2"><?= e($pageTitle) ?></h1>
        <p class="text-secondary small mb-4">
            <?= e($event['name']) ?> &middot; <?= e(tanggal_id($event['event_date'])) ?>
        </p>

        <?php if (!$locations): ?>
            <div class="alert alert-warning" role="alert">
                Belum ada lokasi absensi. <a href="<?= e(url('admin/lokasi_form.php')) ?>">Tambahkan lokasi</a> dulu.
            </div>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="alert alert-danger" role="alert">
                <p class="mb-1 fw-semibold">Data belum bisa disimpan:</p>
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e($action) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="mb-3">
                <label for="name" class="form-label">Nama sesi</label>
                <input type="text" class="form-control" id="name" name="name"
                       value="<?= e($old['name']) ?>" maxlength="100" required
                       placeholder="Contoh: Sesi Pagi">
            </div>

            <div class="mb-3">
                <label for="location_id" class="form-label">Lokasi absensi</label>
                <select class="form-select" id="location_id" name="location_id" required>
                    <option value="">Pilih lokasi</option>
                    <?php foreach ($locations as $l): ?>
                        <option value="<?= (int) $l['id'] ?>" <?= (string) $l['id'] === $old['location_id'] ? 'selected' : '' ?>>
                            <?= e($l['name']) ?> (radius <?= e(rtrim(rtrim($l['radius_m'], '0'), '.')) ?> m)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($isEdit && $jumlahCatatan > 0): ?>
                    <div class="form-text">Lokasi terkunci karena sesi sudah punya <?= $jumlahCatatan ?> catatan absensi.</div>
                <?php endif; ?>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-sm-6">
                    <label for="start_at" class="form-label">Mulai</label>
                    <input type="datetime-local" class="form-control" id="start_at" name="start_at"
                           value="<?= e($old['start_at']) ?>" required>
                </div>
                <div class="col-sm-6">
                    <label for="end_at" class="form-label">Selesai</label>
                    <input type="datetime-local" class="form-control" id="end_at" name="end_at"
                           value="<?= e($old['end_at']) ?>" required>
                </div>
            </div>
            <div class="form-text mb-3">
                Peserta bisa absen selama sesi dibuka dan berada di antara waktu mulai dan selesai.
                Yang absen lebih dari <?= $tolerance ?> menit setelah waktu mulai dicatat <em>Terlambat</em>
                (pengaturan <code>late_tolerance_minutes</code>).
            </div>

            <div class="mb-4">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status" required>
                    <option value="open" <?= $old['status'] === 'open' ? 'selected' : '' ?>>Dibuka</option>
                    <option value="closed" <?= $old['status'] === 'closed' ? 'selected' : '' ?>>Ditutup</option>
                </select>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-fill">Simpan</button>
                <a href="<?= e(url('admin/sesi.php?event_id=' . $eventId)) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
