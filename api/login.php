<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

api_start(['POST'], false);

$in = body_json();
$v = new Validator($in);
$username = $v->string('username', 1, 50);
$password = $v->string('password', 1, 100);
$v->check();

$st = db()->prepare('SELECT id, username, password_hash, nama, role FROM users WHERE username = ?');
$st->execute([$username]);
$u = $st->fetch();

// password_verify tetap dipanggil agar waktu respons mirip walau pengguna tidak ada
$hash = $u['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012345';
$valid = password_verify((string)$in['password'], $hash);
if (!$u || !$valid) {
    throw new ApiError(401, 'login_gagal', 'Nama pengguna atau kata sandi salah.');
}

session_regenerate_id(true);
$_SESSION['user'] = [
    'id'       => (int)$u['id'],
    'username' => $u['username'],
    'nama'     => $u['nama'],
    'role'     => $u['role'],
];
ok($_SESSION['user']);
