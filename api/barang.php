<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/domain.php';

const BATAS_HARGA = 10000000; // harga maks. per barang (rupiah)
const BATAS_STOK  = 100000;   // stok maks.

$method = api_start(['GET', 'POST', 'PUT', 'PATCH', 'DELETE']);
$pdo = db();

if ($method === 'GET') {
    $id = query_int('id');
    if ($id !== null) {
        ok(find_barang($id));
    }
    $where = [];
    $params = [];
    $q = trim((string)($_GET['q'] ?? ''));
    if ($q !== '') {
        $where[] = "b.nama LIKE ? ESCAPE '!'";
        $params[] = '%' . like_escape($q) . '%';
    }
    $kat = trim((string)($_GET['kategori'] ?? ''));
    if ($kat !== '') {
        $where[] = "k.nama LIKE ? ESCAPE '!'";
        $params[] = '%' . like_escape($kat) . '%';
    }
    $status = trim((string)($_GET['status'] ?? ''));
    if ($status !== '') {
        if ($status === 'habis') {
            $where[] = 'b.stok <= 0';
        } elseif ($status === 'hampir_habis') {
            $where[] = 'b.stok > 0 AND b.stok <= b.batas_minimum';
        } elseif ($status === 'tersedia') {
            $where[] = 'b.stok > b.batas_minimum';
        } else {
            throw new ApiError(422, 'validasi_gagal', 'status harus tersedia, hampir_habis, atau habis.', ['status' => 'Nilai tidak dikenal.']);
        }
    }
    $sql = SELECT_BARANG . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY b.nama';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    ok(array_map('format_barang', $st->fetchAll()));
}

if ($method === 'POST') {
    $v = new Validator(body_json());
    $nama = $v->string('nama', 1, 100);
    $kategori = $v->string('kategori', 1, 50);
    $harga = $v->int('harga', 0, BATAS_HARGA);
    $stok = $v->int('stok', 0, BATAS_STOK);
    $batas = $v->int('batas_minimum', 0, BATAS_STOK, false, 5);
    $v->check();

    $st = $pdo->prepare('SELECT 1 FROM barang WHERE nama = ?');
    $st->execute([$nama]);
    if ($st->fetchColumn()) {
        throw new ApiError(409, 'nama_kembar', 'Barang dengan nama itu sudah ada.', ['nama' => 'Sudah dipakai.']);
    }
    $pdo->beginTransaction();
    try {
        $kid = kategori_id($kategori);
        $t = now();
        $pdo->prepare('INSERT INTO barang (nama, kategori_id, harga, stok, batas_minimum, dibuat_pada, diubah_pada) VALUES (?,?,?,?,?,?,?)')
            ->execute([$nama, $kid, $harga, $stok, $batas, $t, $t]);
        $newId = (int)$pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    ok(find_barang($newId), 201);
}

// PUT / PATCH / DELETE butuh ?id=
$id = query_int('id', true);
$lama = find_barang($id);

if ($method === 'DELETE') {
    $st = $pdo->prepare('SELECT 1 FROM transaksi_item WHERE barang_id = ? LIMIT 1');
    $st->execute([$id]);
    if ($st->fetchColumn()) {
        throw new ApiError(409, 'barang_punya_transaksi', 'Barang ini sudah punya riwayat transaksi sehingga tidak boleh dihapus. Ubah stoknya saja.');
    }
    $pdo->prepare('DELETE FROM barang WHERE id = ?')->execute([$id]);
    ok(['pesan' => 'Barang dihapus.', 'id' => $id]);
}

// PUT / PATCH: hanya field yang dikirim yang diubah
$in = body_json();
$v = new Validator($in);
$set = [];
$params = [];
if ($v->has('nama')) {
    $nama = $v->string('nama', 1, 100);
    if ($nama !== null) {
        $st = $pdo->prepare('SELECT 1 FROM barang WHERE nama = ? AND id <> ?');
        $st->execute([$nama, $id]);
        if ($st->fetchColumn()) {
            throw new ApiError(409, 'nama_kembar', 'Barang dengan nama itu sudah ada.', ['nama' => 'Sudah dipakai.']);
        }
        $set[] = 'nama = ?';
        $params[] = $nama;
    }
}
$kategori = $v->has('kategori') ? $v->string('kategori', 1, 50) : null;
if ($v->has('harga')) {
    $harga = $v->int('harga', 0, BATAS_HARGA);
    if ($harga !== null) { $set[] = 'harga = ?'; $params[] = $harga; }
}
if ($v->has('stok')) {
    $stok = $v->int('stok', 0, BATAS_STOK);
    if ($stok !== null) { $set[] = 'stok = ?'; $params[] = $stok; }
}
if ($v->has('batas_minimum')) {
    $batas = $v->int('batas_minimum', 0, BATAS_STOK);
    if ($batas !== null) { $set[] = 'batas_minimum = ?'; $params[] = $batas; }
}
$v->check();
if ($kategori !== null) {
    $set[] = 'kategori_id = ?';
    $params[] = kategori_id($kategori);
}
if (!$set) {
    throw new ApiError(422, 'validasi_gagal', 'Tidak ada field yang diubah. Kirim minimal satu dari: nama, kategori, harga, stok, batas_minimum.');
}
$set[] = 'diubah_pada = ?';
$params[] = now();
$params[] = $id;
$pdo->prepare('UPDATE barang SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($params);
ok(find_barang($id));
