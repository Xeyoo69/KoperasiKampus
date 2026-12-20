<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/domain.php';

api_start(['POST']);
$pdo = db();
$user = current_user();

$v = new Validator(body_json());
$id = $v->int('id', 1, 4294967295);
$alasan = $v->string('alasan', 0, 200, false);
$v->check();

// Transaksi tidak dihapus, hanya dibatalkan: stok kembali, catatan tetap ada.
$pdo->beginTransaction();
try {
    $st = $pdo->prepare('SELECT id, status FROM transaksi WHERE id = ?' . for_update());
    $st->execute([$id]);
    $t = $st->fetch();
    if (!$t) {
        throw new ApiError(404, 'transaksi_tidak_ada', 'Transaksi tidak ditemukan.');
    }
    if ($t['status'] === 'dibatalkan') {
        throw new ApiError(409, 'sudah_dibatalkan', 'Transaksi ini sudah dibatalkan sebelumnya.');
    }
    $st = $pdo->prepare('SELECT barang_id, jumlah FROM transaksi_item WHERE transaksi_id = ? ORDER BY barang_id');
    $st->execute([$id]);
    $upd = $pdo->prepare('UPDATE barang SET stok = stok + ?, diubah_pada = ? WHERE id = ?');
    foreach ($st->fetchAll() as $it) {
        $lock = $pdo->prepare('SELECT id FROM barang WHERE id = ?' . for_update());
        $lock->execute([$it['barang_id']]);
        $upd->execute([(int)$it['jumlah'], now(), (int)$it['barang_id']]);
    }
    $pdo->prepare('UPDATE transaksi SET status = ?, dibatalkan_pada = ?, dibatalkan_oleh = ?, alasan_batal = ? WHERE id = ?')
        ->execute(['dibatalkan', now(), $user['id'], $alasan === '' ? null : $alasan, $id]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}
ok(find_transaksi($id));
