<?php
// Konfigurasi aman (boleh di-commit). Rahasia ada di config/secret.php (tidak di-commit).
$cfg = [
    'timezone' => 'Asia/Jakarta',
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'koperasi_kampus',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],
    'ai' => [
        'url'       => 'https://omni.ib-center.com/v1/chat/completions',
        'api_key'   => '',   // isi di config/secret.php
        'model'     => '',   // isi di config/secret.php
        'timeout'   => 25,   // detik; lewat ini dianggap lambat
        'ca_bundle' => '',   // opsional, mis. C:/xampp/php/extras/ssl/cacert.pem
    ],
];

$secretFile = __DIR__ . '/secret.php';
if (is_file($secretFile)) {
    $secret = require $secretFile;
    if (is_array($secret)) {
        $cfg = array_replace_recursive($cfg, $secret);
    }
}

// Alternatif: variabel lingkungan (berguna untuk tes)
if (($v = getenv('KOPERASI_AI_KEY')) !== false && $v !== '')   { $cfg['ai']['api_key'] = $v; }
if (($v = getenv('KOPERASI_AI_MODEL')) !== false && $v !== '') { $cfg['ai']['model'] = $v; }
if (($v = getenv('KOPERASI_AI_TIMEOUT')) !== false && ctype_digit($v)) { $cfg['ai']['timeout'] = (int)$v; }
if (($v = getenv('KOPERASI_AI_URL')) !== false && $v !== '')   { $cfg['ai']['url'] = $v; }

return $cfg;
