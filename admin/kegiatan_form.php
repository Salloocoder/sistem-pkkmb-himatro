<?php
// admin/kegiatan_form.php — tambah atau ubah kegiatan (izin: events.manage)
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';

require_permission($pdo, 'events.manage');
$user = current_user();

$id     = ctype_digit(get_str('id')) ? (int) get_str('id') : 0;
$isEdit = $id > 0;

$statuses = ['draft' => 'Draft (belum tampil untuk peserta)', 'aktif' => 'Aktif', 'selesai' => 'Selesai'];

$errors   = [];
$existing = null;
$old      = [
    'name' => '', 'description' => '', 'event_date' => '', 'start_time' => '', 'end_time' => '',
    'venue_text' => '', 'status' => 'draft',
];
$jumlahSesi = 0;

if ($isEdit) {
    $stmt = $pdo->prepare(
        'SELECT id, name, description, event_date, start_time, end_time, venue_text, status FROM events WHERE id = ?'
    );
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        http_response_code(404);
        exit('Kegiatan tidak ditemukan.');
    }
    $old = [
        'name'        => $existing['name'],
        'description' => (string) $existing['description'],
        'event_date'  => $existing['event_date'],
        'start_time'  => jam($existing['start_time']),
        'end_time'    => jam($existing['end_time']),
        'venue_text'  => $existing['venue_text'],
        'status'      => $existing['status'],
    ];

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM attendance_sessions WHERE event_id = ?');
    $stmt->execute([$id]);
    $jumlahSesi = (int) $stmt->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_valid(post_str('csrf_token'))) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    }

    $old = [
        'name'        => post_str('name'),
        'description' => post_str('description'),
        'event_date'  => post_str('event_date'),
        'start_time'  => post_str('start_time'),
        'end_time'    => post_str('end_time'),
        'venue_text'  => post_str('venue_text'),
        'status'      => post_str('status'),
    ];

    if ($old['name'] === '') {
        $errors[] = 'Nama kegiatan wajib diisi.';
    } elseif (mb_strlen($old['name']) > 100) {
        $errors[] = 'Nama kegiatan maksimal 100 karakter.';
    }

    if (mb_strlen($old['description']) > 2000) {
        $errors[] = 'Deskripsi maksimal 2000 karakter.';
    }

    $date = parse_date_input($old['event_date']);
    if (!$date) {
        $errors[] = 'Tanggal kegiatan tidak valid.';
    } elseif ($isEdit && $jumlahSesi > 0 && $old['event_date'] !== $existing['event_date']) {
        // Sesi absensi harus berada di tanggal kegiatannya, jadi tanggal dikunci selama masih ada sesi.
        $errors[] = 'Tanggal tidak bisa diubah karena kegiatan sudah punya ' . $jumlahSesi
            . ' sesi absensi. Hapus atau sesuaikan sesinya dulu.';
    }

    $start = parse_time_input($old['start_time']);
    $end   = parse_time_input($old['end_time']);
    if ($start === null) {
        $errors[] = 'Jam mulai tidak valid.';
    }
    if ($end === null) {
        $errors[] = 'Jam selesai tidak valid.';
    }
    if ($start !== null && $end !== null && $end <= $start) {
        $errors[] = 'Jam selesai harus lebih akhir dari jam mulai.';
    }

    if ($old['venue_text'] === '') {
        $errors[] = 'Tempat kegiatan wajib diisi.';
    } elseif (mb_strlen($old['venue_text']) > 150) {
        $errors[] = 'Tempat kegiatan maksimal 150 karakter.';
    }

    if (!isset($statuses[$old['status']])) {
        $errors[] = 'Pilih status kegiatan.';
    }

    if (!$errors) {
        $desc = $old['description'] !== '' ? $old['description'] : null;
        $row  = [
            'name'        => $old['name'],
            'description' => $desc,
            'event_date'  => $date->format('Y-m-d'),
            'start_time'  => $start,
            'end_time'    => $end,
            'venue_text'  => $old['venue_text'],
            'status'      => $old['status'],
        ];

        try {
            $pdo->beginTransaction();

            if ($isEdit) {
                $before = [
                    'name' => $existing['name'], 'description' => $existing['description'],
                    'event_date' => $existing['event_date'], 'start_time' => $existing['start_time'],
                    'end_time' => $existing['end_time'], 'venue_text' => $existing['venue_text'],
                    'status' => $existing['status'],
                ];
                $pdo->prepare(
                    'UPDATE events SET name = ?, description = ?, event_date = ?, start_time = ?, end_time = ?,
                            venue_text = ?, status = ? WHERE id = ?'
                )->execute([...array_values($row), $id]);
                $eventId = $id;
            } else {
                $before = null;
                $pdo->prepare(
                    'INSERT INTO events (name, description, event_date, start_time, end_time, venue_text, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute(array_values($row));
                $eventId = (int) $pdo->lastInsertId();
            }

            $pdo->prepare(
                'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $user['id'],
                $isEdit ? 'event.update' : 'event.create',
                'events',
                $eventId,
                $before === null ? null : json_encode($before),
                json_encode($row),
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);

            $pdo->commit();
            flash_set('success', $isEdit ? 'Kegiatan diperbarui.' : 'Kegiatan ditambahkan.');
            redirect(url('admin/kegiatan.php'));

        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($ex->getMessage());
            $errors[] = 'Terjadi kesalahan di server. Data belum disimpan.';
        }
    }
}

