<?php
// google_callback.php
require __DIR__ . '/config/database.php';
require __DIR__ . '/config/google.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/vendor/autoload.php';

$returnPage = ($_SESSION['google_oauth_return'] ?? '') === 'register' ? 'register.php' : 'login.php';
unset($_SESSION['google_oauth_return']);

$fail = static function (string $message, string $type = 'danger') use ($returnPage): void {
    flash_set($type, $message);
    redirect(url($returnPage));
};

$expectedState = $_SESSION['google_oauth_state'] ?? '';
$receivedState = get_str('state');
unset($_SESSION['google_oauth_state']);

if (!is_string($expectedState) || $expectedState === ''
    || $receivedState === '' || !hash_equals($expectedState, $receivedState)) {
    $fail('Sesi Google tidak valid. Silakan mulai kembali.');
}

if (get_str('error') !== '') {
    $fail('Proses Google dibatalkan. Silakan coba kembali.', 'warning');
}

$code = get_str('code');
if ($code === '') {
    $fail('Kode otorisasi Google tidak ditemukan. Silakan coba kembali.');
}

$client = new Google\Client();
$client->setClientId(GOOGLE_CLIENT_ID);
$client->setClientSecret(GOOGLE_CLIENT_SECRET);
$client->setRedirectUri(GOOGLE_REDIRECT_URI);

try {
    $token = $client->fetchAccessTokenWithAuthCode($code);
    if (!is_array($token) || isset($token['error']) || empty($token['access_token'])) {
        $fail('Google tidak dapat memverifikasi akun. Silakan coba kembali.');
    }

    $client->setAccessToken($token);
    $googleOauth = new Google\Service\Oauth2($client);
    $googleAccountInfo = $googleOauth->userinfo->get();
} catch (Google\Exception $ex) {
    error_log($ex->getMessage());
    $fail('Tidak dapat menghubungi Google. Silakan coba kembali.');
} catch (GuzzleHttp\Exception\GuzzleException $ex) {
    error_log($ex->getMessage());
    $fail('Tidak dapat menghubungi Google. Silakan coba kembali.');
}

$email = mb_strtolower(trim((string) $googleAccountInfo->getEmail()));
$googleId = (string) $googleAccountInfo->getId();
$name = trim((string) $googleAccountInfo->getName());

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100
    || $googleId === '' || mb_strlen($googleId) > 255
    || !$googleAccountInfo->getVerifiedEmail()) {
    $fail('Google tidak memberikan email terverifikasi yang valid.');
}

if ($name === '') {
    $name = strstr($email, '@', true) ?: $email;
}
$name = mb_substr($name, 0, 100);

$stmt = $pdo->prepare(
    'SELECT id, full_name, email, role, is_active, google_id FROM users WHERE google_id = ?'
);
$stmt->execute([$googleId]);
$user = $stmt->fetch();

if (!$user) {
    $stmt = $pdo->prepare(
        'SELECT id, full_name, email, role, is_active, google_id FROM users WHERE email = ?'
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();
}

if ($user && !empty($user['google_id']) && $user['google_id'] !== $googleId) {
    $fail('Akun ini sudah terhubung dengan akun Google lain. Hubungi panitia jika perlu bantuan.');
}

if ($user && !(int) $user['is_active']) {
    $fail('Akun Anda dinonaktifkan. Hubungi panitia.');
}

if ($user && empty($user['google_id'])) {
    try {
        $stmt = $pdo->prepare('UPDATE users SET google_id = ? WHERE id = ? AND google_id IS NULL');
        $stmt->execute([$googleId, $user['id']]);
    } catch (PDOException $ex) {
        if ($ex->getCode() !== '23000') {
            error_log($ex->getMessage());
            $fail('Terjadi kesalahan saat menghubungkan akun Google.');
        }

        $stmt = $pdo->prepare(
            'SELECT id, full_name, email, role, is_active, google_id FROM users WHERE google_id = ?'
        );
        $stmt->execute([$googleId]);
        $linkedUser = $stmt->fetch();
        if (!$linkedUser || (int) $linkedUser['id'] !== (int) $user['id']) {
            $fail('Akun ini tidak dapat dihubungkan dengan Google. Hubungi panitia jika perlu bantuan.');
        }
        $user = $linkedUser;
    }
}

if (!$user) {
    $passwordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, google_id, role)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$name, $email, $passwordHash, $googleId, 'peserta']);
        $user = [
            'id' => (int) $pdo->lastInsertId(),
            'full_name' => $name,
            'email' => $email,
            'role' => 'peserta',
            'is_active' => 1,
            'google_id' => $googleId,
        ];
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') {
            $fail('Akun Google ini baru saja didaftarkan. Silakan mulai kembali.');
        }
        error_log($ex->getMessage());
        $fail('Terjadi kesalahan saat membuat akun. Silakan coba kembali.');
    }
}

session_regenerate_id(true);
$_SESSION['user'] = [
    'id'        => (int) $user['id'],
    'full_name' => $user['full_name'],
    'email'     => $user['email'],
    'role'      => $user['role'],
];

if ($user['role'] === 'peserta') {
    $stmt = $pdo->prepare('SELECT id FROM participants WHERE user_id = ?');
    $stmt->execute([$user['id']]);
    if (!$stmt->fetch()) {
        flash_set('info', 'Akun Google berhasil diverifikasi. Lengkapi data peserta untuk melanjutkan.');
        redirect(url('register.php'));
    }
}

redirect(role_home($user['role']));
