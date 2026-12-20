# Koperasi Kampus

Aplikasi web koperasi kampus: data barang, penjualan dengan stok otomatis, pembatalan transaksi, daftar barang hampir habis, riwayat per barang, dan saran barang dari AI (OmniRoute). PHP + MySQL (tanpa framework) dan JavaScript biasa. Ujian Akhir Praktikum Pemrograman API (PMI 1326).

## Dokumen
- `docs/KEBUTUHAN.md` — daftar kebutuhan hasil analisis rekaman (yang dibuat, yang tidak dibuat, asumsi)
- `docs/ENDPOINT.md` — daftar endpoint (metode, alamat, fungsi, contoh permintaan dan jawaban)
- `sql/schema.sql` — skema basis data + data awal

## Cara menjalankan (XAMPP)
1. Salin folder ini ke `C:\xampp\htdocs\koperasi-kampus`.
2. Nyalakan **Apache** dan **MySQL** di XAMPP Control Panel.
3. Impor basis data: buka `http://localhost/phpmyadmin` → Import → pilih `sql/schema.sql` → Go (atau `mysql -u root < sql/schema.sql`).
4. Isi rahasia AI: salin `config/secret.example.php` menjadi `config/secret.php`, isi `api_key` dan `model` dari Zoom ujian. `config/secret.php` sudah ada di `.gitignore`, jangan di-commit.
5. Buka `http://localhost/koperasi-kampus/`. Akun demo: `pengurus / pengurus123` dan `penjaga / penjaga123`.

Jika MySQL memakai kata sandi, tambahkan di `config/secret.php`: `'db' => ['pass' => 'sandi_anda']`.
Tanpa API key aplikasi tetap jalan; hanya tombol "Minta saran" yang menampilkan pesan bahwa AI belum tersedia.

### Jika AI gagal di XAMPP/Windows
- Galat sertifikat SSL (curl 60): unduh `cacert.pem`, lalu isi `'ca_bundle' => 'C:/xampp/php/extras/ssl/cacert.pem'` pada bagian `ai` di `config/secret.php`.
- Pastikan ekstensi curl aktif di `php.ini` (`extension=curl`), lalu restart Apache.
- Galat dicatat (tanpa API key) di `C:\xampp\apache\logs\error.log` atau `C:\xampp\php\logs\php_error_log`.

## Struktur
```
index.html            tampilan (satu halaman)
assets/               app.js (logika tampilan), style.css
api/                  endpoint (satu berkas per sumber daya)
includes/             bootstrap, validasi, login, aturan bisnis, klien AI
config/               config.php (aman), secret.example.php (contoh), secret.php (RAHASIA, tidak di-commit)
sql/schema.sql        skema + data awal
docs/                 kebutuhan dan daftar endpoint
tests/                tes otomatis lokal (SQLite + mock AI), opsional
```

## Keamanan dasar
| Hal | Penerapan |
|-----|-----------|
| API key | Hanya di `config/secret.php` / variabel lingkungan, dibaca di server (`includes/ai.php`). Tidak ada di JavaScript, tidak di repo, tidak muncul di pesan galat. |
| Login | Sesi PHP (cookie HttpOnly, SameSite=Lax, `session_regenerate_id` saat login). Kata sandi disimpan sebagai hash (`password_hash`/`password_verify`). |
| Validasi | Semua input divalidasi di server (tipe, rentang, panjang). Aturan stok ditegakkan di server, bukan hanya di tampilan. |
| SQL | Seluruhnya prepared statement. Pencarian LIKE meng-escape `%` dan `_`. |
| XSS | Tampilan menyusun DOM dengan `textContent`; teks dari database tidak pernah dimasukkan sebagai HTML. |
| CSRF | Permintaan tulis wajib `Content-Type: application/json` + cookie SameSite=Lax. |
| Galat | Selalu JSON dengan kode dan pesan jelas; detail teknis hanya di log server. |
| Akses file | `config/` dan `includes/` ditutup lewat `.htaccess` (Apache). |

## Aturan bisnis penting (untuk demo)
- Stok berkurang otomatis saat transaksi disimpan; pemeriksaan memakai penguncian baris (`SELECT ... FOR UPDATE`) sehingga dua kasir tidak bisa menjual stok yang sama bersamaan. Satu baris bermasalah = seluruh transaksi dibatalkan (rollback).
- Barang habis tetap tampil, bertanda "Habis", tombol jual nonaktif, dan ditolak juga oleh API.
- Transaksi tidak dihapus, hanya dibatalkan: stok kembali, status menjadi `dibatalkan`, catatan tetap ada. Pembatalan kedua ditolak (409).
- Hampir habis = `stok <= batas_minimum` (batas diisi per barang).
- AI hanya memberi saran; hasilnya diperiksa dan dihitung ulang di server (`api/rekomendasi.php`), dan kasir bisa mengubah keranjang sebelum menjual.

## Petunjuk cepat untuk perubahan kecil saat demo
| Ingin mengubah | Buka |
|----------------|------|
| Batas "hampir habis" | `api/barang_hampir_habis.php` dan `format_barang()` di `includes/domain.php` (`stok <= batas_minimum`) |
| Aturan validasi (harga/stok maks.) | konstanta `BATAS_HARGA`, `BATAS_STOK` di `api/barang.php` |
| Isi perintah ke AI | variabel `$sistem` di `api/rekomendasi.php` |
| Batas waktu AI | `timeout` di `config/config.php` |
| Kolom/teks tampilan | `index.html`, `assets/app.js` |

## Tes otomatis (opsional)
`bash tests/run.sh` — menjalankan 67 cek API dengan SQLite dan AI palsu (tanpa MySQL/API key asli).
