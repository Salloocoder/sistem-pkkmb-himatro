<?php
// admin/lokasi_form.php — tambah atau ubah lokasi absensi, dengan peta (izin: events.manage)
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';

require_permission($pdo, 'events.manage');
$user = current_user();

$id     = ctype_digit(get_str('id')) ? (int) get_str('id') : 0;
$isEdit = $id > 0;

// Tampilkan angka desimal tanpa nol di belakang: 40.00 -> 40, 0.5435000 -> 0.5435
$fmt = fn($v, int $dec): string => rtrim(rtrim(number_format((float) $v, $dec, '.', ''), '0'), '.');

// Radius bawaan untuk lokasi baru diambil dari tabel settings.
$defaultRadius = (float) ($pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'default_radius_m'")->fetchColumn() ?: 40);

const RADIUS_MIN = 5;
const RADIUS_MAX = 500;

$errors   = [];
$existing = null;
$old      = ['name' => '', 'latitude' => '', 'longitude' => '', 'radius_m' => $fmt($defaultRadius, 2)];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT id, name, latitude, longitude, radius_m FROM locations WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        http_response_code(404);
        exit('Lokasi tidak ditemukan.');
    }
    $old = [
        'name'      => $existing['name'],
        'latitude'  => $fmt($existing['latitude'], 7),
        'longitude' => $fmt($existing['longitude'], 7),
        'radius_m'  => $fmt($existing['radius_m'], 2),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_valid(post_str('csrf_token'))) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    }

    // Koma desimal ("0,5435") diterima dan diubah menjadi titik.
    $old = [
        'name'      => post_str('name'),
        'latitude'  => str_replace(',', '.', post_str('latitude')),
        'longitude' => str_replace(',', '.', post_str('longitude')),
        'radius_m'  => str_replace(',', '.', post_str('radius_m')),
    ];

    // Nama
    if ($old['name'] === '') {
        $errors[] = 'Nama lokasi wajib diisi.';
    } elseif (mb_strlen($old['name']) > 100) {
        $errors[] = 'Nama lokasi maksimal 100 karakter.';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM locations WHERE name = ? AND id <> ?');
        $stmt->execute([$old['name'], $id]);
        if ($stmt->fetch()) {
            $errors[] = 'Nama lokasi ini sudah dipakai.';
        }
    }

    // Koordinat: angka, dalam rentang bumi. Titik (0, 0) hampir pasti kesalahan isian.
    $lat = is_numeric($old['latitude'])  ? (float) $old['latitude']  : null;
    $lng = is_numeric($old['longitude']) ? (float) $old['longitude'] : null;
    if ($lat === null || $lat < -90 || $lat > 90) {
        $errors[] = 'Lintang harus berupa angka antara -90 dan 90.';
    }
    if ($lng === null || $lng < -180 || $lng > 180) {
        $errors[] = 'Bujur harus berupa angka antara -180 dan 180.';
    }
    if ($lat !== null && $lng !== null && $lat == 0 && $lng == 0) {
        $errors[] = 'Koordinat 0, 0 tidak valid. Pilih titik di peta.';
    }

    // Radius
    $radius = is_numeric($old['radius_m']) ? (float) $old['radius_m'] : null;
    if ($radius === null || $radius < RADIUS_MIN || $radius > RADIUS_MAX) {
        $errors[] = 'Radius harus berupa angka antara ' . RADIUS_MIN . ' dan ' . RADIUS_MAX . ' meter.';
    }

    if (!$errors) {
        // Format sesuai kolom DECIMAL: lintang/bujur 7 angka desimal, radius 2 angka desimal.
        $latDb    = number_format($lat, 7, '.', '');
        $lngDb    = number_format($lng, 7, '.', '');
        $radiusDb = number_format($radius, 2, '.', '');

        try {
            $pdo->beginTransaction();

            if ($isEdit) {
                $before = [
                    'name'      => $existing['name'],
                    'latitude'  => $fmt($existing['latitude'], 7),
                    'longitude' => $fmt($existing['longitude'], 7),
                    'radius_m'  => $fmt($existing['radius_m'], 2),
                ];
                $pdo->prepare('UPDATE locations SET name = ?, latitude = ?, longitude = ?, radius_m = ? WHERE id = ?')
                    ->execute([$old['name'], $latDb, $lngDb, $radiusDb, $id]);
                $locationId = $id;
            } else {
                $before = null;
                $pdo->prepare('INSERT INTO locations (name, latitude, longitude, radius_m) VALUES (?, ?, ?, ?)')
                    ->execute([$old['name'], $latDb, $lngDb, $radiusDb]);
                $locationId = (int) $pdo->lastInsertId();
            }

            $after = [
                'name'      => $old['name'],
                'latitude'  => $fmt($latDb, 7),
                'longitude' => $fmt($lngDb, 7),
                'radius_m'  => $fmt($radiusDb, 2),
            ];
            $pdo->prepare(
                'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $user['id'],
                $isEdit ? 'location.update' : 'location.create',
                'locations',
                $locationId,
                $before === null ? null : json_encode($before),
                json_encode($after),
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);

            $pdo->commit();
            flash_set('success', $isEdit ? 'Lokasi diperbarui.' : 'Lokasi ditambahkan.');
            redirect(url('admin/lokasi.php'));

        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($ex->getMessage());
            $errors[] = 'Terjadi kesalahan di server. Data belum disimpan.';
        }
    }
}

