<?php
// Tes API otomatis (SQLite + mock AI). Jalankan lewat tests/run.sh
$base = 'http://127.0.0.1:8081/api/';
$jar = sys_get_temp_dir() . '/koperasi_jar_' . getmypid();
@unlink($jar);
$pass = 0; $fail = 0;
function call($m, $path, $body = null, $ct = true, $cookie = true) {
    global $base, $jar;
    $ch = curl_init($base . $path);
    $h = [];
    if ($ct) $h[] = 'Content-Type: application/json';
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 30]);
    if ($cookie) curl_setopt_array($ch, [CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body));
    $r = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode((string)$r, true), (string)$r];
}
function t($name, $cond, $extra = '') { global $pass, $fail; if ($cond) $pass++; else { $fail++; echo "GAGAL: $name $extra\n"; } }
function mode($m) { file_put_contents(__DIR__ . '/tmp/mode', $m); }

// --- auth
[$c] = call('GET', 'barang.php', null, true, false); t('tanpa login 401', $c === 401);
[$c, $j] = call('POST', 'login.php', ['username' => 'penjaga', 'password' => 'salah']); t('login salah 401', $c === 401 && $j['error']['kode'] === 'login_gagal');
[$c, $j] = call('POST', 'login.php', ['username' => '', 'password' => '']); t('login kosong 422', $c === 422);
[$c, $j] = call('POST', 'login.php', '{rusak'); t('json rusak 400', $c === 400);
[$c] = call('POST', 'login.php', ['username' => 'a', 'password' => 'b'], false); t('tanpa content-type 415', $c === 415);
[$c] = call('GET', 'login.php'); t('metode salah 405', $c === 405);
[$c, $j] = call('POST', 'login.php', ['username' => 'penjaga', 'password' => 'penjaga123']); t('login ok', $c === 200 && $j['data']['role'] === 'penjaga');
[$c, $j] = call('GET', 'me.php'); t('me', $c === 200 && $j['data']['username'] === 'penjaga');

// --- barang
[$c, $j] = call('GET', 'barang.php'); t('list barang', $c === 200 && count($j['data']) === 11);
$names = array_column($j['data'], 'nama'); t('barang habis tetap tampil', in_array('Mie instan', $names, true));
$mie = array_values(array_filter($j['data'], fn($b) => $b['nama'] === 'Mie instan'))[0];
t('flag habis', $mie['habis'] === true && $mie['bisa_dijual'] === false);
[$c, $j] = call('GET', 'barang.php?q=pen'); t('cari nama', $c === 200 && count($j['data']) === 3, json_encode(array_column($j['data'] ?? [], 'nama'))); // Pulpen, Pensil, Penghapus
[$c, $j] = call('GET', 'barang.php?kategori=makan'); t('cari kategori', count($j['data']) === 3);
[$c, $j] = call('GET', 'barang.php?q=pen&kategori=alat'); t('gabung q+kategori', count($j['data']) === 3);
[$c, $j] = call('GET', 'barang.php?q=%25'); t('LIKE % di-escape', $c === 200 && count($j['data']) === 0);
[$c, $j] = call('GET', 'barang.php?status=habis'); t('filter habis', count($j['data']) === 1);
[$c, $j] = call('GET', 'barang.php?status=ngawur'); t('status ngawur 422', $c === 422);
[$c, $j] = call('GET', 'barang.php?id=abc'); t('id bukan angka 422', $c === 422);
[$c, $j] = call('GET', 'barang.php?id=9999'); t('id tak ada 404', $c === 404);
[$c, $j] = call('POST', 'barang.php', ['nama' => 'Spidol', 'kategori' => 'Alat tulis', 'harga' => 6000, 'stok' => 10, 'batas_minimum' => 3]);
t('tambah barang 201', $c === 201 && $j['data']['nama'] === 'Spidol'); $spidol = $j['data']['id'] ?? 0;
[$c, $j] = call('POST', 'barang.php', ['nama' => 'spidol', 'kategori' => 'Alat tulis', 'harga' => 1, 'stok' => 1]); t('nama kembar 409', $c === 409);
[$c, $j] = call('POST', 'barang.php', ['nama' => '', 'kategori' => 'x', 'harga' => -5, 'stok' => 'abc']); t('validasi barang 422', $c === 422 && isset($j['error']['detail']['harga']) && isset($j['error']['detail']['stok']));
[$c, $j] = call('POST', 'barang.php', ['nama' => 'Baru', 'kategori' => 'Kategori Baru', 'harga' => 1.5, 'stok' => 1]); t('harga desimal ditolak', $c === 422);
[$c, $j] = call('POST', 'barang.php', ['nama' => 'Baru', 'kategori' => 'Kategori Baru', 'harga' => 99999999999, 'stok' => 1]); t('harga terlalu besar', $c === 422);
[$c, $j] = call('PATCH', "barang.php?id=$spidol", ['harga' => 6500, 'batas_minimum' => 12]); t('patch', $c === 200 && $j['data']['harga'] === 6500 && $j['data']['hampir_habis'] === true);
[$c, $j] = call('PUT', "barang.php?id=$spidol", []); t('patch kosong 422', $c === 422);
[$c, $j] = call('PUT', 'barang.php?id=9999', ['harga' => 1]); t('put tak ada 404', $c === 404);
[$c, $j] = call('GET', 'kategori.php'); t('kategori', $c === 200 && count($j['data']) === 3);
[$c, $j] = call('DELETE', "barang.php?id=$spidol"); t('hapus barang tanpa transaksi', $c === 200);
[$c, $j] = call('GET', 'barang_hampir_habis.php'); $hh = array_column($j['data'], 'nama');
t('hampir habis per barang', $c === 200 && in_array('Pulpen', $hh) && in_array('Kertas folio', $hh) && in_array('Mie instan', $hh) && !in_array('Roti', $hh), json_encode($hh));

