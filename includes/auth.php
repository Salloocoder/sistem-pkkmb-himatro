<?php
// includes/auth.php — status login dan pembatasan halaman berdasarkan peran
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/helpers.php';

/**
 * Bangun alamat dari awalan BASE_URL. Pakai: url('login.php')
 */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

/**
 * Data pengguna yang sedang login, atau null kalau belum login.
 */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Halaman awal untuk tiap peran.
 */
function role_home(string $role): string
{
    return $role === 'peserta' ? url('peserta/index.php') : url('admin/index.php');
}

/**
 * Halaman ini hanya untuk yang sudah login.
 */
function require_login(): void
{
    if (!current_user()) {
        flash_set('warning', 'Silakan masuk terlebih dahulu.');
        redirect(url('login.php'));
    }
}

/**
 * Tampilkan halaman penolakan akses yang tetap berada di dalam dashboard.
 */
function render_access_denied(string $message): void
{
    http_response_code(403);
    $pageTitle = 'Akses Terbatas';
    require __DIR__ . '/header.php';
    ?>
    <section class="access-denied" role="alert">
        <div class="access-denied-card">
            <div class="access-denied-icon" aria-hidden="true">
                <i class="bi bi-lightning-charge-fill"></i>
            </div>
            <span class="access-denied-label">Peringatan · Akses Terbatas</span>
            <h1 class="h3 fw-bold mt-2 mb-3">Anda tidak memiliki akses</h1>
            <p class="text-secondary mb-4"><?= e($message) ?></p>
            <a href="<?= e(role_home(current_user()['role'])) ?>" class="btn btn-primary rounded-pill px-4">
                <i class="bi bi-arrow-left me-2"></i>Kembali ke Dashboard
            </a>
        </div>
    </section>
    <?php
    require __DIR__ . '/footer.php';
}

/**
 * Halaman ini hanya untuk peran tertentu. Contoh: require_role(['admin', 'panitia'])
 */
function require_role(array $roles): void
{
    require_login();

    if (!in_array(current_user()['role'], $roles, true)) {
        render_access_denied(
            'Halaman ini hanya dapat diakses oleh Admin. Silakan kembali ke dashboard atau hubungi Admin jika Anda memerlukan akses.'
        );
        exit;
    }
}

/**
 * Apakah pengguna yang login punya izin tertentu? Contoh: has_permission($pdo, 'participants.manage')
 *  - admin lolos semua pemeriksaan
 *  - panitia lolos hanya kalau ada baris izin untuknya di user_permissions
 *  - peserta (atau yang belum login) tidak pernah lolos
 */
function has_permission(PDO $pdo, string $code): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    if ($user['role'] === 'admin') {
        return true;
    }
    if ($user['role'] !== 'panitia') {
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT 1
         FROM user_permissions up
         JOIN permissions p ON p.id = up.permission_id
         WHERE up.user_id = ? AND p.code = ?
         LIMIT 1'
    );
    $stmt->execute([$user['id'], $code]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Halaman ini hanya untuk yang punya izin tertentu.
 */
function require_permission(PDO $pdo, string $code): void
{
    require_login();

    if (!has_permission($pdo, $code)) {
        render_access_denied(
            'Akun Anda belum memiliki izin yang diperlukan untuk membuka halaman ini. Hubungi Admin jika Anda merasa akses ini diperlukan.'
        );
        exit;
    }
}