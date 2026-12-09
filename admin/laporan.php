<?php
// admin/laporan.php — pusat laporan Excel (izin: reports.view)
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';
require __DIR__ . '/../includes/absensi.php';

require_permission($pdo, 'reports.view');
$user = current_user();

$prodiList = $pdo->query('SELECT id, name FROM study_programs ORDER BY name')->fetchAll();
$events    = $pdo->query('SELECT id, name, event_date FROM events ORDER BY event_date DESC, id DESC')->fetchAll();
$sessions  = $pdo->query(
    'SELECT s.id, s.name, s.start_at, e.name AS event_name
     FROM attendance_sessions s JOIN events e ON e.id = s.event_id
     ORDER BY s.start_at DESC, s.id DESC LIMIT 200'
)->fetchAll();

$zipReady  = class_exists('ZipArchive');
$pageTitle = 'Laporan';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4">
    <a href="<?= e(role_home($user['role'])) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
        <i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard
    </a>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="h4 page-title mb-0">Laporan</h1>
</div>

<?php if (!$zipReady): ?>
    <div class="alert alert-danger" role="alert">
        Ekstensi PHP <code>zip</code> belum aktif, jadi berkas Excel belum bisa dibuat.
        Aktifkan <code>extension=zip</code> di php.ini, lalu mulai ulang Apache.
    </div>
<?php endif; ?>

<div class="alert alert-secondary small" role="alert">
    Berkas laporan memuat data pribadi peserta. Simpan di tempat yang aman, dan jangan dibagikan ke pihak yang tidak berkepentingan.
    Setiap unduhan tercatat di jejak audit.
</div>

<div class="row g-3">
    <!-- Data peserta -->
    <div class="col-lg-6">
        <form method="get" action="<?= e(url('admin/laporan_unduh.php')) ?>" class="card content-card h-100">
            <input type="hidden" name="jenis" value="peserta">
            <div class="card-body">
                <h2 class="h6 text-uppercase">Data peserta</h2>
                <p class="small text-secondary">Daftar lengkap peserta (identitas, daerah asal, minat bakat, status), ditambah lembar ringkasan.</p>
                <div class="mb-3">
                    <label for="prodi" class="form-label">Program studi</label>
                    <select class="form-select" id="prodi" name="prodi">
                        <option value="">Semua</option>
                        <?php foreach ($prodiList as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="status" class="form-label">Status registrasi</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">Semua</option>
                        <option value="verified">Terverifikasi</option>
                        <option value="pending">Menunggu</option>
                        <option value="rejected">Ditolak</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary" <?= $zipReady ? '' : 'disabled' ?>>Unduh Excel</button>
            </div>
        </form>
    </div>

    <!-- Rekap satu sesi -->
    <div class="col-lg-6">
        <form method="get" action="<?= e(url('admin/laporan_unduh.php')) ?>" class="card content-card h-100">
            <input type="hidden" name="jenis" value="sesi">
            <div class="card-body">
                <h2 class="h6 text-uppercase">Rekap satu sesi</h2>
                <p class="small text-secondary">Status tiap peserta pada satu sesi, lengkap dengan waktu, jarak, dan akurasi, ditambah ringkasan per program studi.</p>
                <div class="mb-3">
                    <label for="session_id" class="form-label">Sesi</label>
                    <select class="form-select" id="session_id" name="session_id" required>
                        <option value="">Pilih sesi</option>
                        <?php foreach ($sessions as $s): ?>
                            <option value="<?= (int) $s['id'] ?>">
                                <?= e($s['event_name']) ?> &ndash; <?= e($s['name']) ?>
                                (<?= e(tanggal_id(substr($s['start_at'], 0, 10), false)) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary" <?= $zipReady && $sessions ? '' : 'disabled' ?>>Unduh Excel</button>
            </div>
        </form>
    </div>

    <!-- Rekap satu kegiatan -->
    <div class="col-lg-6">
        <form method="get" action="<?= e(url('admin/laporan_unduh.php')) ?>" class="card content-card h-100">
            <input type="hidden" name="jenis" value="kegiatan">
            <div class="card-body">
                <h2 class="h6 text-uppercase">Kehadiran satu kegiatan</h2>
                <p class="small text-secondary">Satu baris per peserta dengan kolom tiap sesi (H, T, I, A, atau -), jumlah, dan persentase kehadiran.</p>
                <div class="mb-3">
                    <label for="event_id" class="form-label">Kegiatan</label>
                    <select class="form-select" id="event_id" name="event_id" required>
                        <option value="">Pilih kegiatan</option>
                        <?php foreach ($events as $ev): ?>
                            <option value="<?= (int) $ev['id'] ?>">
                                <?= e($ev['name']) ?> (<?= e(tanggal_id($ev['event_date'], false)) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary" <?= $zipReady && $events ? '' : 'disabled' ?>>Unduh Excel</button>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
