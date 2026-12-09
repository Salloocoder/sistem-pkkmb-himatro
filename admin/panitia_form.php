<?php
// admin/panitia_form.php — tambah atau ubah akun panitia beserta izinnya (hanya Admin)
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';

require_role(['admin']);
$admin = current_user();

$id     = ctype_digit(get_str('id')) ? (int) get_str('id') : 0;
$isEdit = $id > 0;

// Semua izin yang tersedia: [id => kode] untuk validasi, dan daftar lengkap untuk kotak centang.
$perms   = $pdo->query('SELECT id, code, description FROM permissions ORDER BY code')->fetchAll();
$permMap = array_column($perms, 'code', 'id');

$errors    = [];
$old       = ['full_name' => '', 'email' => '', 'is_active' => '1'];
$existing  = null;
$currentIds = [];   // izin yang saat ini dimiliki (dari database)

if ($isEdit) {
    // Hanya akun berperan panitia yang bisa dibuka di sini. Id akun Admin atau peserta ditolak.
    $stmt = $pdo->prepare("SELECT id, full_name, email, is_active FROM users WHERE id = ? AND role = 'panitia'");
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        http_response_code(404);
        exit('Akun panitia tidak ditemukan.');
    }
    $old = [
        'full_name' => $existing['full_name'],
        'email'     => $existing['email'],
        'is_active' => (string) (int) $existing['is_active'],
    ];

    $stmt = $pdo->prepare('SELECT permission_id FROM user_permissions WHERE user_id = ?');
    $stmt->execute([$id]);
    $currentIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}
$selected = $currentIds;

// Ubah daftar id izin menjadi daftar kode yang terurut (untuk dicatat di audit log).
$toCodes = function (array $ids) use ($permMap): array {
    $codes = array_map(fn($i) => $permMap[$i], $ids);
    sort($codes);
    return $codes;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_valid(post_str('csrf_token'))) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman, lalu coba lagi.';
    }

    $old = [
        'full_name' => post_str('full_name'),
        'email'     => mb_strtolower(post_str('email')),
        'is_active' => $isEdit ? (post_str('is_active') === '1' ? '1' : '0') : '1',
    ];
    $password = post_str('password', false);

    // Izin yang dicentang: hanya id yang benar-benar ada di tabel permissions yang diterima.
    $raw      = $_POST['permissions'] ?? [];
    $selected = [];
    if (is_array($raw)) {
        foreach ($raw as $value) {
            if (is_string($value) && ctype_digit($value) && isset($permMap[(int) $value])) {
                $selected[] = (int) $value;
            }
        }
    }
    $selected = array_values(array_unique($selected));

    // Validasi
    if ($old['full_name'] === '') {
        $errors[] = 'Nama lengkap wajib diisi.';
    } elseif (mb_strlen($old['full_name']) > 100) {
        $errors[] = 'Nama lengkap maksimal 100 karakter.';
    }

    if ($old['email'] === '') {
        $errors[] = 'Email wajib diisi.';
    } elseif (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 100) {
        $errors[] = 'Format email tidak valid.';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
        $stmt->execute([$old['email'], $id]);
        if ($stmt->fetch()) {
            $errors[] = 'Email ini sudah dipakai akun lain.';
        }
    }

    if (!$isEdit && $password === '') {
        $errors[] = 'Kata sandi awal wajib diisi.';
    } elseif ($password !== '' && strlen($password) < 8) {
        $errors[] = 'Kata sandi minimal 8 karakter.';
    } elseif (strlen($password) > 72) {
        $errors[] = 'Kata sandi maksimal 72 karakter.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            if ($isEdit) {
                $before = [
                    'full_name'   => $existing['full_name'],
                    'email'       => $existing['email'],
                    'is_active'   => (int) $existing['is_active'],
                    'permissions' => $toCodes($currentIds),
                ];

                $sql  = 'UPDATE users SET full_name = ?, email = ?, is_active = ?';
                $args = [$old['full_name'], $old['email'], (int) $old['is_active']];
                if ($password !== '') {
                    $sql   .= ', password_hash = ?';
                    $args[] = password_hash($password, PASSWORD_DEFAULT);
                }
                $sql   .= " WHERE id = ? AND role = 'panitia'";
                $args[] = $id;
                $pdo->prepare($sql)->execute($args);
                $userId = $id;
            } else {
                $before = null;
                // Peran selalu 'panitia' dari kode ini. Nilai dari form tidak pernah dipakai untuk peran.
                $pdo->prepare(
                    "INSERT INTO users (full_name, email, password_hash, role, is_active) VALUES (?, ?, ?, 'panitia', 1)"
                )->execute([$old['full_name'], $old['email'], password_hash($password, PASSWORD_DEFAULT)]);
                $userId = (int) $pdo->lastInsertId();
            }

            // Sinkronkan izin: hapus semua izin lama akun ini, lalu isi sesuai yang dicentang sekarang.
            $pdo->prepare('DELETE FROM user_permissions WHERE user_id = ?')->execute([$userId]);
            $insert = $pdo->prepare('INSERT INTO user_permissions (user_id, permission_id) VALUES (?, ?)');
            foreach ($selected as $permissionId) {
                $insert->execute([$userId, $permissionId]);
            }

            // Catat ke audit log. Kata sandi tidak pernah dicatat, hanya fakta bahwa kata sandi diganti.
            $after = [
                'full_name'   => $old['full_name'],
                'email'       => $old['email'],
                'is_active'   => (int) $old['is_active'],
                'permissions' => $toCodes($selected),
            ];
            if ($isEdit && $password !== '') {
                $after['password_changed'] = true;
            }
            $pdo->prepare(
                'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $admin['id'],
                $isEdit ? 'panitia.update' : 'panitia.create',
                'users',
                $userId,
                $before === null ? null : json_encode($before),
                json_encode($after),
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);

            $pdo->commit();
            flash_set('success', $isEdit ? 'Akun panitia diperbarui.' : 'Akun panitia ditambahkan.');
            redirect(url('admin/panitia.php'));

        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($ex->getCode() === '23000') {
                $errors[] = 'Email ini sudah dipakai akun lain.';
            } else {
                error_log($ex->getMessage());
                $errors[] = 'Terjadi kesalahan di server. Data belum disimpan.';
            }
        }
    }
}