$pageTitle = $isEdit ? 'Ubah kegiatan' : 'Tambah kegiatan';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-3">
    <a href="<?= e(url('admin/kegiatan.php')) ?>" class="small">&larr; Kelola kegiatan</a>
</div>

<div class="card form-card mx-auto shadow-sm">
    <div class="card-body p-4">
        <h1 class="h4 page-title mb-4"><?= e($pageTitle) ?></h1>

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

        <form method="post" action="<?= e(url('admin/kegiatan_form.php' . ($isEdit ? '?id=' . $id : ''))) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="mb-3">
                <label for="name" class="form-label">Nama kegiatan</label>
                <input type="text" class="form-control" id="name" name="name"
                       value="<?= e($old['name']) ?>" maxlength="100" required
                       placeholder="Contoh: Pembukaan PKKMB Jurusan">
            </div>

            <div class="mb-3">
                <label for="description" class="form-label">Deskripsi <span class="text-secondary">(opsional)</span></label>
                <textarea class="form-control" id="description" name="description" rows="3"
                          maxlength="2000"><?= e($old['description']) ?></textarea>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-sm-4">
                    <label for="event_date" class="form-label">Tanggal</label>
                    <input type="date" class="form-control" id="event_date" name="event_date"
                           value="<?= e($old['event_date']) ?>" required>
                </div>
                <div class="col-sm-4">
                    <label for="start_time" class="form-label">Jam mulai</label>
                    <input type="time" class="form-control" id="start_time" name="start_time"
                           value="<?= e($old['start_time']) ?>" required>
                </div>
                <div class="col-sm-4">
                    <label for="end_time" class="form-label">Jam selesai</label>
                    <input type="time" class="form-control" id="end_time" name="end_time"
                           value="<?= e($old['end_time']) ?>" required>
                </div>
            </div>
            <?php if ($isEdit && $jumlahSesi > 0): ?>
                <div class="form-text mb-3">Tanggal terkunci selama kegiatan masih punya sesi absensi (<?= $jumlahSesi ?> sesi).</div>
            <?php endif; ?>

            <div class="mb-3">
                <label for="venue_text" class="form-label">Tempat</label>
                <input type="text" class="form-control" id="venue_text" name="venue_text"
                       value="<?= e($old['venue_text']) ?>" maxlength="150" required
                       placeholder="Contoh: Aula Fakultas Teknik">
                <div class="form-text">Teks untuk informasi peserta. Titik absensi diatur di Kelola lokasi.</div>
            </div>

            <div class="mb-4">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status" required>
                    <?php foreach ($statuses as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $old['status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-fill">Simpan</button>
                <a href="<?= e(url('admin/kegiatan.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
