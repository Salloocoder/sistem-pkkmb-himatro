<?php
// register.php — registrasi peserta PKKMB
require __DIR__ . '/config/database.php';
require __DIR__ . '/includes/auth.php';

$isGoogleUser = false;
$googleUserId = 0;
$googleId = '';
$googleAccount = null;

if (current_user()) {
    if (current_user()['role'] !== 'peserta') {
        redirect(role_home(current_user()['role']));
    }

    $stmt = $pdo->prepare('SELECT id FROM participants WHERE user_id = ?');
    $stmt->execute([current_user()['id']]);
    if ($stmt->fetch()) {
        redirect(role_home('peserta'));
    }

    $stmt = $pdo->prepare(
        'SELECT id, full_name, email, google_id FROM users WHERE id = ? AND is_active = 1'
    );
    $stmt->execute([current_user()['id']]);
    $googleAccount = $stmt->fetch();
    if (!$googleAccount || empty($googleAccount['google_id'])) {
        redirect(role_home('peserta'));
    }

    $isGoogleUser = true;
    $googleUserId = (int) $googleAccount['id'];
    $googleId = $googleAccount['google_id'];
}

$flash = flash_get();
$errors = [];
$old = [
    'full_name'             => $isGoogleUser ? $googleAccount['full_name'] : '',
    'email'                 => $isGoogleUser ? $googleAccount['email'] : '',
    'nim'                   => '',
    'study_program_id'      => '',
    'gender'                => '',
    'whatsapp'              => '',
    'province_code'         => '',
    'province_name'         => '',
    'regency_code'          => '',
    'regency_name'          => '',
    'district_code'         => '',
    'district_name'         => '',
    'village_code'          => '',
    'village_name'          => '',
    'interest_academic'     => '',
    'interest_non_academic' => '',
    'interest_description'  => '',
];