// Pusat peta: titik lokasi bila ada, jika tidak Kota Gorontalo.
$hasPoint  = is_numeric($old['latitude']) && is_numeric($old['longitude']);
$mapLat    = $hasPoint ? (float) $old['latitude']  : 0.5435;
$mapLng    = $hasPoint ? (float) $old['longitude'] : 123.0568;

$pageTitle   = $isEdit ? 'Ubah lokasi' : 'Tambah lokasi';
$pageScripts = ['assets/js/lokasi-peta.js'];
require __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">

<div class="mb-3">
    <a href="<?= e(url('admin/lokasi.php')) ?>" class="btn-back">
        <i class="bi bi-arrow-left"></i><span>Kelola lokasi</span>
    </a>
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

        <form method="post" action="<?= e(url('admin/lokasi_form.php' . ($isEdit ? '?id=' . $id : ''))) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="mb-3">
                <label for="name" class="form-label">Nama lokasi</label>
                <input type="text" class="form-control" id="name" name="name"
                       value="<?= e($old['name']) ?>" maxlength="100" required
                       placeholder="Contoh: Aula Fakultas Teknik">
            </div>

            <div class="mb-2">
                <span class="form-label d-block">Titik pusat</span>
                <div id="map" style="height: 320px; border-radius: .5rem; border: 1px solid #d5dde8;"
                     data-lat="<?= e((string) $mapLat) ?>" data-lng="<?= e((string) $mapLng) ?>"
                     data-has-point="<?= $hasPoint ? '1' : '0' ?>"></div>
                <div class="form-text">Klik peta atau geser penanda untuk menentukan titik pusat. Lingkaran biru menunjukkan area absensi.</div>
                <div id="map-message" class="text-danger small mt-1 d-none" role="alert"></div>
            </div>

            <div class="d-flex flex-wrap gap-2 mb-3">
                <button type="button" id="btn-my-location" class="btn btn-outline-primary btn-sm">Pakai lokasi saya</button>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-sm-6">
                    <label for="latitude" class="form-label">Lintang</label>
                    <input type="text" class="form-control" id="latitude" name="latitude" inputmode="decimal"
                           value="<?= e($old['latitude']) ?>" required>
                </div>
                <div class="col-sm-6">
                    <label for="longitude" class="form-label">Bujur</label>
                    <input type="text" class="form-control" id="longitude" name="longitude" inputmode="decimal"
                           value="<?= e($old['longitude']) ?>" required>
                </div>
            </div>

            <div class="mb-4">
                <label for="radius_m" class="form-label">Radius (meter)</label>
                <input type="text" class="form-control" id="radius_m" name="radius_m" inputmode="decimal"
                       value="<?= e($old['radius_m']) ?>" required>
                <div class="form-text">
                    Diisi <?= RADIUS_MIN ?>&ndash;<?= RADIUS_MAX ?> meter. Patokannya: jarak dari titik pusat ke sudut terjauh
                    area duduk, ditambah sekitar 20 m untuk kesalahan GPS di dalam ruangan.
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-fill">Simpan</button>
                <a href="<?= e(url('admin/lokasi.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
