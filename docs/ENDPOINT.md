# Daftar Endpoint API — Koperasi Kampus

Basis alamat (XAMPP): `http://localhost/koperasi-kampus/api/`

## Aturan umum
- Semua body dan jawaban berupa **JSON**. Permintaan `POST/PUT/PATCH` wajib memakai header `Content-Type: application/json`.
- Semua endpoint **wajib login** (sesi lewat cookie `KOPERASI_SESI`), kecuali `login.php`. Di Postman cookie tersimpan otomatis setelah login.
- Format jawaban seragam:
  ```json
  { "ok": true,  "data": { } }
  { "ok": false, "error": { "kode": "kode_galat", "pesan": "Penjelasan untuk manusia", "detail": { } } }
  ```
- Kode status: `200` berhasil, `201` dibuat, `400` JSON rusak, `401` belum login, `404` tidak ditemukan, `405` metode salah, `409` bentrok (nama kembar, sudah dibatalkan, dll.), `415` Content-Type salah, `422` validasi/aturan bisnis gagal, `500` galat server, `502/503/504` AI tidak tersedia/lambat/jawabannya tidak valid.
- Uang dalam rupiah (bilangan bulat). Waktu: `YYYY-MM-DD HH:MM:SS` (WIB).

## Ringkasan

| No | Metode | Alamat | Fungsi |
|----|--------|--------|--------|
| 1 | POST | `login.php` | Masuk (pengurus / penjaga) |
| 2 | POST | `logout.php` | Keluar |
| 3 | GET | `me.php` | Siapa yang sedang login |
| 4 | GET | `barang.php` | Daftar barang + cari nama/kategori; `?id=` untuk satu barang |
| 5 | POST | `barang.php` | Tambah barang |
| 6 | PUT / PATCH | `barang.php?id=` | Ubah barang (field yang dikirim saja) |
| 7 | DELETE | `barang.php?id=` | Hapus barang (hanya bila belum pernah ada transaksi) |
| 8 | GET | `kategori.php` | Daftar kategori |
| 9 | GET | `barang_hampir_habis.php` | Barang dengan stok ≤ batas minimum |
| 10 | POST | `transaksi.php` | Simpan penjualan (stok berkurang otomatis) |
| 11 | GET | `transaksi.php` | Daftar transaksi; `?id=` untuk detail |
| 12 | POST | `transaksi_batal.php` | Batalkan transaksi (stok kembali, catatan tetap) |
| 13 | GET | `riwayat_barang.php?barang_id=` | Riwayat penjualan satu barang |
| 14 | POST | `rekomendasi.php` | Saran barang dari AI (OmniRoute) |

---

## 1. `POST login.php`
Masuk. Akun demo: `pengurus / pengurus123`, `penjaga / penjaga123`.

Permintaan:
```json
{ "username": "penjaga", "password": "penjaga123" }
```
Jawaban `200`:
```json
{ "ok": true, "data": { "id": 2, "username": "penjaga", "nama": "Penjaga Koperasi", "role": "penjaga" } }
```
Galat: `401 login_gagal` (nama pengguna/sandi salah), `422 validasi_gagal` (field kosong).

## 2. `POST logout.php`
Tanpa body. Jawaban `200`: `{ "ok": true, "data": { "pesan": "Berhasil keluar." } }`

## 3. `GET me.php`
Jawaban `200`: data pengguna seperti login. `401 belum_login` bila belum masuk.

## 4. `GET barang.php`
Parameter opsional (boleh digabung):

| Parameter | Arti |
|-----------|------|
| `q` | Cari di **nama** barang (mengandung teks) |
| `kategori` | Cari di **kategori** (mengandung teks, tidak peka huruf besar/kecil) |
| `status` | `tersedia`, `hampir_habis`, atau `habis` |
| `id` | Ambil satu barang |

Barang yang **habis tetap ikut tampil**, ditandai `"habis": true` dan `"bisa_dijual": false`.