// --- transaksi
$ids = []; foreach (call('GET', 'barang.php')[1]['data'] as $b) $ids[$b['nama']] = $b;
$pulpen = $ids['Pulpen']['id']; $roti = $ids['Roti']['id']; $mieId = $ids['Mie instan']['id'];
[$c, $j] = call('POST', 'transaksi.php', ['items' => [['barang_id' => $pulpen, 'jumlah' => 4]]]); t('jumlah > stok 422', $c === 422 && $j['error']['kode'] === 'stok_tidak_cukup');
[$c, $j] = call('POST', 'transaksi.php', ['items' => [['barang_id' => $mieId, 'jumlah' => 1]]]); t('barang habis ditolak API', $c === 422);
[$c, $j] = call('POST', 'transaksi.php', ['items' => []]); t('items kosong 422', $c === 422);
[$c, $j] = call('POST', 'transaksi.php', ['items' => [['barang_id' => $roti, 'jumlah' => 0]]]); t('jumlah 0 ditolak', $c === 422);
[$c, $j] = call('POST', 'transaksi.php', ['items' => [['barang_id' => $roti, 'jumlah' => 2], ['barang_id' => $mieId, 'jumlah' => 1]]]);
t('satu baris buruk = semua gagal', $c === 422);
t('stok roti tidak berubah (rollback)', call('GET', "barang.php?id=$roti")[1]['data']['stok'] === 12);
[$c, $j] = call('POST', 'transaksi.php', ['catatan' => 'tes', 'items' => [['barang_id' => $roti, 'jumlah' => 2], ['barang_id' => $pulpen, 'jumlah' => 3]]]);
t('simpan transaksi 201', $c === 201 && $j['data']['total'] === 2 * 3500 + 3 * 2500 && $j['data']['status'] === 'selesai', json_encode($j)); $trx = $j['data']['id'] ?? 0;
t('stok roti berkurang', call('GET', "barang.php?id=$roti")[1]['data']['stok'] === 10);
$p = call('GET', "barang.php?id=$pulpen")[1]['data']; t('pulpen habis & tak bisa dijual', $p['stok'] === 0 && $p['habis'] && !$p['bisa_dijual']);
[$c, $j] = call('POST', 'transaksi.php', ['items' => [['barang_id' => $roti, 'jumlah' => 1], ['barang_id' => $roti, 'jumlah' => 1]]]); t('baris kembar digabung', $c === 201 && count($j['data']['items']) === 1 && $j['data']['items'][0]['jumlah'] === 2); $trx2 = $j['data']['id'] ?? 0;
[$c, $j] = call('GET', "transaksi.php?id=$trx"); t('detail transaksi', $c === 200 && count($j['data']['items']) === 2);
[$c, $j] = call('GET', 'transaksi.php'); t('list transaksi', $c === 200 && count($j['data']) === 2);

