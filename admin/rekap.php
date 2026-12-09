<?php
// admin/rekap.php — rekap absensi. Tanpa session_id: daftar sesi. Dengan session_id: rekap satu sesi.
// Melihat: izin reports.view atau attendance.correct. Menetapkan "Tidak hadir": attendance.correct.
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';
require __DIR__ . '/../includes/absensi.php';

require_any_permission($pdo, ['reports.view', 'attendance.correct']);
$user       = current_user();
$canCorrect = has_permission($pdo, 'attendance.correct');

const REKAP_PER_PAGE = 50;

$statusLabels = [
    'hadir'       => ['Hadir', 'success'],
    'terlambat'   => ['Terlambat', 'warning'],
    'izin'        => ['Izin', 'info'],
    'tidak_hadir' => ['Tidak hadir', 'danger'],
    'belum'       => ['Belum absen', 'secondary'],
];

function rekap_url(int $sessionId, array $params = []): string
{
    $params = array_filter($params, fn($v) => $v !== '' && $v !== null);
    if ((int) ($params['page'] ?? 1) <= 1) {
        unset($params['page']);
    }
    return url('admin/rekap.php?' . http_build_query(['session_id' => $sessionId] + $params));
}

// ---------- Tetapkan "Tidak hadir" untuk yang belum tercatat (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canCorrect) {
        http_response_code(403);
        exit('Anda tidak punya izin untuk tindakan ini.');
    }
    $postedId = (int) post_str('session_id');
    $back     = $postedId > 0 ? rekap_url($postedId) : url('admin/rekap.php');

    if (!csrf_valid(post_str('csrf_token'))) {
        flash_set('danger', 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.');
        redirect($back);
    }
    if (post_str('action') !== 'mark_absent' || $postedId < 1) {
        flash_set('danger', 'Permintaan tidak valid.');
        redirect($back);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT id, name, status, end_at FROM attendance_sessions WHERE id = ? FOR UPDATE');
        $stmt->execute([$postedId]);
        $s = $stmt->fetch();
        if (!$s) {
            $pdo->rollBack();
            flash_set('danger', 'Sesi tidak ditemukan.');
            redirect(url('admin/rekap.php'));
        }

        // Hanya setelah sesi berakhir atau ditutup. Sebelum itu peserta masih bisa absen.
        $ended = new DateTimeImmutable('now') > new DateTimeImmutable($s['end_at']) || $s['status'] === 'closed';
        if (!$ended) {
            $pdo->rollBack();
            flash_set('warning', 'Sesi belum berakhir atau ditutup, jadi peserta masih bisa absen.');
            redirect($back);
        }

        $stmt = $pdo->prepare(
            "INSERT INTO attendance_records (session_id, participant_id, status, note)
             SELECT ?, p.id, 'tidak_hadir', 'Ditetapkan otomatis setelah sesi berakhir'
             FROM participants p
             WHERE p.registration_status = 'verified'
               AND NOT EXISTS (SELECT 1 FROM attendance_records r WHERE r.session_id = ? AND r.participant_id = p.id)"
        );
        $stmt->execute([$postedId, $postedId]);
        $jumlah = $stmt->rowCount();

        if ($jumlah > 0) {
            $pdo->prepare(
                'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $user['id'], 'attendance.mark_absent', 'attendance_sessions', $postedId, null,
                json_encode(['status' => 'tidak_hadir', 'jumlah' => $jumlah]),
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
        }

        $pdo->commit();
        flash_set($jumlah > 0 ? 'success' : 'info',
            $jumlah > 0 ? $jumlah . ' peserta ditetapkan Tidak hadir.' : 'Semua peserta terverifikasi sudah tercatat.');
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($ex->getMessage());
        flash_set('danger', 'Terjadi kesalahan di server. Belum ada yang diubah.');
    }
    redirect($back);
}

$flash     = flash_get();
$sessionId = ctype_digit(get_str('session_id')) ? (int) get_str('session_id') : 0;

// ================= Mode daftar sesi =================
if ($sessionId === 0) {
    $rows = $pdo->query(
        "SELECT s.id, s.name, s.start_at, s.end_at, s.status, e.name AS event_name,
                COUNT(r.id) AS catatan,
                COALESCE(SUM(r.status IN ('hadir','terlambat')), 0) AS hadir
         FROM attendance_sessions s
         JOIN events e ON e.id = s.event_id
         LEFT JOIN attendance_records r ON r.session_id = s.id
         GROUP BY s.id
         ORDER BY s.start_at DESC, s.id DESC
         LIMIT 100"
    )->fetchAll();

    $pageTitle = 'Rekap absensi';
    require __DIR__ . '/../includes/header.php';
    ?>
    <div class="mb-4">
        <a href="<?= e(role_home($user['role'])) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard
        </a>
    </div>
    <h1 class="h4 page-title mb-4">Rekap absensi</h1>

    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <div class="card content-card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr class="small text-uppercase">
                        <th>Sesi</th><th>Waktu</th><th>Hadir/terlambat</th><th>Catatan</th><th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <?php $start = new DateTimeImmutable($r['start_at']); $end = new DateTimeImmutable($r['end_at']); ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= e($r['name']) ?></div>
                            <div class="small text-secondary"><?= e($r['event_name']) ?></div>
                        </td>
                        <td class="small">
                            <?= e(tanggal_id($start->format('Y-m-d'), false)) ?><br>
                            <?= e($start->format('H:i')) ?>&ndash;<?= e($end->format('H:i')) ?>
                        </td>
                        <td><?= (int) $r['hadir'] ?></td>
                        <td><?= (int) $r['catatan'] ?></td>
                        <td class="text-end">
                            <a class="btn btn-sm btn-primary" href="<?= e(rekap_url((int) $r['id'])) ?>">Rekap</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?>
                    <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada sesi absensi.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

// ================= Mode rekap satu sesi =================
$stmt = $pdo->prepare(
    'SELECT s.id, s.name, s.start_at, s.end_at, s.status, e.name AS event_name, l.name AS lokasi, l.radius_m
     FROM attendance_sessions s
     JOIN events e ON e.id = s.event_id
     JOIN locations l ON l.id = s.location_id
     WHERE s.id = ?'
);
$stmt->execute([$sessionId]);
$session = $stmt->fetch();
if (!$session) {
    http_response_code(404);
    exit('Sesi tidak ditemukan.');
}
$start = new DateTimeImmutable($session['start_at']);
$end   = new DateTimeImmutable($session['end_at']);
$ended = new DateTimeImmutable('now') > $end || $session['status'] === 'closed';

// Ringkasan: semua peserta terverifikasi, ditambah yang punya catatan walau belum/tidak terverifikasi lagi.
$counts = ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'tidak_hadir' => 0, 'belum' => 0];
$stmt = $pdo->prepare(
    "SELECT COALESCE(r.status, 'belum') AS st, COUNT(*) AS n
     FROM participants p
     LEFT JOIN attendance_records r ON r.session_id = ? AND r.participant_id = p.id
     WHERE p.registration_status = 'verified' OR r.id IS NOT NULL
     GROUP BY st"
);
$stmt->execute([$sessionId]);
foreach ($stmt as $row) {
    $counts[$row['st']] = (int) $row['n'];
}

// Filter
$prodiList = $pdo->query('SELECT id, code, name FROM study_programs ORDER BY name')->fetchAll();
$prodiIds  = array_map('intval', array_column($prodiList, 'id'));
$q            = get_str('q');
$prodiFilter  = get_str('prodi');
$statusFilter = get_str('status');
$page         = max(1, (int) get_str('page'));
if (!ctype_digit($prodiFilter) || !in_array((int) $prodiFilter, $prodiIds, true)) {
    $prodiFilter = '';
}
if (!isset($statusLabels[$statusFilter])) {
    $statusFilter = '';
}

$where  = ["(p.registration_status = 'verified' OR r.id IS NOT NULL)"];
$params = [$sessionId];
if ($q !== '') {
    $like     = '%' . addcslashes($q, '%_\\') . '%';
    $where[]  = '(u.full_name LIKE ? OR p.nim LIKE ?)';
    array_push($params, $like, $like);
}
if ($prodiFilter !== '') {
    $where[]  = 'p.study_program_id = ?';
    $params[] = (int) $prodiFilter;
}
if ($statusFilter === 'belum') {
    $where[] = 'r.id IS NULL';
} elseif ($statusFilter !== '') {
    $where[]  = 'r.status = ?';
    $params[] = $statusFilter;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$from = 'FROM participants p
         JOIN users u ON u.id = p.user_id
         JOIN study_programs sp ON sp.id = p.study_program_id
         LEFT JOIN attendance_records r ON r.session_id = ? AND r.participant_id = p.id';

$stmt = $pdo->prepare("SELECT COUNT(*) $from $whereSql");
$stmt->execute($params);
$total      = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / REKAP_PER_PAGE));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * REKAP_PER_PAGE;