Contoh: `GET barang.php?q=pulpen`
```json
{ "ok": true, "data": [ {
  "id": 1, "nama": "Pulpen", "kategori": "Alat tulis", "harga": 2500,
  "stok": 3, "batas_minimum": 5,
  "habis": false, "bisa_dijual": true, "hampir_habis": true
} ] }
```
Galat: `422` (status/id tidak valid), `404` (untuk `?id=` yang tidak ada).

## 5. `POST barang.php`
Tambah barang. Kategori baru otomatis dibuat bila belum ada.

Permintaan:
```json
{ "nama": "Spidol", "kategori": "Alat tulis", "harga": 6000, "stok": 10, "batas_minimum": 3 }
```
`batas_minimum` opsional (bawaan 5). Aturan: nama 1–100 karakter, harga 0–10.000.000, stok 0–100.000, semuanya bilangan bulat.

Jawaban `201`:
```json
{ "ok": true, "data": { "id": 12, "nama": "Spidol", "kategori": "Alat tulis", "harga": 6000, "stok": 10,
  "batas_minimum": 3, "habis": false, "bisa_dijual": true, "hampir_habis": false } }
```
Galat: `409 nama_kembar`, `422 validasi_gagal` (rincian per field di `detail`).

## 6. `PUT` / `PATCH barang.php?id=12`
Ubah barang; hanya field yang dikirim yang diubah (`nama`, `kategori`, `harga`, `stok`, `batas_minimum`).

Permintaan: `{ "harga": 6500, "batas_minimum": 12 }`

Jawaban `200`: barang terbaru (bentuk seperti nomor 5). Galat: `404`, `409`, `422` (juga bila tidak ada field sama sekali).

## 7. `DELETE barang.php?id=12`
Jawaban `200`: `{ "ok": true, "data": { "pesan": "Barang dihapus.", "id": 12 } }`

Galat: `409 barang_punya_transaksi` bila barang sudah pernah ada di transaksi (jejak harus utuh), `404`.

## 8. `GET kategori.php`
```json
{ "ok": true, "data": [ { "id": 1, "nama": "Alat tulis", "jumlah_barang": 5 }, { "id": 2, "nama": "Makanan", "jumlah_barang": 3 } ] }
```

## 9. `GET barang_hampir_habis.php`
Barang dengan `stok <= batas_minimum` (batas diisi **per barang**). Barang yang sudah habis ikut tampil. Diurutkan dari yang paling kritis.
```json
{ "ok": true, "data": [
  { "id": 8, "nama": "Mie instan", "kategori": "Makanan", "harga": 3500, "stok": 0, "batas_minimum": 6,
    "habis": true, "bisa_dijual": false, "hampir_habis": true },
  { "id": 1, "nama": "Pulpen", "kategori": "Alat tulis", "harga": 2500, "stok": 3, "batas_minimum": 5,
    "habis": false, "bisa_dijual": true, "hampir_habis": true }
] }
```

## 10. `POST transaksi.php`
Simpan penjualan. Stok berkurang otomatis. Baris dengan `barang_id` kembar digabung. Seluruh transaksi berjalan dalam satu transaksi basis data: **satu baris bermasalah = tidak ada yang tersimpan**.

Permintaan:
```json
{ "catatan": "beli roti", "items": [ { "barang_id": 6, "jumlah": 2 } ] }
```
Jawaban `201`:
```json
{ "ok": true, "data": {
  "id": 1, "kode": "TRX-20261220-0001", "kasir": "Penjaga Koperasi", "total": 7000, "catatan": "beli roti",
  "status": "selesai", "dibuat_pada": "2026-12-20 15:07:26", "dibatalkan_pada": null, "alasan_batal": null,
  "items": [ { "barang_id": 6, "nama_barang": "Roti", "harga": 3500, "jumlah": 2, "subtotal": 7000 } ] } }
```
Galat `422 stok_tidak_cukup` (barang habis atau jumlah > stok):
```json
{ "ok": false, "error": { "kode": "stok_tidak_cukup", "pesan": "Transaksi ditolak, tidak ada yang disimpan.",
  "detail": { "barang_8": "Mie instan sudah habis dan tidak bisa dijual." } } }
```
Juga `422 validasi_gagal` (items kosong, jumlah < 1, dll.).

