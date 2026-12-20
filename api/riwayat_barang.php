<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/domain.php';

api_start(['GET']);

$id = query_int('barang_id', true);
$barang = find_barang($id);

// Terjual kapan, berapa, dan mana yang dibatalkan.
$st = db()->prepare('SELECT t.id AS transaksi_id, t.kode, t.dibuat_pada, t.status, t.dibatalkan_pada, t.alasan_batal,
                            i.jumlah, i.harga, i.subtotal
                     FROM transaksi_item i JOIN transaksi t ON t.id = i.transaksi_id
                     WHERE i.barang_id = ? ORDER BY t.id DESC');
$st->execute([$id]);
$riwayat = [];
$terjual = 0;
$batal = 0;
foreach ($st->fetchAll() as $r) {
    $jml = (int)$r['jumlah'];
    if ($r['status'] === 'dibatalkan') {
        $batal += $jml;
    } else {
        $terjual += $jml;
    }
    $riwayat[] = [
        'transaksi_id'    => (int)$r['transaksi_id'],
        'kode'            => $r['kode'],
        'waktu'           => $r['dibuat_pada'],
        'jumlah'          => $jml,
        'harga'           => (int)$r['harga'],
        'subtotal'        => (int)$r['subtotal'],
        'status'          => $r['status'],
        'dibatalkan_pada' => $r['dibatalkan_pada'],
        'alasan_batal'    => $r['alasan_batal'],
    ];
}
ok([
    'barang'  => $barang,
    'ringkasan' => ['total_terjual' => $terjual, 'total_dibatalkan' => $batal, 'jumlah_transaksi' => count($riwayat)],
    'riwayat' => $riwayat,
]);
