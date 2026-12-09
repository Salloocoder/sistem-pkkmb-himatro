<?php
// admin/peserta.php — kelola peserta: daftar, cari, filter, verifikasi
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';

require_permission($pdo, 'participants.manage');
$user = current_user();

const PER_PAGE = 15;

$statusLabels = [
    'pending'  => ['Menunggu', 'warning'],
    'verified' => ['Terverifikasi', 'success'],
    'rejected' => ['Ditolak', 'danger'],
];

/**
 * Alamat halaman ini dengan filter tertentu. Nilai kosong dibuang supaya alamatnya pendek.
 */
function list_url(array $params): string
{
    $params = array_filter($params, fn($v) => $v !== '' && $v !== null);
    if ((int) ($params['page'] ?? 1) <= 1) {
        unset($params['page']);
    }
    return url('admin/peserta.php') . ($params ? '?' . http_build_query($params) : '');
}

// ---------- 1. Ubah status (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Setelah memproses, kembali ke halaman yang sama dengan filter yang sama.
    $back = list_url([
        'q'      => post_str('q'),
        'prodi'  => post_str('prodi'),
        'status' => post_str('status'),
        'page'   => max(1, (int) post_str('page')),
    ]);

    if (!csrf_valid(post_str('csrf_token'))) {
        flash_set('danger', 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.');
        redirect($back);
    }

    $actions = ['verify' => 'verified', 'reject' => 'rejected'];
    $id      = (int) post_str('participant_id');
    $action  = post_str('action');

    if ($id < 1 || !isset($actions[$action])) {
        flash_set('danger', 'Permintaan tidak valid.');
        redirect($back);
    }
    $newStatus = $actions[$action];

    try {
        // Ubah status dan catat ke audit_logs dalam satu transaction.
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT registration_status FROM participants WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $oldStatus = $stmt->fetchColumn();

        if ($oldStatus === false) {
            $pdo->rollBack();
            flash_set('danger', 'Peserta tidak ditemukan.');
            redirect($back);
        }
        if ($oldStatus === $newStatus) {
            $pdo->rollBack();
            flash_set('warning', 'Status peserta itu sudah ' . $statusLabels[$newStatus][0] . '.');
            redirect($back);
        }

        $pdo->prepare('UPDATE participants SET registration_status = ? WHERE id = ?')
            ->execute([$newStatus, $id]);

        $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $user['id'],
            'participant.' . $action,
            'participants',
            $id,
            json_encode(['registration_status' => $oldStatus]),
            json_encode(['registration_status' => $newStatus]),
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);

        $pdo->commit();
        flash_set('success', 'Status peserta diubah menjadi ' . $statusLabels[$newStatus][0] . '.');
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($ex->getMessage());
        flash_set('danger', 'Terjadi kesalahan di server. Status belum diubah.');
    }
    redirect($back);
}

// ---------- 2. Baca filter dari alamat (GET) ----------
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

// ---------- 3. Susun query dengan prepared statement ----------
$where  = [];
$params = [];