// --- batal
[$c, $j] = call('POST', 'transaksi_batal.php', ['id' => $trx, 'alasan' => 'salah input']); t('batal ok', $c === 200 && $j['data']['status'] === 'dibatalkan' && $j['data']['alasan_batal'] === 'salah input');
t('stok kembali', call('GET', "barang.php?id=$pulpen")[1]['data']['stok'] === 3 && call('GET', "barang.php?id=$roti")[1]['data']['stok'] === 10);
[$c, $j] = call('POST', 'transaksi_batal.php', ['id' => $trx]); t('batal dua kali 409', $c === 409);
t('stok tak bertambah dua kali', call('GET', "barang.php?id=$pulpen")[1]['data']['stok'] === 3);
[$c, $j] = call('POST', 'transaksi_batal.php', ['id' => 9999]); t('batal tak ada 404', $c === 404);
[$c, $j] = call('POST', 'transaksi_batal.php', ['id' => 'x']); t('batal id salah 422', $c === 422);
t('transaksi batal tetap ada', call('GET', "transaksi.php?id=$trx")[1]['data']['status'] === 'dibatalkan');
[$c, $j] = call('GET', 'transaksi.php?status=dibatalkan'); t('filter dibatalkan', count($j['data']) === 1);
[$c, $j] = call('DELETE', "barang.php?id=$roti"); t('hapus barang bertransaksi 409', $c === 409);
[$c, $j] = call('DELETE', 'transaksi.php?id=1'); t('transaksi tak bisa dihapus 405', $c === 405);

// --- riwayat
[$c, $j] = call('GET', "riwayat_barang.php?barang_id=$roti"); t('riwayat', $c === 200 && count($j['data']['riwayat']) === 2 && $j['data']['ringkasan']['total_terjual'] === 2 && $j['data']['ringkasan']['total_dibatalkan'] === 2, json_encode($j['data']['ringkasan'] ?? null));
$st = array_column($j['data']['riwayat'], 'status'); t('riwayat memuat batal', in_array('dibatalkan', $st) && in_array('selesai', $st));
[$c] = call('GET', 'riwayat_barang.php'); t('riwayat tanpa id 422', $c === 422);

// --- AI
$ai = ['kebutuhan' => 'praktikum besok', 'uang' => 30000];
mode('ok'); [$c, $j] = call('POST', 'rekomendasi.php', $ai); t('AI ok', $c === 200 && $j['data']['total'] === 2 * 2000 + 1500 && $j['data']['sisa_uang'] === 30000 - 5500, json_encode($j));
mode('invented'); [$c, $j] = call('POST', 'rekomendasi.php', $ai); t('AI mengarang dibuang', $c === 200 && count($j['data']['saran']) === 1 && $j['data']['saran'][0]['barang_id'] === 4 && count($j['data']['catatan']) >= 1);
mode('overbudget'); [$c, $j] = call('POST', 'rekomendasi.php', ['kebutuhan' => 'hemat', 'uang' => 10000]);
t('AI lewat uang dipangkas', $c === 200 && $j['data']['total'] <= 10000 && $j['data']['total'] > 0, json_encode($j['data'] ?? $j));
foreach ($j['data']['saran'] ?? [] as $s) { $b = call('GET', 'barang.php?id=' . $s['barang_id'])[1]['data']; t('jumlah AI <= stok', $s['jumlah'] <= $b['stok']); }
mode('garbage'); [$c, $j] = call('POST', 'rekomendasi.php', $ai); t('AI ngawur 502', $c === 502 && $j['error']['kode'] === 'ai_keluaran_tidak_valid');
mode('fail500'); [$c, $j, $raw] = call('POST', 'rekomendasi.php', $ai); t('AI 500 -> 502 tanpa bocor', $c === 502 && strpos($raw, 'boom') === false && strpos($raw, 'testkey') === false);
mode('onlyinvented'); [$c, $j] = call('POST', 'rekomendasi.php', $ai); t('semua karangan -> 422', $c === 422);
mode('slow'); $t0 = microtime(true); [$c, $j] = call('POST', 'rekomendasi.php', $ai); t('AI lambat 504', $c === 504 && $j['error']['kode'] === 'ai_lambat', "$c"); t('timeout dihormati', microtime(true) - $t0 < 4);
[$c, $j] = call('POST', 'rekomendasi.php', ['kebutuhan' => 'a', 'uang' => 0]); t('validasi AI 422', $c === 422);

// --- logout
[$c] = call('POST', 'logout.php', null, false); t('logout', $c === 200);
[$c] = call('GET', 'me.php'); t('setelah logout 401', $c === 401);
@unlink($jar);
echo "\nLulus: $pass, Gagal: $fail\n";
exit($fail ? 1 : 0);
