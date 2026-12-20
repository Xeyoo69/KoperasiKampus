<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/domain.php';

const BATAS_JUMLAH_TRX = 100000; // jumlah maks. per baris (praktisnya dibatasi stok)

$method = api_start(['GET', 'POST']);
$pdo = db();

if ($method === 'GET') {
    $id = query_int('id');
    if ($id !== null) {
        ok(find_transaksi($id));
    }
    $where = '';
    $params = [];
    $status = trim((string)($_GET['status'] ?? ''));
    if ($status !== '') {
        if (!in_array($status, ['selesai', 'dibatalkan'], true)) {
            throw new ApiError(422, 'validasi_gagal', 'status harus selesai atau dibatalkan.', ['status' => 'Nilai tidak dikenal.']);
        }
        $where = ' WHERE t.status = ?';
        $params[] = $status;
    }
    $limit = query_int('limit') ?? 50;
    $limit = max(1, min(200, $limit));
    $st = $pdo->prepare('SELECT t.*, u.nama AS kasir FROM transaksi t JOIN users u ON u.id = t.user_id'
        . $where . ' ORDER BY t.id DESC LIMIT ' . $limit);
    $st->execute($params);
    ok(array_map('format_transaksi', $st->fetchAll()));
}

// POST: simpan penjualan. Stok berkurang otomatis; satu baris bermasalah = seluruh transaksi gagal.
$user = current_user();
$in = body_json();
$v = new Validator($in);
$catatan = $v->string('catatan', 0, 200, false);

$items = $in['items'] ?? null;
if (!is_array($items) || !array_is_list($items) || count($items) === 0) {
    throw new ApiError(422, 'validasi_gagal', 'items wajib berisi minimal satu barang.', ['items' => 'Wajib berupa daftar {barang_id, jumlah}.']);
}
if (count($items) > 50) {
    throw new ApiError(422, 'validasi_gagal', 'Maksimal 50 baris per transaksi.', ['items' => 'Terlalu banyak.']);
}
$perBarang = []; // barang_id => jumlah (baris kembar digabung)
$errs = [];
foreach ($items as $i => $it) {
    if (!is_array($it)) {
        $errs["items[$i]"] = 'Harus berupa objek {barang_id, jumlah}.';
        continue;
    }
    $iv = new Validator($it);
    $bid = $iv->int('barang_id', 1, 4294967295);
    $jml = $iv->int('jumlah', 1, BATAS_JUMLAH_TRX);
    foreach ($iv->errors as $k => $m) {
        $errs["items[$i].$k"] = $m;
    }
    if ($bid !== null && $jml !== null) {
        $perBarang[$bid] = ($perBarang[$bid] ?? 0) + $jml;
    }
}
$v->check();
if ($errs) {
    throw new ApiError(422, 'validasi_gagal', 'Data tidak valid. Periksa kembali isian Anda.', $errs);
}

$ids = array_keys($perBarang);
sort($ids); // urutan tetap agar tidak terjadi deadlock antar kasir

$pdo->beginTransaction();
try {
    $masalah = [];
    $baris = [];
    $total = 0;
    foreach ($ids as $bid) {
        $st = $pdo->prepare('SELECT id, nama, harga, stok FROM barang WHERE id = ?' . for_update());
        $st->execute([$bid]);
        $b = $st->fetch();
        $jml = $perBarang[$bid];
        if (!$b) {
            $masalah["barang_$bid"] = 'Barang tidak ditemukan.';
            continue;
        }
        if ((int)$b['stok'] <= 0) {
            $masalah["barang_$bid"] = $b['nama'] . ' sudah habis dan tidak bisa dijual.';
            continue;
        }
        if ($jml > (int)$b['stok']) {
            $masalah["barang_$bid"] = 'Jumlah jual ' . $b['nama'] . " ($jml) melebihi stok (" . $b['stok'] . ').';
            continue;
        }
        $sub = (int)$b['harga'] * $jml;
        $total += $sub;
        $baris[] = [(int)$b['id'], $b['nama'], (int)$b['harga'], $jml, $sub];
    }
    if ($masalah) {
        throw new ApiError(422, 'stok_tidak_cukup', 'Transaksi ditolak, tidak ada yang disimpan.', $masalah);
    }

    $pdo->prepare('INSERT INTO transaksi (user_id, total, catatan, status, dibuat_pada) VALUES (?,?,?,?,?)')
        ->execute([$user['id'], $total, $catatan === '' ? null : $catatan, 'selesai', now()]);
    $trxId = (int)$pdo->lastInsertId();
    $kode = 'TRX-' . date('Ymd') . '-' . str_pad((string)$trxId, 4, '0', STR_PAD_LEFT);
    $pdo->prepare('UPDATE transaksi SET kode = ? WHERE id = ?')->execute([$kode, $trxId]);

    $ins = $pdo->prepare('INSERT INTO transaksi_item (transaksi_id, barang_id, nama_barang, harga, jumlah, subtotal) VALUES (?,?,?,?,?,?)');
    $upd = $pdo->prepare('UPDATE barang SET stok = stok - ?, diubah_pada = ? WHERE id = ?');
    foreach ($baris as [$bid, $nama, $harga, $jml, $sub]) {
        $ins->execute([$trxId, $bid, $nama, $harga, $jml, $sub]);
        $upd->execute([$jml, now(), $bid]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}
ok(find_transaksi($trxId), 201);