// Daftar prodi untuk dropdown, sekaligus daftar id yang sah untuk validasi.
$prodi    = $pdo->query('SELECT id, name FROM study_programs ORDER BY name')->fetchAll();
$prodiIds = array_map('intval', array_column($prodi, 'id'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Pastikan form berasal dari halaman ini (CSRF).
    if (!csrf_valid(post_str('csrf_token'))) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman, lalu isi lagi.';
    }

    // 2. Ambil isian. Kata sandi tidak di-trim: spasi di dalamnya bagian dari kata sandi.
    $old = [
        'full_name'             => post_str('full_name'),
        'email'                 => $isGoogleUser ? $googleAccount['email'] : mb_strtolower(post_str('email')),
        'nim'                   => post_str('nim'),
        'study_program_id'      => post_str('study_program_id'),
        'gender'                => post_str('gender'),
        'whatsapp'              => post_str('whatsapp'),
        'province_code'         => post_str('province_code'),
        'province_name'         => post_str('province_name'),
        'regency_code'          => post_str('regency_code'),
        'regency_name'          => post_str('regency_name'),
        'district_code'         => post_str('district_code'),
        'district_name'         => post_str('district_name'),
        'village_code'          => post_str('village_code'),
        'village_name'          => post_str('village_name'),
        'interest_academic'     => post_str('interest_academic') === '1' ? '1' : '',
        'interest_non_academic' => post_str('interest_non_academic') === '1' ? '1' : '',
        'interest_description'  => post_str('interest_description'),
    ];
    $password = $isGoogleUser ? '' : post_str('password', false);
    $confirm  = $isGoogleUser ? '' : post_str('password_confirm', false);

    // Nomor WhatsApp: buang spasi dan tanda hubung sebelum diperiksa dan disimpan.
    $wa = preg_replace('/[\s-]/', '', $old['whatsapp']);

    // 3. Validasi di server.

    // Nama lengkap
    if ($old['full_name'] === '') {
        $errors[] = 'Nama lengkap wajib diisi.';
    } elseif (mb_strlen($old['full_name']) > 100) {
        $errors[] = 'Nama lengkap maksimal 100 karakter.';
    }

    // Email: format valid, lalu belum dipakai
    if ($old['email'] === '') {
        $errors[] = 'Email wajib diisi.';
    } elseif (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 100) {
        $errors[] = 'Format email tidak valid.';
    } elseif (!$isGoogleUser) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$old['email']]);
        if ($stmt->fetch()) {
            $errors[] = 'Email ini sudah terdaftar.';
        }
    }

    // NIM: hanya angka, lalu belum dipakai
    if ($old['nim'] === '') {
        $errors[] = 'NIM wajib diisi.';
    } elseif (!ctype_digit($old['nim']) || strlen($old['nim']) > 20) {
        $errors[] = 'NIM hanya boleh berisi angka (maksimal 20 digit).';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM participants WHERE nim = ?');
        $stmt->execute([$old['nim']]);
        if ($stmt->fetch()) {
            $errors[] = 'NIM ini sudah terdaftar.';
        }
    }

    // Program studi: harus salah satu id dari database.
    // $_POST selalu berupa teks, jadi ubah ke angka dulu sebelum dibandingkan.
    if (!ctype_digit($old['study_program_id'])
        || !in_array((int) $old['study_program_id'], $prodiIds, true)) {
        $errors[] = 'Pilih program studi dari daftar.';
    }

    // Jenis kelamin
    if (!in_array($old['gender'], ['L', 'P'], true)) {
        $errors[] = 'Pilih jenis kelamin.';
    }

    // WhatsApp: opsional, kalau diisi harus angka (boleh diawali +), 9–15 digit
    if ($wa !== '' && !preg_match('/^\+?[0-9]{9,15}$/', $wa)) {
        $errors[] = 'Nomor WhatsApp tidak valid. Contoh: 081234567890.';
    }

    // Wilayah asal: provinsi dan kabupaten/kota wajib, kecamatan dan desa opsional.
    // Nama dikirim dari browser (hasil pilihan dropdown), jadi server memeriksa bentuk datanya
    // dan kecocokan awalan kode antar level (kode kabupaten diawali kode provinsinya, dst).
    $levelWilayah = [
        'province' => ['provinsi', true],
        'regency'  => ['kabupaten/kota', true],
        'district' => ['kecamatan', false],
        'village'  => ['kelurahan/desa', false],
    ];
    $prevCode    = '';
    $chainBroken = false;
    foreach ($levelWilayah as $key => [$label, $required]) {
        $code = $old[$key . '_code'];
        $name = $old[$key . '_name'];

        if ($code === '' && $name === '') {
            if ($required) {
                $errors[] = 'Pilih ' . $label . ' asal.';
            }
            $chainBroken = true;   // level berikutnya juga harus kosong
            continue;
        }
        if ($chainBroken) {
            $errors[] = 'Pilih wilayah secara berurutan, mulai dari provinsi.';
            break;
        }
        if (!ctype_digit($code) || strlen($code) > 15 || $name === '' || mb_strlen($name) > 100) {
            $errors[] = 'Data ' . $label . ' tidak valid. Pilih ulang dari daftar.';
            break;
        }
        if ($prevCode !== '' && strncmp($code, $prevCode, strlen($prevCode)) !== 0) {
            $errors[] = 'Pilihan ' . $label . ' tidak sesuai dengan pilihan sebelumnya.';
            break;
        }
        $prevCode = $code;
    }

    // Potensi minat dan bakat: minimal satu jenis dipilih (boleh keduanya), deskripsi wajib.
    if ($old['interest_academic'] !== '1' && $old['interest_non_academic'] !== '1') {
        $errors[] = 'Pilih minimal satu jenis minat dan bakat (akademik dan/atau non akademik).';
    }
    if ($old['interest_description'] === '') {
        $errors[] = 'Deskripsi minat dan bakat wajib diisi.';
    } elseif (mb_strlen($old['interest_description']) < 10) {
        $errors[] = 'Deskripsi minat dan bakat terlalu singkat (minimal 10 karakter).';
    } elseif (mb_strlen($old['interest_description']) > 1000) {
        $errors[] = 'Deskripsi minat dan bakat maksimal 1000 karakter.';
    }

    // Kata sandi. Batas 72 byte karena algoritma bcrypt hanya membaca 72 byte pertama.
    if (!$isGoogleUser) {
        if (strlen($password) < 8) {
            $errors[] = 'Kata sandi minimal 8 karakter.';
        } elseif (strlen($password) > 72) {
            $errors[] = 'Kata sandi maksimal 72 karakter.';
        }
        if ($password !== $confirm) {
            $errors[] = 'Konfirmasi kata sandi tidak sama.';
        }
    }

    // 4. Semua valid: simpan.
    if (!$errors) {
        $hash = $isGoogleUser
            ? null
            : password_hash($password, PASSWORD_DEFAULT);

        try {
            $pdo->beginTransaction();

            if ($isGoogleUser) {
                $stmt = $pdo->prepare(
                    'UPDATE users SET full_name = ? WHERE id = ? AND google_id = ? AND is_active = 1'
                );
                $stmt->execute([$old['full_name'], $googleUserId, $googleId]);
                $userId = $googleUserId;
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([$old['full_name'], $old['email'], $hash, 'peserta']);
                $userId = (int) $pdo->lastInsertId();
            }

            // Level wilayah yang tidak diisi disimpan sebagai NULL, bukan teks kosong.
            $orNull = fn(string $v): ?string => $v === '' ? null : $v;

            $stmt = $pdo->prepare(
                'INSERT INTO participants
                    (user_id, nim, study_program_id, gender, whatsapp,
                     province_code, province_name, regency_code, regency_name,
                     district_code, district_name, village_code, village_name,
                     interest_academic, interest_non_academic, interest_description)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $userId,
                $old['nim'],
                (int) $old['study_program_id'],
                $old['gender'],
                $wa !== '' ? $wa : null,
                $orNull($old['province_code']),
                $orNull($old['province_name']),
                $orNull($old['regency_code']),
                $orNull($old['regency_name']),
                $orNull($old['district_code']),
                $orNull($old['district_name']),
                $orNull($old['village_code']),
                $orNull($old['village_name']),
                $old['interest_academic'] === '1' ? 1 : 0,
                $old['interest_non_academic'] === '1' ? 1 : 0,
                $old['interest_description'],
            ]);

            $pdo->commit();

            if ($isGoogleUser) {
                session_regenerate_id(true);
                $_SESSION['user']['full_name'] = $old['full_name'];
                flash_set('success', 'Data pendaftaran berhasil dilengkapi.');
                redirect(role_home('peserta'));
            }

            flash_set('success', 'Registrasi berhasil. Silakan masuk dengan email dan kata sandi Anda.');
            redirect(url('login.php'));

        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // 23000 = pelanggaran UNIQUE (dua orang mendaftar dengan email/NIM sama di detik yang sama).
            if ($ex->getCode() === '23000') {
                $errors[] = 'Email atau NIM sudah terdaftar.';
            } else {
                error_log($ex->getMessage()); // detail teknis hanya ke log server
                $errors[] = 'Terjadi kesalahan di server. Coba lagi beberapa saat.';
            }
        }
    }
}