$stmt = $pdo->prepare(
    "SELECT p.id AS participant_id, u.full_name, p.nim, sp.code AS prodi_code,
            r.id AS record_id, r.status, r.checked_in_at, r.distance_m, r.accuracy_m, r.photo_path, r.note
     $from $whereSql
     ORDER BY u.full_name, p.id
     LIMIT " . REKAP_PER_PAGE . " OFFSET $offset"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$base = ['q' => $q, 'prodi' => $prodiFilter, 'status' => $statusFilter];
$pageTitle = 'Rekap sesi';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-3">
    <a href="<?= e(url('admin/rekap.php')) ?>" class="btn-back">
        <i class="bi bi-arrow-left"></i><span>Daftar sesi</span>
    </a>
</div>

<h1 class="h4 page-title mb-2">Rekap sesi</h1>
<p class="mb-3">
    <span class="fw-semibold"><?= e($session['name']) ?></span><br>
    <span class="text-secondary small">
        <?= e($session['event_name']) ?> &middot; <?= e($session['lokasi']) ?> (radius <?= e(rtrim(rtrim($session['radius_m'], '0'), '.')) ?> m)<br>
        <?= e(tanggal_id($start->format('Y-m-d'))) ?>, <?= e($start->format('H:i')) ?>&ndash;<?= e($end->format('H:i')) ?>
    </span>
</p>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
<?php endif; ?>

<!-- Ringkasan: tiap tombol adalah filter -->
<div class="d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-sm <?= $statusFilter === '' ? 'btn-primary' : 'btn-outline-secondary' ?>"
       href="<?= e(rekap_url($sessionId, ['q' => $q, 'prodi' => $prodiFilter])) ?>">Semua (<?= array_sum($counts) ?>)</a>
    <?php foreach ($statusLabels as $key => [$label, $color]): ?>
        <a class="btn btn-sm <?= $statusFilter === $key ? 'btn-primary' : 'btn-outline-secondary' ?>"
           href="<?= e(rekap_url($sessionId, ['q' => $q, 'prodi' => $prodiFilter, 'status' => $key])) ?>">
            <?= e($label) ?> (<?= $counts[$key] ?>)
        </a>
    <?php endforeach; ?>
</div>

<?php if ($canCorrect && $ended && $counts['belum'] > 0): ?>
    <form method="post" action="<?= e(url('admin/rekap.php')) ?>" class="mb-3"
          onsubmit="return confirm('Tetapkan <?= (int) $counts['belum'] ?> peserta yang belum absen sebagai Tidak hadir?');">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="session_id" value="<?= (int) $sessionId ?>">
        <input type="hidden" name="action" value="mark_absent">
        <button type="submit" class="btn btn-outline-danger btn-sm">
            Tetapkan <?= (int) $counts['belum'] ?> peserta yang belum absen sebagai Tidak hadir
        </button>
    </form>
<?php elseif ($canCorrect && !$ended && $counts['belum'] > 0): ?>
    <p class="small text-secondary">Penetapan Tidak hadir baru bisa dilakukan setelah sesi berakhir atau ditutup.</p>
<?php endif; ?>

<form method="get" action="<?= e(url('admin/rekap.php')) ?>" class="card content-card mb-3">
    <input type="hidden" name="session_id" value="<?= (int) $sessionId ?>">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-5">
                <label for="q" class="form-label">Cari</label>
                <input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama atau NIM">
            </div>
            <div class="col-md-3">
                <label for="prodi" class="form-label">Program studi</label>
                <select class="form-select" id="prodi" name="prodi">
                    <option value="">Semua</option>
                    <?php foreach ($prodiList as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (string) $p['id'] === $prodiFilter ? 'selected' : '' ?>><?= e($p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">Semua</option>
                    <?php foreach ($statusLabels as $key => [$label, $color]): ?>
                        <option value="<?= e($key) ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-fill">Cari</button>
                <a href="<?= e(rekap_url($sessionId)) ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </div>
    </div>
</form>

<p class="text-secondary small mb-2">
    <?php if ($total === 0): ?>Tidak ada peserta yang cocok.
    <?php else: ?>Menampilkan <?= $offset + 1 ?>&ndash;<?= $offset + count($rows) ?> dari <?= $total ?> peserta.<?php endif; ?>
</p>

<div class="card content-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-uppercase">
                    <th>Peserta</th><th>Status</th><th>Waktu</th><th>Jarak / akurasi</th><th>Foto</th>
                    <?php if ($canCorrect): ?><th class="text-end">Aksi</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <?php [$label, $color] = $statusLabels[$r['status'] ?? 'belum'] ?? ['?', 'secondary']; ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e($r['full_name']) ?></div>
                        <div class="small text-secondary"><?= e($r['nim']) ?> &middot; <?= e($r['prodi_code']) ?></div>
                    </td>
                    <td>
                        <span class="badge text-bg-<?= e($color) ?>"><?= e($label) ?></span>
                        <?php if ($r['note']): ?><div class="small text-secondary mt-1"><?= e($r['note']) ?></div><?php endif; ?>
                    </td>
                    <td class="small"><?= $r['checked_in_at'] ? e(substr($r['checked_in_at'], 11, 5)) : '-' ?></td>
                    <td class="small">
                        <?php if ($r['distance_m'] !== null): ?>
                            <?= e(rtrim(rtrim($r['distance_m'], '0'), '.')) ?> m / &plusmn;<?= e(rtrim(rtrim($r['accuracy_m'], '0'), '.')) ?> m
                        <?php else: ?>-<?php endif; ?>
                    </td>
                    <td>
                        <?php if ($r['photo_path']): ?>
                            <a href="<?= e(url('admin/foto.php?id=' . (int) $r['record_id'])) ?>" target="_blank" rel="noopener">
                                <img src="<?= e(url('admin/foto.php?id=' . (int) $r['record_id'])) ?>" loading="lazy"
                                     width="48" height="36" class="rounded border" style="object-fit: cover;" alt="Foto absen">
                            </a>
                        <?php else: ?>-<?php endif; ?>
                    </td>
                    <?php if ($canCorrect): ?>
                        <td class="text-end">
                            <a class="btn btn-sm btn-outline-primary"
                               href="<?= e(url('admin/rekap_koreksi.php?session_id=' . $sessionId . '&participant_id=' . (int) $r['participant_id'])) ?>">Koreksi</a>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="<?= $canCorrect ? 6 : 5 ?>" class="text-center text-secondary py-4">Belum ada data.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($totalPages > 1): ?>
    <?php $first = max(1, $page - 2); $last = min($totalPages, $page + 2); ?>
    <nav class="mt-3" aria-label="Halaman">
        <ul class="pagination pagination-sm justify-content-center mb-0">
            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= e(rekap_url($sessionId, $base + ['page' => $page - 1])) ?>">Sebelumnya</a>
            </li>
            <?php for ($i = $first; $i <= $last; $i++): ?>
                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                    <a class="page-link" href="<?= e(rekap_url($sessionId, $base + ['page' => $i])) ?>"><?= $i ?></a>
                </li>
            <?php endfor; ?>
            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= e(rekap_url($sessionId, $base + ['page' => $page + 1])) ?>">Berikutnya</a>
            </li>
        </ul>
    </nav>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
