# Daftar Kebutuhan — Aplikasi Koperasi Kampus

Disusun sendiri dari rekaman percakapan developer (Peter) dengan calon pengguna: penjaga toko (Shopkeeper), pengurus/pengelola (Manager), dan asisten. Fokus pada **keputusan akhir** mereka; hal yang sempat disebut lalu ditolak tidak dibuat.

## A. Masalah yang ingin diselesaikan
1. Stok di buku tidak cocok dengan stok di rak (contoh: pulpen di buku 20, di rak tinggal 3).
2. Antrean mahasiswa panjang karena harga dicari di kertas tempel.
3. Pengurus ingin koperasi rapi: barang masuk/keluar tercatat dan ada jejaknya.

## B. Kebutuhan yang DIBUAT

| Kode | Kebutuhan | Dasar di rekaman | Diwujudkan di |
|------|-----------|------------------|---------------|
| K1 | Data barang: nama, kategori, harga, jumlah stok. Kategori mis. alat tulis, makanan, perlengkapan praktikum. | 0:47 | `barang.php`, `kategori.php`, tabel `barang`/`kategori` |
| K2 | Cari barang lewat **nama** dan lewat **kategori**. | 1:01 | `GET barang.php?q=&kategori=` |
| K3 | Catat penjualan: pilih barang, isi jumlah, simpan; **stok berkurang otomatis**. | 1:09 | `POST transaksi.php` |
| K4 | Barang yang stoknya habis **tetap tampil** di daftar, diberi tanda "Habis", **tidak bisa dijual**. (Usul asisten untuk menyembunyikan barang habis **ditolak**.) | 1:30 | `habis`, `bisa_dijual` pada barang; tombol jual nonaktif; API menolak |
| K5 | Jumlah jual **tidak boleh melebihi stok**. | 1:30 | validasi server di `transaksi.php` |
| K6 | Transaksi **tidak boleh dihapus**, hanya **dibatalkan**; stok kembali, catatan tetap ada. (Usul "hapus aja" **ditolak**.) | 1:44 | `POST transaksi_batal.php`; tidak ada DELETE transaksi |
| K7 | Daftar **barang hampir habis**. Batas minimum **berbeda per barang** (diisi per barang), bukan angka 5 untuk semua. | 1:57–2:12 | kolom `batas_minimum`, `barang_hampir_habis.php` |
| K8 | **Fitur AI**: memberi saran barang dari kebutuhan yang diketik kasir (mis. "besok praktikum, uang 30 ribu"). | 2:16 | `POST rekomendasi.php` via OmniRoute |
| K8a | AI hanya boleh menyarankan barang **yang ada di stok**, tidak mengarang. | 2:29 | katalog stok dikirim ke AI; keluaran divalidasi |
| K8b | **Total** harga saran tidak boleh melebihi uang pembeli. | 2:37 | dihitung ulang di server; dipangkas bila lewat |
| K8c | Saran hanya **saran**: kasir bisa mengganti pilihan sebelum dijual. | 2:47 | saran masuk keranjang yang bisa diedit |
| K8d | Jika AI tidak bisa dipakai, **penjualan tetap jalan**; tampilkan pesan "AI sedang tidak bisa dipakai, cari manual". | 2:51 | status 502/503/504 + pesan; fitur lain tidak terganggu |
| K9 | **Riwayat per barang**: kapan terjual, berapa, dan mana yang dibatalkan. | 3:02 | `GET riwayat_barang.php?barang_id=` |
| K10 | **Login** untuk pengurus dan penjaga saja, dengan nama pengguna dan kata sandi. Pembeli tidak memakai aplikasi. | 3:29 | `login.php`, `logout.php`, `me.php`; semua endpoint lain wajib login |

## C. Yang TIDAK dibuat (sengaja)

| Hal yang disebut | Keputusan akhir | Alasan |
|------------------|-----------------|--------|
| Menyembunyikan barang habis dari daftar | Ditolak | Penjaga lupa memasang lagi; Manager: barang habis tetap tampil |
| Menghapus transaksi yang salah | Ditolak | Tidak ada jejak bila uang kurang; harus dibatalkan |
| Satu batas "hampir habis" (di bawah 5) untuk semua barang | Diganti | Batas diisi per barang |
| Simpan pinjam dan bagi hasil anggota | Ditolak | "Simpan pinjam urusan lain; bulan ini barang saja dulu" |
| Scan barcode dengan kamera | Ditunda | Manager: "Tak usah, nanti-nanti saja"; sebagian barang juga tanpa barcode |
| Akun/login untuk pembeli | Ditolak | Hanya pengurus dan penjaga |
| Kata sandi berupa tanggal jadian (candaan asisten) | Diabaikan | Candaan; kata sandi disimpan sebagai hash |

## D. Asumsi
- Dua peran: `pengurus` dan `penjaga`; keduanya boleh memakai semua fitur (rekaman tidak membedakan hak akses).
- "Hampir habis" berarti `stok <= batas_minimum`; barang yang sudah habis ikut tampil di daftar itu.
- Menghapus **barang** (bukan transaksi) hanya boleh bila barang belum pernah ada di transaksi, agar jejak tetap utuh.
- Pembatalan memerlukan alasan opsional; transaksi yang sudah dibatalkan tidak bisa dibatalkan lagi.
- Satu transaksi bisa berisi banyak barang; bila satu baris bermasalah, seluruh transaksi ditolak.
- Mata uang rupiah, bilangan bulat tanpa desimal.

## E. Kebutuhan non-fungsional (sesuai ketentuan ujian)
- PHP + MySQL, minimal 5 endpoint API (dibuat 14 endpoint).
- API key AI hanya di sisi server, tidak di JavaScript, tidak di repositori.
- Keluaran AI diperiksa dulu; bila AI gagal/lambat, tampil pesan dan data tetap bisa diisi manual.
- Keamanan dasar: login, validasi input, penanganan galat.
