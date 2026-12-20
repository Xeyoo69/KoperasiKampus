-- Skema SQLite KHUSUS tes lokal otomatis (bukan untuk ujian/produksi).
CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, nama TEXT NOT NULL, role TEXT NOT NULL);
CREATE TABLE kategori (id INTEGER PRIMARY KEY AUTOINCREMENT, nama TEXT UNIQUE NOT NULL COLLATE NOCASE);
CREATE TABLE barang (id INTEGER PRIMARY KEY AUTOINCREMENT, nama TEXT UNIQUE NOT NULL COLLATE NOCASE, kategori_id INTEGER NOT NULL, harga INTEGER NOT NULL, stok INTEGER NOT NULL DEFAULT 0, batas_minimum INTEGER NOT NULL DEFAULT 5, dibuat_pada TEXT NOT NULL, diubah_pada TEXT NOT NULL);
CREATE TABLE transaksi (id INTEGER PRIMARY KEY AUTOINCREMENT, kode TEXT UNIQUE, user_id INTEGER NOT NULL, total INTEGER NOT NULL, catatan TEXT, status TEXT NOT NULL DEFAULT 'selesai', dibuat_pada TEXT NOT NULL, dibatalkan_pada TEXT, dibatalkan_oleh INTEGER, alasan_batal TEXT);
CREATE TABLE transaksi_item (id INTEGER PRIMARY KEY AUTOINCREMENT, transaksi_id INTEGER NOT NULL, barang_id INTEGER NOT NULL, nama_barang TEXT NOT NULL, harga INTEGER NOT NULL, jumlah INTEGER NOT NULL, subtotal INTEGER NOT NULL);
INSERT INTO users (username, password_hash, nama, role) VALUES
 ('pengurus', '$2y$10$rCMJ2lGsqB/MuaR1ZvF0d.3/qr.WHZzSAVJrSD6nhGAnAW29MATuW', 'Pengurus Koperasi', 'pengurus'),
 ('penjaga',  '$2y$10$f1HKoicgqlUwtGxpfovVruqwJucQ6931wi9EfbXJUBu81vgjnk5Lu', 'Penjaga Koperasi',  'penjaga');
INSERT INTO kategori (nama) VALUES ('Alat tulis'), ('Makanan'), ('Perlengkapan praktikum');
INSERT INTO barang (nama, kategori_id, harga, stok, batas_minimum, dibuat_pada, diubah_pada) VALUES
 ('Pulpen',1,2500,3,5,'2026-12-20 10:00:00','2026-12-20 10:00:00'),
 ('Kertas folio',1,1000,40,50,'2026-12-20 10:00:00','2026-12-20 10:00:00'),
 ('Buku tulis',1,5000,25,10,'2026-12-20 10:00:00','2026-12-20 10:00:00'),
 ('Pensil 2B',1,2000,30,10,'2026-12-20 10:00:00','2026-12-20 10:00:00'),
 ('Penghapus',1,1500,20,5,'2026-12-20 10:00:00','2026-12-20 10:00:00'),
 ('Roti',2,3500,12,5,'2026-12-20 10:00:00','2026-12-20 10:00:00'),
 ('Air mineral',2,3000,48,12,'2026-12-20 10:00:00','2026-12-20 10:00:00'),
 ('Mie instan',2,3500,0,6,'2026-12-20 10:00:00','2026-12-20 10:00:00'),
 ('Jas lab',3,55000,8,3,'2026-12-20 10:00:00','2026-12-20 10:00:00'),
 ('Masker',3,2000,60,20,'2026-12-20 10:00:00','2026-12-20 10:00:00'),
 ('Sarung tangan lateks',3,1500,4,10,'2026-12-20 10:00:00','2026-12-20 10:00:00');
