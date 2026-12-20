<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/domain.php';
require __DIR__ . '/../includes/ai.php';

api_start(['POST']);

$v = new Validator(body_json());
$kebutuhan = $v->string('kebutuhan', 3, 500);
$uang = $v->int('uang', 1, 10000000);
$v->check();

// Katalog: hanya barang yang ADA di stok (stok > 0). AI tidak boleh mengarang barang.
$rows = db()->query(SELECT_BARANG . ' WHERE b.stok > 0 ORDER BY b.nama')->fetchAll();
if (!$rows) {
    throw new ApiError(422, 'stok_kosong', 'Tidak ada barang yang tersedia di stok.');
}
$katalog = [];
$daftar = [];
foreach ($rows as $r) {
    $katalog[(int)$r['id']] = $r;
    $daftar[] = sprintf('id=%d | %s | kategori=%s | harga=Rp%d | stok=%d', $r['id'], $r['nama'], $r['kategori'], $r['harga'], $r['stok']);
}

$sistem = "Kamu asisten kasir koperasi kampus. Sarankan barang untuk kebutuhan pembeli HANYA dari daftar stok yang diberikan. "
    . "Pilih hanya barang yang BENAR-BENAR sesuai dengan kebutuhan pembeli. Jangan memilih barang yang tidak relevan hanya demi menghabiskan uang. "
    . "Jangan mengarang barang, id, atau harga. Jumlah tiap barang tidak boleh melebihi stok. "
    . "Total harga (harga x jumlah) semua barang di 'saran' TIDAK BOLEH melebihi uang pembeli. "
    . "Jika uang pembeli tidak cukup untuk barang yang sesuai kebutuhan, isi 'saran' dengan barang sesuai yang masih terjangkau (boleh kosong), "
    . "dan isi 'alternatif' dengan maksimal 3 barang yang sesuai kebutuhan tetapi harganya melebihi uang. Jelaskan singkat di 'ringkasan'. "
    . "Jawab HANYA dengan satu objek JSON tanpa teks lain, format: "
    . '{"saran":[{"barang_id":<angka>,"jumlah":<angka>,"alasan":"<singkat>"}],"alternatif":[{"barang_id":<angka>,"jumlah":<angka>,"alasan":"<singkat>"}],"ringkasan":"<satu atau dua kalimat>"}';
$pengguna = "Kebutuhan pembeli: " . $kebutuhan . "\nUang pembeli: Rp" . $uang . "\n\nDaftar stok:\n" . implode("\n", $daftar);

$teks = ai_chat([
    ['role' => 'system', 'content' => $sistem],
    ['role' => 'user', 'content' => $pengguna],
]);

// Keluaran AI diperiksa dulu: bentuk, id harus ada di stok, jumlah <= stok, total dihitung ulang server.
$hasil = ai_extract_json($teks);
if ($hasil === null || !isset($hasil['saran']) || !is_array($hasil['saran'])) {
    error_log('[koperasi] AI keluaran bukan JSON yang diharapkan');
    throw new ApiError(502, 'ai_keluaran_tidak_valid', 'Jawaban AI tidak bisa dipakai. Silakan cari barang secara manual.');
}

$catatan = [];
$dipilih = [];   // barang_id => [jumlah, alasan]
foreach ($hasil['saran'] as $s) {
    if (!is_array($s)) {
        continue;
    }
    $bid = $s['barang_id'] ?? null;
    $jml = $s['jumlah'] ?? 1;
    if (is_string($bid) && ctype_digit($bid)) { $bid = (int)$bid; }
    if (is_string($jml) && ctype_digit($jml)) { $jml = (int)$jml; }
    if (is_float($jml) && floor($jml) === $jml) { $jml = (int)$jml; }
    if (!is_int($bid) || !isset($katalog[$bid])) {
        $catatan[] = 'Saran dibuang: barang tidak ada di stok.';
        continue;
    }
    if (!is_int($jml) || $jml < 1) {
        $catatan[] = 'Saran ' . $katalog[$bid]['nama'] . ' dibuang: jumlah tidak valid.';
        continue;
    }
    $stok = (int)$katalog[$bid]['stok'];
    if ($jml > $stok) {
        $catatan[] = 'Jumlah ' . $katalog[$bid]['nama'] . " dikurangi ke stok ($stok).";
        $jml = $stok;
    }
    $alasan = isset($s['alasan']) && is_string($s['alasan']) ? mb_substr(trim($s['alasan']), 0, 200) : '';
    if (isset($dipilih[$bid])) {
        $dipilih[$bid][0] = min($stok, $dipilih[$bid][0] + $jml);
    } else {
        $dipilih[$bid] = [$jml, $alasan];
    }
}