$pageTitle   = 'Daftar';
$pageScripts = ['assets/js/wilayah.js', 'assets/js/password-toggle.js'];
require __DIR__ . '/includes/header.php';
?>
<div class="card form-card register-card mx-auto">
    <div class="register-header">
        <h1 class="page-title"><?= $isGoogleUser ? 'LENGKAPI DATA PESERTA!' : 'DAFTAR SEBAGAI PESERTA PKKMB' ?></h1>
        <p class="mb-0"><?= $isGoogleUser
            ? 'Lengkapi data pendaftaran untuk bergabung di portal PKKMB.'
            : 'Lengkapi data berikut untuk membuat akun dan bergabung di portal PKKMB.' ?></p>
    </div>
    <div class="card-body p-4 p-md-5">

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
        <?php endif; ?>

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

        <?php if (!$isGoogleUser): ?>
            <a href="<?= e(url('google_login.php?intent=register')) ?>" class="btn btn-google-login register-google-login w-100 fw-bold py-2">
                <i class="bi bi-google me-2" aria-hidden="true"></i> Daftar dengan Google
            </a>
            <div class="login-divider"><span>atau daftar dengan email</span></div>
        <?php endif; ?>

        <form class="registration-form" method="post" action="<?= e(url('register.php')) ?>" autocomplete="on" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <section class="registration-section">
                <div class="registration-section-heading">
                    <span class="registration-step"><i class="bi bi-person-vcard" aria-hidden="true"></i></span>
                    <div>
                        <h2>Data Akun &amp; Akademik</h2>
                        <p>Informasi dasar untuk mengenali akun dan program studi Anda.</p>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="full_name" class="form-label">Nama Lengkap</label>
                        <input type="text" class="form-control" id="full_name" name="full_name"
                               value="<?= e($old['full_name']) ?>" maxlength="100" required autocomplete="name">
                    </div>
                    <div class="col-md-6">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" class="form-control<?= $isGoogleUser ? ' bg-light' : '' ?>" id="email" name="email"
                               value="<?= e($old['email']) ?>" maxlength="100" required autocomplete="email"
                               <?= $isGoogleUser ? 'readonly' : '' ?>>
                        <?php if ($isGoogleUser): ?>
                            <div class="form-text text-primary"><i class="bi bi-google me-1" aria-hidden="true"></i>Email terhubung dengan akun Google dan tidak dapat diubah.</div>
                        <?php endif; ?>
                    </div>
                    <div class="col-sm-6">
                        <label for="nim" class="form-label">NIM</label>
                        <input type="text" class="form-control" id="nim" name="nim"
                               value="<?= e($old['nim']) ?>" inputmode="numeric" maxlength="20" required>
                    </div>
                    <div class="col-sm-6">
                        <label for="whatsapp" class="form-label">WhatsApp <span class="text-secondary">(opsional)</span></label>
                        <input type="tel" class="form-control" id="whatsapp" name="whatsapp"
                               value="<?= e($old['whatsapp']) ?>" maxlength="20" autocomplete="tel">
                    </div>
                    <div class="col-12">
                        <label for="study_program_id" class="form-label">Program Studi</label>
                        <select class="form-select" id="study_program_id" name="study_program_id" required>
                            <option value="">Pilih program studi</option>
                            <?php foreach ($prodi as $p): ?>
                                <option value="<?= (int) $p['id'] ?>"
                                    <?= (string) $p['id'] === $old['study_program_id'] ? 'selected' : '' ?>>
                                    <?= e($p['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </section>

            <fieldset class="registration-section registration-fieldset">
                <legend class="visually-hidden">Daerah Asal</legend>
                <div class="registration-section-heading">
                    <span class="registration-step"><i class="bi bi-geo-alt" aria-hidden="true"></i></span>
                    <div>
                        <h2>Daerah Asal</h2>
                        <p>Pilih provinsi dan kabupaten/kota asal Anda.</p>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label for="province_code" class="form-label">Provinsi</label>
                        <select class="form-select" id="province_code" name="province_code"
                                data-old="<?= e($old['province_code']) ?>" required>
                            <option value="">Memuat provinsi...</option>
                        </select>
                        <input type="hidden" id="province_name" name="province_name" value="<?= e($old['province_name']) ?>">
                    </div>
                    <div class="col-sm-6">
                        <label for="regency_code" class="form-label">Kabupaten/kota</label>
                        <select class="form-select" id="regency_code" name="regency_code"
                                data-old="<?= e($old['regency_code']) ?>" required>
                            <option value="">Pilih provinsi dulu</option>
                        </select>
                        <input type="hidden" id="regency_name" name="regency_name" value="<?= e($old['regency_name']) ?>">
                    </div>
                    <div class="col-sm-6">
                        <label for="district_code" class="form-label">Kecamatan <span class="text-secondary">(opsional)</span></label>
                        <select class="form-select" id="district_code" name="district_code"
                                data-old="<?= e($old['district_code']) ?>">
                            <option value="">Pilih kabupaten/kota dulu</option>
                        </select>
                        <input type="hidden" id="district_name" name="district_name" value="<?= e($old['district_name']) ?>">
                    </div>
                    <div class="col-sm-6">
                        <label for="village_code" class="form-label">Kelurahan/desa <span class="text-secondary">(opsional)</span></label>
                        <select class="form-select" id="village_code" name="village_code"
                                data-old="<?= e($old['village_code']) ?>">
                            <option value="">Pilih kecamatan dulu</option>
                        </select>
                        <input type="hidden" id="village_name" name="village_name" value="<?= e($old['village_name']) ?>">
                    </div>
                </div>
                <div id="wilayah-error" class="text-danger small mt-2 d-none" role="alert"
                     data-endpoint="<?= e(url('api/wilayah.php')) ?>"></div>
            </fieldset>

            <fieldset class="registration-section registration-fieldset">
                <legend class="visually-hidden">Jenis Kelamin</legend>
                <div class="registration-section-heading">
                    <span class="registration-step"><i class="bi bi-person" aria-hidden="true"></i></span>
                    <div>
                        <h2>Jenis Kelamin</h2>
                        <p>Pilih jenis kelamin Anda.</p>
                    </div>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="gender" id="gender_l" value="L"
                           <?= $old['gender'] === 'L' ? 'checked' : '' ?> required>
                    <label class="form-check-label" for="gender_l">Laki-laki</label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="radio" name="gender" id="gender_p" value="P"
                           <?= $old['gender'] === 'P' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="gender_p">Perempuan</label>
                </div>
            </fieldset>

            <fieldset class="registration-section registration-fieldset">
                <legend class="visually-hidden">Potensi Minat &amp; Bakat</legend>
                <div class="registration-section-heading">
                    <span class="registration-step"><i class="bi bi-stars" aria-hidden="true"></i></span>
                    <div>
                        <h2>Potensi Minat &amp; Bakat</h2>
                        <p>Pilih bidang minat dan ceritakan potensi Anda.</p>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-sm-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="interest_academic"
                                   id="interest_academic" value="1"
                                   <?= $old['interest_academic'] === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="interest_academic">Akademik</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="interest_non_academic"
                                   id="interest_non_academic" value="1"
                                   <?= $old['interest_non_academic'] === '1' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="interest_non_academic">Non akademik</label>
                        </div>
                        <div class="form-text">Boleh memilih keduanya.</div>
                    </div>
                    <div class="col-sm-8">
                        <label for="interest_description" class="visually-hidden">Deskripsi minat dan bakat</label>
                        <textarea class="form-control" id="interest_description" name="interest_description"
                                  rows="2" maxlength="1000" required
                                  placeholder="Deskripsikan minat dan bakat, sertakan prestasi jika ada"><?= e($old['interest_description']) ?></textarea>
                    </div>
                </div>
            </fieldset>

            <?php if (!$isGoogleUser): ?>
                <section class="registration-section">
                    <div class="registration-section-heading">
                        <span class="registration-step"><i class="bi bi-shield-lock" aria-hidden="true"></i></span>
                        <div>
                            <h2>Keamanan akun</h2>
                            <p>Buat kata sandi minimal 8 karakter untuk melindungi akun Anda.</p>
                        </div>
                    </div>
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label for="password" class="form-label">Kata Sandi</label>
                            <div class="input-group password-input-group">
                                <input type="password" class="form-control" id="password" name="password"
                                       minlength="8" maxlength="72" required autocomplete="new-password">
                                <button class="btn btn-outline-secondary password-toggle" type="button"
                                        aria-label="Tampilkan kata sandi" aria-pressed="false" aria-controls="password">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="form-text">Minimal 8 karakter.</div>
                        </div>
                        <div class="col-sm-6">
                            <label for="password_confirm" class="form-label">Ulangi Kata Sandi</label>
                            <div class="input-group password-input-group">
                                <input type="password" class="form-control" id="password_confirm" name="password_confirm"
                                       minlength="8" maxlength="72" required autocomplete="new-password">
                                <button class="btn btn-outline-secondary password-toggle" type="button"
                                        aria-label="Tampilkan kata sandi" aria-pressed="false" aria-controls="password_confirm">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <button type="submit" class="btn btn-primary w-100 register-submit">
                <?= $isGoogleUser ? 'Lengkapi Pendaftaran' : 'Buat Akun' ?>
                <i class="bi bi-arrow-right ms-2" aria-hidden="true"></i>
            </button>
        </form>

        <?php if (!$isGoogleUser): ?>
            <p class="register-login-prompt text-center mb-0">
                Sudah punya akun? <a href="<?= e(url('login.php')) ?>">Masuk ke akun</a>
            </p>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
