<?php
// api/wilayah.php — perantara ke API wilayah publik.
// Browser memanggil file ini (satu situs, tidak kena aturan CORS), lalu PHP yang menghubungi API publik.
// Hasilnya disimpan di cache/wilayah/ supaya tidak memanggil API publik berulang kali.
//
// Pemakaian:
//   api/wilayah.php?level=province
//   api/wilayah.php?level=regency&parent=75
//   api/wilayah.php?level=district&parent=7571
//   api/wilayah.php?level=village&parent=7571010
// Tambahkan &debug=1 (hanya berlaku dari komputer sendiri) untuk melihat sebab kegagalan.

header('Content-Type: application/json; charset=utf-8');

const UPSTREAM  = 'https://emsifa.github.io/api-wilayah-indonesia/api';
const CACHE_DIR = __DIR__ . '/../cache/wilayah';
const CACHE_TTL = 60 * 60 * 24 * 30; // 30 hari

$isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
$debug   = $isLocal && isset($_GET['debug']);

function respond_error(int $status, string $message, ?string $detail = null): void
{
    global $debug;
    http_response_code($status);
    $body = ['error' => $message];
    if ($debug && $detail !== null) {
        $body['detail'] = $detail;
    }
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Ambil JSON dari alamat tertentu. Mengembalikan daftar [{code, name}] atau null jika gagal.
 */
function fetch_list(string $url, ?string &$error): ?array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ]);
    $body   = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

    if ($body === false) {
        $error = 'cURL: ' . curl_error($ch);
        return null;
    }
    if ($status !== 200) {
        $error = 'Layanan membalas HTTP ' . $status;
        return null;
    }

    $json = json_decode($body, true);
    $list = is_array($json) && isset($json['data']) ? $json['data'] : $json;
    if (!is_array($list)) {
        $error = 'Balasan bukan JSON daftar. Awal balasan: ' . mb_substr(strip_tags($body), 0, 120);
        return null;
    }

    // Seragamkan: layanan berbeda memakai nama kolom "id" atau "code".
    $out = [];
    foreach ($list as $item) {
        if (!is_array($item)) {
            continue;
        }
        $code = (string) ($item['id'] ?? $item['code'] ?? '');
        $name = (string) ($item['name'] ?? '');
        if ($code !== '' && $name !== '') {
            $out[] = ['code' => $code, 'name' => $name];
        }
    }
    return $out ?: null;
}

// 1. Periksa permintaan.
$level  = $_GET['level']  ?? '';
$parent = $_GET['parent'] ?? '';

$paths = [
    'province' => ['provinces.json',      false],
    'regency'  => ['regencies/%s.json',   true],
    'district' => ['districts/%s.json',   true],
    'village'  => ['villages/%s.json',    true],
];

if (!is_string($level) || !isset($paths[$level])) {
    respond_error(400, 'Parameter level tidak dikenal.');
}
[$template, $needsParent] = $paths[$level];

if ($needsParent) {
    // Hanya angka: mencegah penyusupan karakter aneh ke alamat berkas dan alamat API.
    if (!is_string($parent) || !ctype_digit($parent) || strlen($parent) > 15) {
        respond_error(400, 'Parameter parent tidak valid.');
    }
    $file = sprintf($template, $parent);
} else {
    $file = $template;
}

// 2. Cache segar? Langsung pakai.
$cacheFile = CACHE_DIR . '/' . str_replace('/', '_', $file);
$hasCache  = is_file($cacheFile);

if ($hasCache && (time() - filemtime($cacheFile)) < CACHE_TTL) {
    readfile($cacheFile);
    exit;
}

// 3. Ambil dari API publik.
$error = null;
$list  = fetch_list(UPSTREAM . '/' . $file, $error);

if ($list === null) {
    // API gagal, tetapi ada cache lama: lebih baik data lama daripada tidak ada.
    if ($hasCache) {
        readfile($cacheFile);
        exit;
    }
    error_log('wilayah.php: ' . $error);
    respond_error(502, 'Layanan wilayah tidak dapat dihubungi.', $error);
}

// 4. Simpan ke cache, lalu kirim.
$json = json_encode($list, JSON_UNESCAPED_UNICODE);
if (!is_dir(CACHE_DIR)) {
    @mkdir(CACHE_DIR, 0775, true);
}
@file_put_contents($cacheFile, $json, LOCK_EX);
echo $json;
