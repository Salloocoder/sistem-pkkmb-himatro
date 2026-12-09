<?php
// peserta/profil.php — Halaman profil peserta dan ubah kata sandi
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';

require_role(['peserta']);
$user = current_user();

// Ambil data peserta lengkap
$stmt = $pdo->prepare(
    'SELECT p.nim, p.whatsapp, p.gender, p.province_name, p.regency_name, sp.name AS prodi
     FROM participants p
     JOIN study_programs sp ON sp.id = p.study_program_id
     WHERE p.user_id = ?'
);
$stmt->execute([$user['id']]);
$me = $stmt->fetch();

$errors = [];
$success = false;

// Proses ubah kata sandi
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid(post_str('csrf_token'))) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman.';
    }

    $current_password = post_str('current_password', false);
    $new_password     = post_str('new_password', false);
    $confirm_password = post_str('confirm_password', false);

    if (!$errors) {
        // Ambil hash password dari DB
        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $hash = $stmt->fetchColumn();

        if (!password_verify($current_password, $hash)) {
            $errors[] = 'Kata sandi saat ini salah.';
        } elseif (strlen($new_password) < 8) {
            $errors[] = 'Kata sandi baru minimal 8 karakter.';
        } elseif (strlen($new_password) > 72) {
            $errors[] = 'Kata sandi baru maksimal 72 karakter.';
        } elseif ($new_password !== $confirm_password) {
            $errors[] = 'Konfirmasi kata sandi baru tidak sama.';
        } else {
            // Simpan password baru
            $newHash = password_hash($new_password, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([$newHash, $user['id']]);
            $success = true;
        }
    }
}

$pageTitle = 'Profil Saya';
require __DIR__ . '/../includes/header.php';
?>
<div class="row g-4">
    <!-- Kolom Kiri: Kartu Identitas -->
    <div class="col-lg-5">
        <div class="card card-modern h-100">
            <div class="card-body p-4 text-center">
                <div class="bg-primary text-white rounded-circle d-inline-flex align-items-center justify-content-center mb-3 shadow" style="width: 100px; height: 100px;">
                    <i class="bi bi-person-fill display-4"></i>
                </div>
                <h3 class="fw-bold mb-1"><?= e($user['full_name']) ?></h3>
                <p class="text-secondary small mb-4"><?= e($user['email']) ?></p>
                
                <?php if ($me): ?>
                    <div class="text-start bg-light p-3 rounded">
                        <div class="mb-2">
                            <div class="text-muted small">NIM</div>
                            <div class="fw-bold"><?= e($me['nim']) ?></div>
                        </div>
                        <div class="mb-2">
                            <div class="text-muted small">Program Studi</div>
                            <div class="fw-bold"><?= e($me['prodi']) ?></div>
                        </div>
                        <div class="mb-2">
                            <div class="text-muted small">Jenis Kelamin</div>
                            <div class="fw-bold"><?= $me['gender'] === 'L' ? 'Laki-laki' : 'Perempuan' ?></div>
                        </div>
                        <div class="mb-2">
                            <div class="text-muted small">WhatsApp</div>
                            <div class="fw-bold"><?= e($me['whatsapp'] ?? '-') ?></div>
                        </div>
                        <div>
                            <div class="text-muted small">Asal Daerah</div>
                            <div class="fw-bold"><?= e($me['regency_name'] ?? '-') ?>, <?= e($me['province_name'] ?? '-') ?></div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Kolom Kanan: Ubah Kata Sandi -->
    <div class="col-lg-7">
        <div class="card card-modern">
            <div class="card-body p-4">
                <h4 class="fw-bold mb-4"><i class="bi bi-shield-lock text-primary me-2"></i>Keamanan Akun</h4>

                <?php if ($success): ?>
                    <div class="alert alert-success border-0 shadow-sm">
                        <i class="bi bi-check-circle-fill me-2"></i> Kata sandi berhasil diperbarui!
                    </div>
                <?php endif; ?>

                <?php if ($errors): ?>
                    <div class="alert alert-danger border-0 shadow-sm">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(url('peserta/profil.php')) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                    <div class="mb-3">
                        <label for="current_password" class="form-label">Kata Sandi Saat Ini</label>
                        <input type="password" class="form-control" id="current_password" name="current_password" required autocomplete="current-password">
                    </div>

                    <hr class="my-4 text-muted">

                    <div class="mb-3">
                        <label for="new_password" class="form-label">Kata Sandi Baru</label>
                        <input type="password" class="form-control" id="new_password" name="new_password" required minlength="8" maxlength="72" autocomplete="new-password">
                        <div class="form-text">Minimal 8 karakter, maksimal 72 karakter.</div>
                    </div>

                    <div class="mb-4">
                        <label for="confirm_password" class="form-label">Ulangi Kata Sandi Baru</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required minlength="8" maxlength="72" autocomplete="new-password">
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-bold">
                        <i class="bi bi-save me-2"></i> Simpan Kata Sandi Baru
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>