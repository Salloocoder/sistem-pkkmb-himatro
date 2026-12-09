<?php
// login.php — masuk untuk semua peran
require __DIR__ . '/config/database.php';
require __DIR__ . '/includes/auth.php';

// Sudah login: tidak perlu melihat form lagi.
if (current_user()) {
    redirect(role_home(current_user()['role']));
}

// Hash cadangan (hasil bcrypt dari teks acak). Dipakai saat email tidak ditemukan,
// supaya waktu respons tetap mirip dan orang luar tidak bisa menebak email mana yang terdaftar.
const DUMMY_HASH = '$2y$10$.6KuP5dxlYuxxNxtkThieuuDvipbR6lfpxwkh1CsjsXIETUF/wdcW';

$errors = [];
$email  = '';
$flash  = flash_get();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_valid(post_str('csrf_token'))) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    }

    $email    = mb_strtolower(post_str('email'));
    $password = post_str('password', false);

    if (!$errors && ($email === '' || $password === '')) {
        $errors[] = 'Email dan kata sandi wajib diisi.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            'SELECT id, full_name, email, password_hash, role, is_active FROM users WHERE email = ?'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch(); // false jika email tidak ada

        // Selalu jalankan password_verify, walau emailnya tidak ada.
        $hash  = $user ? $user['password_hash'] : DUMMY_HASH;
        $valid = password_verify($password, $hash) && $user !== false;

        if (!$valid) {
            // Pesan sama untuk email salah maupun kata sandi salah.
            $errors[] = 'Email atau kata sandi salah.';
        } elseif (!(int) $user['is_active']) {
            $errors[] = 'Akun Anda dinonaktifkan. Hubungi panitia.';
        } else {
            // Login berhasil: ganti ID session supaya session lama tidak bisa dipakai ulang (session fixation).
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'        => (int) $user['id'],
                'full_name' => $user['full_name'],
                'email'     => $user['email'],
                'role'      => $user['role'],
            ];
            redirect(role_home($user['role']));
        }
    }
}

$pageTitle = 'Masuk';
$pageScripts = ['assets/js/password-toggle.js'];
require __DIR__ . '/includes/header.php';
?>
<div class="card register-card login-card mx-auto">
    <div class="register-header">
        <h1 class="page-title">MASUK</h1>
        <p class="mb-0">Gunakan email dan kata sandi akun PKKMB Anda.</p>
    </div>
    <div class="card-body p-4 p-md-5">

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="alert alert-danger" role="alert">
                <?php foreach ($errors as $error): ?>
                    <div><?= e($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <section class="registration-section">
            <div class="registration-section-heading">
                <span class="registration-step"><i class="bi bi-person-circle" aria-hidden="true"></i></span>
                <div>
                    <h2>Data Akun</h2>
                    <p>Masukkan email dan kata sandi untuk melanjutkan.</p>
                </div>
            </div>

            <form class="registration-form" method="post" action="<?= e(url('login.php')) ?>">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <div class="mb-3">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" class="form-control" id="email" name="email"
                           value="<?= e($email) ?>" required autofocus autocomplete="email">
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label">Kata sandi</label>
                    <div class="input-group password-input-group">
                        <input type="password" class="form-control" id="password" name="password"
                               required autocomplete="current-password">
                        <button class="btn btn-outline-secondary password-toggle" type="button"
                                aria-label="Tampilkan kata sandi" aria-pressed="false" aria-controls="password">
                            <i class="bi bi-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100 register-submit">
                    Masuk <i class="bi bi-arrow-right ms-2" aria-hidden="true"></i>
                </button>
            </form>
        </section>

        <div class="login-divider"><span>atau</span></div>

        <a href="<?= e(url('google_login.php')) ?>" class="btn btn-google-login w-100 fw-bold py-2">
            <i class="bi bi-google me-2" aria-hidden="true"></i> Masuk dengan Google
        </a>

        <p class="register-login-prompt text-center mb-0">
            Belum punya akun? <a href="<?= e(url('register.php')) ?>">Daftar</a>
        </p>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
