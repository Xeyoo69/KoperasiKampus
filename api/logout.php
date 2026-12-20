<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

api_start(['POST'], false, false);

$_SESSION = [];
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}
ok(['pesan' => 'Berhasil keluar.']);
