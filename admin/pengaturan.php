<?php
// admin/pengaturan.php — Konfigurasi Sistem
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';

require_role(['admin']); // Hanya Admin yang boleh ubah pengaturan
$user = current_user();

$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid(post_str('csrf_token'))) {
        $errors[] = 'Sesi formulir tidak valid.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            
            // Daftar setting yang diizinkan untuk diubah (whitelist)
            $allowedKeys = ['gps_accuracy_max_m', 'late_tolerance_minutes', 'default_radius_m'];
            
            foreach ($allowedKeys as $key) {
                $newVal = post_str($key);
                if ($newVal === '') continue;

                // Ambil nilai lama untuk audit log
                $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
                $stmt->execute([$key]);
                $oldVal = $stmt->fetchColumn();

                if ($oldVal !== $newVal) {
                    // Update
                    $pdo->prepare('UPDATE settings SET setting_value = ?, updated_by = ?, updated_at = NOW() WHERE setting_key = ?')
                        ->execute([$newVal, $user['id'], $key]);

                    // Audit Log
                    $pdo->prepare(
                        'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address)
                         VALUES (?, ?, ?, ?, ?, ?, ?)'
                    )->execute([
                        $user['id'], 'setting.update', 'settings', 0, // record_id 0 untuk global setting
                        json_encode([$key => $oldVal]),
                        json_encode([$key => $newVal]),
                        $_SERVER['REMOTE_ADDR'] ?? null,
                    ]);
                }
            }
            $pdo->commit();
            $success = true;
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Gagal menyimpan pengaturan: ' . $ex->getMessage();
        }
    }
}

// Ambil semua pengaturan yang ada di database
$settings = [];
foreach ($pdo->query('SELECT setting_key, setting_value, description FROM settings') as $row) {
    $settings[$row['setting_key']] = $row;
}

$pageTitle = 'Pengaturan Sistem';
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-4">
    <a href="<?= e(role_home($user['role'])) ?>" class="btn btn-light btn-sm rounded-pill shadow-sm px-3 text-primary fw-bold text-decoration-none">
        <i class="bi bi-arrow-left me-1"></i> Kembali ke Dashboard
    </a>
</div>

<div class="card card-modern mx-auto shadow-sm" style="max-width: 700px;">
    <div class="card-body p-4">
        <h1 class="h4 fw-bold mb-1">Pengaturan Sistem</h1>
        <p class="text-secondary small mb-4">Konfigurasi parameter PKKMB. Perubahan akan langsung diterapkan ke seluruh sistem.</p>

        <?php if ($success): ?>
            <div class="alert alert-success"><i class="bi bi-check-circle-fill me-2"></i> Pengaturan berhasil disimpan.</div>
        <?php endif; ?>
        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <?php foreach ($errors as $e): ?><div><?= e($e) ?></div><?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="mb-4">
                <label class="form-label fw-bold">Batas Akurasi GPS (Meter)</label>
                <input type="number" class="form-control" name="gps_accuracy_max_m" 
                       value="<?= e($settings['gps_accuracy_max_m']['setting_value'] ?? '40') ?>" required>
                <div class="form-text">Tolak absensi jika akurasi GPS lebih buruk dari angka ini.</div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-bold">Radius Default Lokasi (Meter)</label>
                <input type="number" class="form-control" name="default_radius_m" 
                       value="<?= e($settings['default_radius_m']['setting_value'] ?? '40') ?>" required>
                <div class="form-text">Radius bawaan saat membuat lokasi baru.</div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-bold">Toleransi Keterlambatan (Menit)</label>
                <input type="number" class="form-control" name="late_tolerance_minutes" 
                       value="<?= e($settings['late_tolerance_minutes']['setting_value'] ?? '15') ?>" required>
                <div class="form-text">Batas waktu (dalam menit) sebelum status berubah menjadi "Terlambat".</div>
            </div>

            <button type="submit" class="btn btn-primary w-100 py-2 fw-bold"><i class="bi bi-save me-2"></i> Simpan Pengaturan</button>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>