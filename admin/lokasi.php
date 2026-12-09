<?php
// admin/lokasi.php — daftar lokasi absensi (izin: events.manage)
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';

require_permission($pdo, 'events.manage');
$user = current_user();

// Tampilkan angka desimal tanpa nol di belakang: 40.00 -> 40, 0.5435000 -> 0.5435
$fmt = fn($v, int $dec): string => rtrim(rtrim(number_format((float) $v, $dec, '.', ''), '0'), '.');

// ---------- Hapus lokasi (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = url('admin/lokasi.php');

    if (!csrf_valid(post_str('csrf_token'))) {
        flash_set('danger', 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.');
        redirect($back);
    }

    $id = (int) post_str('location_id');
    if ($id < 1) {
        flash_set('danger', 'Permintaan tidak valid.');
        redirect($back);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT id, name, latitude, longitude, radius_m FROM locations WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $loc = $stmt->fetch();
        if (!$loc) {
            $pdo->rollBack();
            flash_set('danger', 'Lokasi tidak ditemukan.');
            redirect($back);
        }

        // Lokasi yang sudah dipakai sesi absensi tidak boleh dihapus: riwayat absensinya akan rusak.
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM attendance_sessions WHERE location_id = ?');
        $stmt->execute([$id]);
        $dipakai = (int) $stmt->fetchColumn();
        if ($dipakai > 0) {
            $pdo->rollBack();
            flash_set('warning', 'Lokasi "' . $loc['name'] . '" masih dipakai ' . $dipakai . ' sesi absensi, jadi tidak bisa dihapus.');
            redirect($back);
        }

        $pdo->prepare('DELETE FROM locations WHERE id = ?')->execute([$id]);
        $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $user['id'], 'location.delete', 'locations', $id,
            json_encode(['name' => $loc['name'], 'latitude' => $fmt($loc['latitude'], 7),
                         'longitude' => $fmt($loc['longitude'], 7), 'radius_m' => $fmt($loc['radius_m'], 2)]),
            null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);

        $pdo->commit();
        flash_set('success', 'Lokasi "' . $loc['name'] . '" dihapus.');
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // 23000 = ada sesi yang baru saja memakai lokasi ini (dijaga oleh FK).
        if ($ex->getCode() === '23000') {
            flash_set('warning', 'Lokasi baru saja dipakai sebuah sesi absensi, jadi tidak bisa dihapus.');
        } else {
            error_log($ex->getMessage());
            flash_set('danger', 'Terjadi kesalahan di server. Lokasi belum dihapus.');
        }
    }
    redirect($back);
}

// ---------- Daftar ----------
$rows = $pdo->query(
    'SELECT l.id, l.name, l.latitude, l.longitude, l.radius_m, COUNT(s.id) AS sesi
     FROM locations l
     LEFT JOIN attendance_sessions s ON s.location_id = l.id
     GROUP BY l.id
     ORDER BY l.name'
)->fetchAll();

$flash     = flash_get();
$pageTitle = 'Kelola lokasi';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4">
    <a href="<?= e(role_home($user['role'])) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
        <i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard
    </a>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="h4 page-title mb-0">Kelola lokasi</h1>
    <a href="<?= e(url('admin/lokasi_form.php')) ?>" class="btn btn-primary btn-sm">Tambah lokasi</a>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
<?php endif; ?>

<div class="card content-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-uppercase">
                    <th>Nama lokasi</th>
                    <th>Koordinat</th>
                    <th>Radius</th>
                    <th>Sesi</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <?php
                $lat = $fmt($r['latitude'], 7);
                $lng = $fmt($r['longitude'], 7);
                $osm = 'https://www.openstreetmap.org/?mlat=' . rawurlencode($lat) . '&mlon=' . rawurlencode($lng)
                     . '#map=18/' . rawurlencode($lat) . '/' . rawurlencode($lng);
                ?>
                <tr>
                    <td class="fw-semibold"><?= e($r['name']) ?></td>
                    <td>
                        <span class="small"><?= e($lat) ?>, <?= e($lng) ?></span><br>
                        <a class="small" href="<?= e($osm) ?>" target="_blank" rel="noopener">Lihat di peta</a>
                    </td>
                    <td><?= e($fmt($r['radius_m'], 2)) ?> m</td>
                    <td><?= (int) $r['sesi'] ?></td>
                    <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-primary"
                           href="<?= e(url('admin/lokasi_form.php?id=' . (int) $r['id'])) ?>">Ubah</a>
                        <form method="post" action="<?= e(url('admin/lokasi.php')) ?>" class="d-inline"
                              onsubmit="return confirm('Hapus lokasi <?= e(addslashes($r['name'])) ?>?');">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="location_id" value="<?= (int) $r['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada lokasi. Tambahkan lokasi pertama.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