$pageTitle = $isEdit ? 'Ubah panitia' : 'Tambah panitia';
$action    = url('admin/panitia_form.php' . ($isEdit ? '?id=' . $id : ''));
require __DIR__ . '/../includes/header.php';
?>
<div class="mb-3">
    <a href="<?= e(url('admin/panitia.php')) ?>" class="btn-back">
        <i class="bi bi-arrow-left"></i><span>Kelola panitia</span>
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

        <form method="post" action="<?= e($action) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="mb-3">
                <label for="full_name" class="form-label">Nama lengkap</label>
                <input type="text" class="form-control" id="full_name" name="full_name"
                       value="<?= e($old['full_name']) ?>" maxlength="100" required>
            </div>

            <div class="mb-3">
                <label for="email" class="form-label">Email</label>
                <input type="email" class="form-control" id="email" name="email"
                       value="<?= e($old['email']) ?>" maxlength="100" required>
            </div>

            <div class="mb-3">
                <label for="password" class="form-label">
                    <?= $isEdit ? 'Kata sandi baru' : 'Kata sandi awal' ?>
                </label>
                <input type="password" class="form-control" id="password" name="password"
                       maxlength="72" autocomplete="new-password" <?= $isEdit ? '' : 'required' ?>>
                <div class="form-text">
                    <?= $isEdit ? 'Kosongkan jika tidak ingin mengganti.' : 'Minimal 8 karakter. Sampaikan kepada panitia yang bersangkutan.' ?>
                </div>
            </div>

            <?php if ($isEdit): ?>
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" name="is_active" id="is_active" value="1"
                           <?= $old['is_active'] === '1' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="is_active">Akun aktif</label>
                </div>
            <?php endif; ?>

            <fieldset class="mb-4">
                <legend class="form-label">Izin akses</legend>
                <?php foreach ($perms as $p): ?>
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="checkbox" name="permissions[]"
                               id="perm_<?= (int) $p['id'] ?>" value="<?= (int) $p['id'] ?>"
                               <?= in_array((int) $p['id'], $selected, true) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="perm_<?= (int) $p['id'] ?>">
                            <?= e($p['description']) ?>
                            <code class="small ms-1"><?= e($p['code']) ?></code>
                        </label>
                    </div>
                <?php endforeach; ?>
                <div class="form-text">Admin selalu punya semua izin dan tidak perlu diatur di sini.</div>
            </fieldset>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-fill">Simpan</button>
                <a href="<?= e(url('admin/panitia.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