if ($q !== '') {
    // Karakter % dan _ milik pengguna di-escape supaya dianggap huruf biasa, bukan pola LIKE.
    $like    = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(u.full_name LIKE ? OR p.nim LIKE ? OR u.email LIKE ?)';
    array_push($params, $like, $like, $like);
}
if ($prodiFilter !== '') {
    $where[]  = 'p.study_program_id = ?';
    $params[] = (int) $prodiFilter;
}
if ($statusFilter !== '') {
    $where[]  = 'p.registration_status = ?';
    $params[] = $statusFilter;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$from = 'FROM participants p
         JOIN users u ON u.id = p.user_id
         JOIN study_programs sp ON sp.id = p.study_program_id';

$stmt = $pdo->prepare("SELECT COUNT(*) $from $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();

$totalPages = max(1, (int) ceil($total / PER_PAGE));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * PER_PAGE;   // angka hasil hitungan sendiri, aman disisipkan ke SQL

$stmt = $pdo->prepare(
    "SELECT p.id, p.nim, p.gender, p.whatsapp, p.registration_status, p.created_at,
            p.province_name, p.regency_name, p.district_name, p.village_name,
            p.interest_academic, p.interest_non_academic, p.interest_description,
            u.full_name, u.email, u.is_active,
            sp.code AS prodi_code, sp.name AS prodi_name
     $from $whereSql
     ORDER BY p.created_at DESC, p.id DESC
     LIMIT " . PER_PAGE . " OFFSET $offset"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Jumlah per status untuk ringkasan di atas tabel.
$counts = ['pending' => 0, 'verified' => 0, 'rejected' => 0];
foreach ($pdo->query('SELECT registration_status, COUNT(*) AS n FROM participants GROUP BY registration_status') as $r) {
    $counts[$r['registration_status']] = (int) $r['n'];
}

// Tombol aksi (form kecil per baris). Filter dibawa lewat kolom tersembunyi supaya tidak hilang.
$actionForm = function (int $id, string $action, string $label, string $btnClass, ?string $confirm = null)
    use ($q, $prodiFilter, $statusFilter, $page): void {
    ?>
    <form method="post" action="<?= e(url('admin/peserta.php')) ?>" class="d-inline"
          <?= $confirm ? 'onsubmit="return confirm(\'' . e($confirm) . '\');"' : '' ?>>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="participant_id" value="<?= $id ?>">
        <input type="hidden" name="action" value="<?= e($action) ?>">
        <input type="hidden" name="q" value="<?= e($q) ?>">
        <input type="hidden" name="prodi" value="<?= e($prodiFilter) ?>">
        <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
        <input type="hidden" name="page" value="<?= $page ?>">
        <button type="submit" class="btn btn-sm <?= e($btnClass) ?>"><?= e($label) ?></button>
    </form>
    <?php
};

$flash     = flash_get();
$pageTitle = 'Kelola peserta';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4">
    <a href="<?= e(role_home($user['role'])) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
        <i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard
    </a>
</div>

<h1 class="h4 page-title mb-4">Kelola peserta</h1>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
<?php endif; ?>

<!-- Ringkasan status: tiap lencana adalah tautan filter -->
<div class="d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-sm status-filter <?= $statusFilter === '' ? 'btn-primary' : 'btn-outline-secondary' ?>"
       href="<?= e(list_url(['q' => $q, 'prodi' => $prodiFilter])) ?>">
        Semua (<?= array_sum($counts) ?>)
    </a>
    <?php foreach ($statusLabels as $key => [$label, $color]): ?>
        <a class="btn btn-sm status-filter <?= $statusFilter === $key ? 'btn-primary' : 'btn-outline-secondary' ?>"
           href="<?= e(list_url(['q' => $q, 'prodi' => $prodiFilter, 'status' => $key])) ?>">
            <?= e($label) ?> (<?= $counts[$key] ?>)
        </a>
    <?php endforeach; ?>
</div>

<!-- Pencarian dan filter -->
<form method="get" action="<?= e(url('admin/peserta.php')) ?>" class="card content-card mb-3">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-5">
                <label for="q" class="form-label">Cari</label>
                <input type="search" class="form-control" id="q" name="q" value="<?= e($q) ?>"
                       placeholder="Nama, NIM, atau email">
            </div>
            <div class="col-md-3">
                <label for="prodi" class="form-label">Program studi</label>
                <select class="form-select" id="prodi" name="prodi">
                    <option value="">Semua</option>
                    <?php foreach ($prodiList as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (string) $p['id'] === $prodiFilter ? 'selected' : '' ?>>
                            <?= e($p['name']) ?>
                        </option>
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
                <a href="<?= e(url('admin/peserta.php')) ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </div>
    </div>
</form>

<p class="text-secondary small mb-2">
    <?php if ($total === 0): ?>
        Tidak ada peserta yang cocok.
    <?php else: ?>
        Menampilkan <?= $offset + 1 ?>&ndash;<?= $offset + count($rows) ?> dari <?= $total ?> peserta.
    <?php endif; ?>
</p>

<div class="card content-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-uppercase">
                    <th>Nama</th>
                    <th>NIM</th>
                    <th>Prodi</th>
                    <th>Asal daerah</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <?php
                [$label, $color] = $statusLabels[$r['registration_status']] ?? ['?', 'secondary'];
                $wilayah = implode(', ', array_filter([
                    $r['village_name'], $r['district_name'], $r['regency_name'], $r['province_name'],
                ]));
                $asal = implode(', ', array_filter([$r['regency_name'], $r['province_name']]));
                $detailId = 'detail-' . (int) $r['id'];
                ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= e($r['full_name']) ?></div>
                        <a class="small" data-bs-toggle="collapse" href="#<?= e($detailId) ?>" role="button"
                           aria-expanded="false" aria-controls="<?= e($detailId) ?>">Detail</a>
                    </td>
                    <td><?= e($r['nim']) ?></td>
                    <td><?= e($r['prodi_code']) ?></td>
                    <td><?= e($asal) ?></td>
                    <td><span class="badge text-bg-<?= e($color) ?>"><?= e($label) ?></span></td>
                    <td class="text-end text-nowrap">
                        <?php if ($r['registration_status'] !== 'verified'): ?>
                            <?php $actionForm((int) $r['id'], 'verify', 'Verifikasi', 'btn-success'); ?>
                        <?php endif; ?>
                        <?php if ($r['registration_status'] !== 'rejected'): ?>
                            <?php $actionForm((int) $r['id'], 'reject', 'Tolak', 'btn-outline-danger',
                                'Tolak registrasi ' . $r['full_name'] . '?'); ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr class="collapse" id="<?= e($detailId) ?>">
                    <td colspan="6" class="bg-light">
                        <dl class="row small mb-0">
                            <dt class="col-sm-3">Email</dt>
                            <dd class="col-sm-9"><?= e($r['email']) ?><?= $r['is_active'] ? '' : ' (akun nonaktif)' ?></dd>
                            <dt class="col-sm-3">WhatsApp</dt>
                            <dd class="col-sm-9"><?= e($r['whatsapp'] ?? '-') ?></dd>
                            <dt class="col-sm-3">Jenis kelamin</dt>
                            <dd class="col-sm-9"><?= $r['gender'] === 'L' ? 'Laki-laki' : 'Perempuan' ?></dd>
                            <dt class="col-sm-3">Prodi</dt>
                            <dd class="col-sm-9"><?= e($r['prodi_name']) ?></dd>
                            <dt class="col-sm-3">Daerah asal</dt>
                            <dd class="col-sm-9"><?= e($wilayah !== '' ? $wilayah : '-') ?></dd>
                            <dt class="col-sm-3">Minat dan bakat</dt>
                            <dd class="col-sm-9">
                                <?php if ($r['interest_academic']): ?><span class="badge text-bg-primary">Akademik</span><?php endif; ?>
                                <?php if ($r['interest_non_academic']): ?><span class="badge text-bg-primary">Non akademik</span><?php endif; ?>
                                <div class="mt-1"><?= nl2br(e($r['interest_description'] ?? '-')) ?></div>
                            </dd>
                            <dt class="col-sm-3">Mendaftar</dt>
                            <dd class="col-sm-9"><?= e($r['created_at']) ?></dd>
                        </dl>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="6" class="text-center text-secondary py-4">Belum ada data.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($totalPages > 1): ?>
    <?php
    $base  = ['q' => $q, 'prodi' => $prodiFilter, 'status' => $statusFilter];
    $first = max(1, $page - 2);
    $last  = min($totalPages, $page + 2);
    ?>
    <nav class="mt-3" aria-label="Halaman">
        <ul class="pagination pagination-sm justify-content-center mb-0">
            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= e(list_url($base + ['page' => $page - 1])) ?>">Sebelumnya</a>
            </li>
            <?php for ($i = $first; $i <= $last; $i++): ?>
                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                    <a class="page-link" href="<?= e(list_url($base + ['page' => $i])) ?>"><?= $i ?></a>
                </li>
            <?php endfor; ?>
            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= e(list_url($base + ['page' => $page + 1])) ?>">Berikutnya</a>
            </li>
        </ul>
    </nav>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
