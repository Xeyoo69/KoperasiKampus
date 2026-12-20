<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

api_start(['GET']);

$rows = db()->query('SELECT k.id, k.nama, COUNT(b.id) AS jumlah_barang
                     FROM kategori k LEFT JOIN barang b ON b.kategori_id = k.id
                     GROUP BY k.id, k.nama ORDER BY k.nama')->fetchAll();
ok(array_map(fn($r) => [
    'id' => (int)$r['id'], 'nama' => $r['nama'], 'jumlah_barang' => (int)$r['jumlah_barang'],
], $rows));