// Pastikan total tidak melebihi uang pembeli (hitung ulang di server).
$saran = [];
$total = 0;
foreach ($dipilih as $bid => [$jml, $alasan]) {
    $harga = (int)$katalog[$bid]['harga'];
    $sisa = $uang - $total;
    $maks = $harga > 0 ? intdiv($sisa, $harga) : $jml;
    if ($maks < 1) {
        $catatan[] = $katalog[$bid]['nama'] . ' dibuang: melebihi uang pembeli.';
        continue;
    }
    if ($jml > $maks) {
        $catatan[] = 'Jumlah ' . $katalog[$bid]['nama'] . " dikurangi ke $maks agar tidak melebihi uang pembeli.";
        $jml = $maks;
    }
    $sub = $harga * $jml;
    $total += $sub;
    $saran[] = [
        'barang_id' => $bid,
        'nama'      => $katalog[$bid]['nama'],
        'kategori'  => $katalog[$bid]['kategori'],
        'harga'     => $harga,
        'jumlah'    => $jml,
        'subtotal'  => $sub,
        'alasan'    => $alasan,
    ];
}
// Alternatif: barang sesuai kebutuhan tetapi MELEBIHI uang. Bukan bagian dari saran/total; hanya informasi kekurangan uang.
$alternatif = [];
$sisaUang = $uang - $total;
$sudah = array_column($saran, 'barang_id');
foreach (($hasil['alternatif'] ?? []) as $s2) {
    if (count($alternatif) >= 3) {
        break;
    }
    if (!is_array($s2)) {
        continue;
    }
    $bid = $s2['barang_id'] ?? null;
    $jml = $s2['jumlah'] ?? 1;
    if (is_string($bid) && ctype_digit($bid)) { $bid = (int)$bid; }
    if (is_string($jml) && ctype_digit($jml)) { $jml = (int)$jml; }
    if (!is_int($bid) || !isset($katalog[$bid]) || in_array($bid, $sudah, true)) {
        continue;
    }
    $jml = (is_int($jml) && $jml >= 1) ? min($jml, (int)$katalog[$bid]['stok']) : 1;
    $sub = (int)$katalog[$bid]['harga'] * $jml;
    if ($sub <= $sisaUang) {
        continue; // muat di uang yang ada, bukan alternatif "kurang uang"
    }
    $sudah[] = $bid;
    $alternatif[] = [
        'barang_id' => $bid,
        'nama'      => $katalog[$bid]['nama'],
        'kategori'  => $katalog[$bid]['kategori'],
        'harga'     => (int)$katalog[$bid]['harga'],
        'jumlah'    => $jml,
        'subtotal'  => $sub,
        'kekurangan' => $sub - $sisaUang,
        'alasan'    => isset($s2['alasan']) && is_string($s2['alasan']) ? mb_substr(trim($s2['alasan']), 0, 200) : '',
    ];
}

$ringkasanAI = isset($hasil['ringkasan']) && is_string($hasil['ringkasan']) ? mb_substr(trim($hasil['ringkasan']), 0, 300) : '';
if (!$saran && !$alternatif) {
    $pesan = 'Tidak ada saran yang cocok untuk kebutuhan dan uang ini.' . ($ringkasanAI !== '' ? ' ' . $ringkasanAI : '') . ' Silakan cari barang secara manual.';
    throw new ApiError(422, 'ai_tanpa_saran', $pesan, ['catatan' => $catatan]);
}

$ringkasan = $ringkasanAI;
ok([
    'kebutuhan' => $kebutuhan,
    'uang'      => $uang,
    'saran'     => $saran,
    'alternatif' => $alternatif,
    'total'     => $total,
    'sisa_uang' => $uang - $total,
    'ringkasan' => $ringkasan,
    'catatan'   => $catatan,
    'pesan'     => 'Ini hanya saran. Kasir boleh mengganti pilihan sebelum dijual.',
]);