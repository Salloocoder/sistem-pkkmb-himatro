<?php
// admin/index.php — Beranda Utama Admin (Dashboard + Statistik Terpadu)
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';
require __DIR__ . '/../includes/absensi.php';

require_role(['admin', 'panitia']);
$user = current_user();

// =====================================================================
// BAGIAN 1: LOGIKA STATISTIK & GRAFIK
// =====================================================================

/** Hasil query dua kolom (label, jumlah) menjadi ['labels' => [...], 'values' => [...]] */
function series(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $labels = $values = [];
    foreach ($stmt->fetchAll(PDO::FETCH_NUM) as [$label, $count]) {
        $labels[] = (string) $label;
        $values[] = (int) $count;
    }
    return ['labels' => $labels, 'values' => $values];
}

// ---------- Ringkasan angka ----------
$statusCounts = ['pending' => 0, 'verified' => 0, 'rejected' => 0];
foreach ($pdo->query('SELECT registration_status, COUNT(*) FROM participants GROUP BY registration_status')->fetchAll(PDO::FETCH_NUM) as [$st, $n]) {
    $statusCounts[$st] = (int) $n;
}
$totalPeserta = array_sum($statusCounts);
$jumlahKegiatan = (int) $pdo->query('SELECT COUNT(*) FROM events')->fetchColumn();
$jumlahSesi     = (int) $pdo->query('SELECT COUNT(*) FROM attendance_sessions')->fetchColumn();
$jumlahCatatan  = (int) $pdo->query('SELECT COUNT(*) FROM attendance_records')->fetchColumn();

// ---------- Data grafik ----------
$statusLabel = ['pending' => 'Menunggu', 'verified' => 'Terverifikasi', 'rejected' => 'Ditolak'];
$data = [];

$data['status'] = [
    'labels' => array_values($statusLabel),
    'values' => [$statusCounts['pending'], $statusCounts['verified'], $statusCounts['rejected']],
];