## 11. `GET transaksi.php`
Daftar transaksi terbaru dulu. Parameter opsional: `status` (`selesai`/`dibatalkan`), `limit` (1–200, bawaan 50), `id` (detail lengkap beserta `items`, bentuk seperti nomor 10).

## 12. `POST transaksi_batal.php`
Transaksi **tidak dihapus**, hanya dibatalkan: stok kembali, catatan tetap ada.

Permintaan: `{ "id": 1, "alasan": "salah input" }` (`alasan` opsional)

Jawaban `200`: transaksi dengan `"status": "dibatalkan"`, `dibatalkan_pada`, dan `alasan_batal` terisi; `items` tetap ada.

Galat: `409 sudah_dibatalkan` (pembatalan kedua ditolak, stok tidak bertambah dua kali), `404`, `422`.

## 13. `GET riwayat_barang.php?barang_id=6`
Kapan terjual, berapa, dan mana yang dibatalkan.
```json
{ "ok": true, "data": {
  "barang": { "id": 6, "nama": "Roti", "kategori": "Makanan", "harga": 3500, "stok": 12, "batas_minimum": 5,
              "habis": false, "bisa_dijual": true, "hampir_habis": false },
  "ringkasan": { "total_terjual": 0, "total_dibatalkan": 2, "jumlah_transaksi": 1 },
  "riwayat": [ { "transaksi_id": 1, "kode": "TRX-20261220-0001", "waktu": "2026-12-20 15:07:26",
                 "jumlah": 2, "harga": 3500, "subtotal": 7000, "status": "dibatalkan",
                 "dibatalkan_pada": "2026-12-20 15:07:26", "alasan_batal": "salah input" } ] } }
```
Galat: `422` bila `barang_id` tidak ada/bukan angka, `404` bila barang tidak ditemukan.

## 14. `POST rekomendasi.php`
Saran barang dari AI lewat OmniRoute. **Hanya saran** (tidak mengubah stok/data). Server mengirim katalog stok (stok > 0) ke AI, lalu memeriksa keluarannya:
- `barang_id` yang tidak ada di stok dibuang (AI tidak boleh mengarang);
- `jumlah` yang melebihi stok dikurangi ke stok;
- total dihitung ulang di server dan dipangkas bila melebihi uang pembeli.

Permintaan:
```json
{ "kebutuhan": "besok praktikum", "uang": 30000 }
```
(`kebutuhan` 3–500 karakter, `uang` 1–10.000.000 bilangan bulat)

Jawaban `200`:
```json
{ "ok": true, "data": {
  "kebutuhan": "besok praktikum", "uang": 30000,
  "saran": [
    { "barang_id": 4, "nama": "Pensil 2B", "kategori": "Alat tulis", "harga": 2000, "jumlah": 2, "subtotal": 4000, "alasan": "pensil" },
    { "barang_id": 5, "nama": "Penghapus", "kategori": "Alat tulis", "harga": 1500, "jumlah": 1, "subtotal": 1500, "alasan": "hapus" } ],
  "total": 5500, "sisa_uang": 24500, "ringkasan": "Paket praktikum", "catatan": [],
  "pesan": "Ini hanya saran. Kasir boleh mengganti pilihan sebelum dijual." } }
```
Galat (penjualan tetap bisa jalan; pesan ditampilkan ke kasir):

| Status | Kode | Arti |
|--------|------|------|
| 503 | `ai_belum_diatur` / `ai_tidak_tersedia` | API key/model belum diisi atau AI tidak terjangkau |
| 504 | `ai_lambat` | Melewati batas waktu (`ai.timeout` di `config/config.php`) |
| 502 | `ai_galat` / `ai_jawaban_kosong` / `ai_keluaran_tidak_valid` | AI membalas galat/kosong/bukan JSON yang diharapkan |
| 422 | `ai_tanpa_saran` | Tidak ada saran valid setelah diperiksa |
| 422 | `validasi_gagal` | Input tidak valid |

Contoh: `{ "ok": false, "error": { "kode": "ai_lambat", "pesan": "AI terlalu lama merespons. Penjualan tetap jalan, silakan cari barang secara manual." } }`
