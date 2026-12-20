<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/domain.php';

api_start(['GET']);

// Hampir habis = stok <= batas_minimum (batas diisi per barang). Barang yang sudah habis ikut tampil.
$rows = db()->query(SELECT_BARANG . ' WHERE b.stok <= b.batas_minimum ORDER BY (CAST(b.stok AS SIGNED) - CAST(b.batas_minimum AS SIGNED)), b.nama')->fetchAll();
ok(array_map('format_barang', $rows));