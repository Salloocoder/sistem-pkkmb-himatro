<?php
// google_login.php
require __DIR__ . '/config/database.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/config/google.php';
require __DIR__ . '/vendor/autoload.php'; // Wajib untuk library Google

$intent = get_str('intent') === 'register' ? 'register' : 'login';
$redirectParts = parse_url(GOOGLE_REDIRECT_URI);
if (!$redirectParts || empty($redirectParts['scheme']) || empty($redirectParts['host']) || empty($redirectParts['path'])) {
    throw new RuntimeException('URI callback Google tidak valid.');
}

$callbackDirectory = rtrim(str_replace('\\', '/', dirname($redirectParts['path'])), '/.');
$canonicalPath = ($callbackDirectory !== '' ? $callbackDirectory : '') . '/google_login.php';
$canonicalHost = $redirectParts['host']
    . (isset($redirectParts['port']) ? ':' . $redirectParts['port'] : '');
$canonicalUrl = $redirectParts['scheme'] . '://' . $canonicalHost . $canonicalPath . '?intent=' . $intent;
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);

if (($_SERVER['HTTP_HOST'] ?? '') !== $canonicalHost || $requestPath !== $canonicalPath) {
    redirect($canonicalUrl);
}

$client = new Google\Client();
$client->setClientId(GOOGLE_CLIENT_ID);
$client->setClientSecret(GOOGLE_CLIENT_SECRET);
$client->setRedirectUri(GOOGLE_REDIRECT_URI);
$client->addScope("email");
$client->addScope("profile");
$state = bin2hex(random_bytes(32));
$_SESSION['google_oauth_state'] = $state;
$_SESSION['google_oauth_return'] = $intent;
$client->setState($state);

// Arahkan user ke halaman persetujuan Google
header('Location: ' . $client->createAuthUrl());
exit;