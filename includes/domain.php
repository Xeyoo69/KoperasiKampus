<?php
declare(strict_types=1);

/** Aturan bisnis bersama: format barang, ambil/lock barang, kategori. */

const SELECT_BARANG = 'SELECT b.id, b.nama, k.nama AS kategori, b.harga, b.stok, b.batas_minimum
                       FROM barang b JOIN kategori k ON k.id = b.kategori_id';

/**
 * Bentuk jawaban barang. Hampir habis = stok <= batas_minimum (batas diisi per barang).
 * Barang habis tetap tampil, tetapi tidak bisa dijual.
 */
function format_barang(array $r): array
{
    $stok = (int)$r['stok'];
    $batas = (int)$r['batas_minimum'];
    return [
        'id'            => (int)$r['id'],
        'nama'          => $r['nama'],
        'kategori'      => $r['kategori'],
        'harga'         => (int)$r['harga'],
        'stok'          => $stok,
        'batas_minimum' => $batas,
        'habis'         => $stok <= 0,
        'bisa_dijual'   => $stok > 0,
        'hampir_habis'  => $stok <= $batas,
    ];
}

function find_barang(int $id): array
{
    $st = db()->prepare(SELECT_BARANG . ' WHERE b.id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
        throw new ApiError(404, 'barang_tidak_ada', 'Barang tidak ditemukan.');
    }
    return format_barang($row);
}

function kategori_id(string $nama): int
{
    $st = db()->prepare('SELECT id FROM kategori WHERE nama = ?');
    $st->execute([$nama]);
    $id = $st->fetchColumn();
    if ($id !== false) {
        return (int)$id;
    }
    db()->prepare('INSERT INTO kategori (nama) VALUES (?)')->execute([$nama]);
    return (int)db()->lastInsertId();
}

function format_transaksi(array $r): array
{
    return [
        'id'              => (int)$r['id'],
        'kode'            => $r['kode'],
        'kasir'           => $r['kasir'] ?? null,
        'total'           => (int)$r['total'],
        'catatan'         => $r['catatan'],
        'status'          => $r['status'],
        'dibuat_pada'     => $r['dibuat_pada'],
        'dibatalkan_pada' => $r['dibatalkan_pada'],
        'alasan_batal'    => $r['alasan_batal'],
    ];
}

function transaksi_items(int $trxId): array
{
    $st = db()->prepare('SELECT barang_id, nama_barang, harga, jumlah, subtotal FROM transaksi_item WHERE transaksi_id = ? ORDER BY id');
    $st->execute([$trxId]);
    return array_map(fn($i) => [
        'barang_id'   => (int)$i['barang_id'],
        'nama_barang' => $i['nama_barang'],
        'harga'       => (int)$i['harga'],
        'jumlah'      => (int)$i['jumlah'],
        'subtotal'    => (int)$i['subtotal'],
    ], $st->fetchAll());
}

function find_transaksi(int $id): array
{
    $st = db()->prepare('SELECT t.*, u.nama AS kasir FROM transaksi t JOIN users u ON u.id = t.user_id WHERE t.id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
        throw new ApiError(404, 'transaksi_tidak_ada', 'Transaksi tidak ditemukan.');
    }
    $t = format_transaksi($row);
    $t['items'] = transaksi_items($id);
    return $t;
}