$data['prodi'] = series($pdo,
    'SELECT sp.name, COUNT(p.id) FROM study_programs sp
     LEFT JOIN participants p ON p.study_program_id = sp.id
     GROUP BY sp.id ORDER BY sp.name');

$gender = series($pdo, "SELECT gender, COUNT(*) FROM participants GROUP BY gender");
$data['gender'] = ['labels' => [], 'values' => []];
foreach ($gender['labels'] as $i => $g) {
    $data['gender']['labels'][] = $g === 'L' ? 'Laki-laki' : 'Perempuan';
    $data['gender']['values'][] = $gender['values'][$i];
}

$minat = $pdo->query(
    "SELECT
        COALESCE(SUM(interest_academic = 1 AND interest_non_academic = 0), 0),
        COALESCE(SUM(interest_academic = 0 AND interest_non_academic = 1), 0),
        COALESCE(SUM(interest_academic = 1 AND interest_non_academic = 1), 0)
     FROM participants"
)->fetch(PDO::FETCH_NUM);
$data['minat'] = [
    'labels' => ['Akademik', 'Non-Akademik', 'Keduanya'],
    'values' => array_map('intval', $minat),
];

$data['provinsi'] = series($pdo,
    "SELECT COALESCE(province_name, 'Belum diisi') AS nama, COUNT(*) AS n FROM participants
     GROUP BY nama ORDER BY n DESC, nama LIMIT 10");
$data['kabupaten'] = series($pdo,
    "SELECT COALESCE(regency_name, 'Belum diisi') AS nama, COUNT(*) AS n FROM participants
     GROUP BY nama ORDER BY n DESC, nama LIMIT 10");

// Pendaftar per hari, 30 hari terakhir
$today  = new DateTimeImmutable('today');
$from   = $today->modify('-29 days');
$stmt   = $pdo->prepare('SELECT DATE(created_at), COUNT(*) FROM participants WHERE created_at >= ? GROUP BY DATE(created_at)');
$stmt->execute([$from->format('Y-m-d 00:00:00')]);
$perHari = [];
foreach ($stmt->fetchAll(PDO::FETCH_NUM) as [$d, $n]) {
    $perHari[$d] = (int) $n;
}
$data['harian'] = ['labels' => [], 'values' => []];
for ($d = $from; $d <= $today; $d = $d->modify('+1 day')) {
    $key = $d->format('Y-m-d');
    $data['harian']['labels'][] = $d->format('d/m');
    $data['harian']['values'][] = $perHari[$key] ?? 0;
}

// Kehadiran pada 10 sesi terakhir
$sesi = $pdo->query(
    "SELECT s.name, s.start_at,
            COALESCE(SUM(r.status = 'hadir'), 0), COALESCE(SUM(r.status = 'terlambat'), 0),
            COALESCE(SUM(r.status = 'izin'), 0), COALESCE(SUM(r.status = 'tidak_hadir'), 0)
     FROM attendance_sessions s
     LEFT JOIN attendance_records r ON r.session_id = s.id
     GROUP BY s.id
     ORDER BY s.start_at DESC, s.id DESC
     LIMIT 10"
)->fetchAll(PDO::FETCH_NUM);
$sesi = array_reverse($sesi);
$data['sesi'] = ['labels' => [], 'hadir' => [], 'terlambat' => [], 'izin' => [], 'tidak_hadir' => []];
foreach ($sesi as [$name, $start, $h, $t, $i, $a]) {
    $data['sesi']['labels'][]      = $name . ' (' . (new DateTimeImmutable($start))->format('d/m') . ')';
    $data['sesi']['hadir'][]       = (int) $h;
    $data['sesi']['terlambat'][]   = (int) $t;
    $data['sesi']['izin'][]        = (int) $i;
    $data['sesi']['tidak_hadir'][] = (int) $a;
}


// =====================================================================
// BAGIAN 2: MENU MANAJEMEN
// =====================================================================
$menu = [
    ['title' => 'Kelola peserta', 'desc' => 'Lihat, cari, dan verifikasi pendaftar.', 'href' => 'admin/peserta.php', 'permission' => 'participants.manage', 'icon' => 'bi-people'],
    ['title' => 'Kelola kegiatan', 'desc' => 'Atur kegiatan dan sesi absensinya.', 'href' => 'admin/kegiatan.php', 'permission' => 'events.manage', 'icon' => 'bi-calendar-event'],
    ['title' => 'Kelola lokasi', 'desc' => 'Tentukan titik dan radius tempat absensi.', 'href' => 'admin/lokasi.php', 'permission' => 'events.manage', 'icon' => 'bi-geo-alt'],
    ['title' => 'Laporan Excel', 'desc' => 'Unduh data peserta dan rekap kehadiran.', 'href' => 'admin/laporan.php', 'permission' => 'reports.view', 'icon' => 'bi-file-earmark-excel'],
    ['title' => 'Rekap absensi', 'desc' => 'Lihat kehadiran per sesi dan lakukan koreksi.', 'href' => 'admin/rekap.php', 'permission_any' => ['reports.view', 'attendance.correct'], 'icon' => 'bi-check2-square'],
    ['title' => 'Kelola panitia', 'desc' => 'Tambah akun panitia dan atur izin aksesnya.', 'href' => 'admin/panitia.php', 'admin_only' => true, 'icon' => 'bi-shield-lock'],
];
$menu = array_filter($menu, function ($m) use ($pdo, $user) {
    if (!empty($m['admin_only'])) return $user['role'] === 'admin';
    if (!empty($m['permission_any'])) return has_any_permission($pdo, $m['permission_any']);
    return has_permission($pdo, $m['permission']);
});

$pageTitle   = 'Dashboard Admin';
$pageScripts = ['assets/js/statistik.js?v=' . filemtime(__DIR__ . '/../assets/js/statistik.js')]; // Hanya load JS lokal di sini
require __DIR__ . '/../includes/header.php';
?>

<!-- Sapaan -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 fw-bold mb-0">Halo, <?= e($user['full_name']) ?>! 👋</h1>
</div>

<!-- 3 Kartu Statistik Utama -->
<div class="row g-4 mb-5">
    <div class="col-md-6 col-lg-4">
        <div class="stat-card bg-navy">
            <div>
                <div class="text-white-50 text-uppercase fw-bold small mb-1" style="letter-spacing: 1px;">Total Peserta</div>
                <div class="stat-number"><?= $totalPeserta ?></div>
            </div>
            <div class="icon-box"><i class="bi bi-people-fill"></i></div>
        </div>
    </div>
    <div class="col-md-6 col-lg-4">
        <div class="stat-card bg-yellow">
            <div>
                <div class="text-dark text-uppercase fw-bold small mb-1" style="opacity: 0.7; letter-spacing: 1px;">Menunggu Verifikasi</div>
                <div class="stat-number"><?= $statusCounts['pending'] ?></div>
            </div>
            <div class="icon-box"><i class="bi bi-hourglass-split"></i></div>
        </div>
    </div>
    <div class="col-md-6 col-lg-4">
        <div class="stat-card bg-red">
            <div>
                <div class="text-white-50 text-uppercase fw-bold small mb-1" style="letter-spacing: 1px;">Total Kegiatan</div>
                <div class="stat-number"><?= $jumlahKegiatan ?></div>
            </div>
            <div class="icon-box"><i class="bi bi-calendar-event"></i></div>
        </div>
    </div>
</div>

<!-- Bagian Grafik -->
<div id="chart-warning" class="alert alert-warning d-none" role="alert">
    Grafik gagal dimuat. Angka di kartu atas tetap benar.
</div>

<h5 class="mb-3 fw-bold text-secondary text-uppercase" style="letter-spacing: 1px; font-size: 0.85rem;">Analitik Data</h5>

<!-- Baris 1: Donut Charts -->
<div class="row g-4 mb-4">
    <!-- Grafik 1: Status Registrasi -->
    <div class="col-lg-4">
        <div class="card card-modern p-3 h-100 border-0 shadow-sm">
            <h6 class="fw-bold text-secondary text-uppercase mb-3" style="font-size: 0.75rem; letter-spacing: 1px;">Status Registrasi</h6>
            <div style="position: relative; height: 280px; width: 100%;">
                <canvas id="chart-status"></canvas>
            </div>
            <div id="chart-status-legend" class="chart-legend" role="list" aria-label="Legenda status registrasi"></div>
        </div>
    </div>
    
    <!-- Grafik 2: Jenis Kelamin -->
    <div class="col-lg-4">
        <div class="card card-modern p-3 h-100 border-0 shadow-sm">
            <h6 class="fw-bold text-secondary text-uppercase mb-3" style="font-size: 0.75rem; letter-spacing: 1px;">Jenis Kelamin</h6>
            <div style="position: relative; height: 280px; width: 100%;">
                <canvas id="chart-gender"></canvas>
            </div>
            <div id="chart-gender-legend" class="chart-legend" role="list" aria-label="Legenda jenis kelamin"></div>
        </div>
    </div>
    
    <!-- Grafik 3: Minat & Bakat (Diperbaiki) -->
    <div class="col-lg-4">
        <div class="card card-modern p-3 h-100 border-0 shadow-sm">
            <h6 class="fw-bold text-secondary text-uppercase mb-3" style="font-size: 0.75rem; letter-spacing: 1px;">Minat & Bakat</h6>
            <div style="position: relative; height: 280px; width: 100%;">
                <!-- ID diperbaiki menjadi chart-minat -->
                <canvas id="chart-minat"></canvas> 
            </div>
            <div id="chart-minat-legend" class="chart-legend" role="list" aria-label="Legenda minat dan bakat"></div>
        </div>
    </div>
</div>

<!-- Baris 2: Bar Charts -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card card-modern p-3 h-100 border-0 shadow-sm">
            <h6 class="fw-bold text-secondary text-uppercase mb-3" style="font-size: 0.75rem; letter-spacing: 1px;">Peserta Berdasarkan Program Studi</h6>
            <div style="position: relative; height: 250px; width: 100%;">
                <canvas id="chart-prodi"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card card-modern p-3 h-100 border-0 shadow-sm">
            <h6 class="fw-bold text-secondary text-uppercase mb-3" style="font-size: 0.75rem; letter-spacing: 1px;">Pendaftar 30 Hari Terakhir</h6>
            <div style="position: relative; height: 250px; width: 100%;">
                <canvas id="chart-harian"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Baris 3: Horizontal Bars -->
<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card card-modern p-3 h-100 border-0 shadow-sm">
            <h6 class="fw-bold text-secondary text-uppercase mb-3" style="font-size: 0.75rem; letter-spacing: 1px;">Top 10 Provinsi</h6>
            <div style="position: relative; height: 250px; width: 100%;">
                <canvas id="chart-provinsi"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card card-modern p-3 h-100 border-0 shadow-sm">
            <h6 class="fw-bold text-secondary text-uppercase mb-3" style="font-size: 0.75rem; letter-spacing: 1px;">Top 10 Kabupaten/Kota</h6>
            <div style="position: relative; height: 250px; width: 100%;">
                <canvas id="chart-kabupaten"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Baris 4: Stacked Bar -->
<div class="row g-4 mb-5">
    <div class="col-12">
        <div class="card card-modern p-3 border-0 shadow-sm">
            <h6 class="fw-bold text-secondary text-uppercase mb-3" style="font-size: 0.75rem; letter-spacing: 1px;">Kehadiran 10 Sesi Terakhir</h6>
            <div style="position: relative; height: 320px; width: 100%;">
                <canvas id="chart-sesi"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Menu Manajemen -->
<h5 class="mb-3 fw-bold text-secondary text-uppercase" style="letter-spacing: 1px; font-size: 0.85rem;">Menu Manajemen</h5>
<div class="row g-3 mb-5">
    <?php foreach ($menu as $item): ?>
        <div class="col-md-6 col-xl-4">
            <a href="<?= e(url($item['href'])) ?>" class="card card-modern h-100 text-decoration-none p-2 border-0 shadow-sm">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="bg-light rounded p-3 text-primary" style="background: #f0f4ff !important;">
                        <i class="bi <?= e($item['icon']) ?> fs-3"></i>
                    </div>
                    <div>
                        <div class="fw-bold text-dark fs-6 mb-1"><?= e($item['title']) ?></div>
                        <div class="text-secondary small"><?= e($item['desc']) ?></div>
                    </div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<!-- SCRIPT DATA JSON -->
<script type="application/json" id="stat-data">
    <?= json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>
</script>

<!-- 1. Load Chart.js Utama -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js"></script>

<!-- 2. Load Plugin Datalabels (WAJIB ADA AGAR ANGKA MUNCUL) -->
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0/dist/chartjs-plugin-datalabels.min.js"></script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
