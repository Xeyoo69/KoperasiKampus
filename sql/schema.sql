-- Koperasi Kampus - skema basis data (MySQL / MariaDB)
-- Impor: mysql -u root < sql/schema.sql   (atau lewat phpMyAdmin > Import)

CREATE DATABASE IF NOT EXISTS koperasi_kampus
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE koperasi_kampus;

DROP TABLE IF EXISTS transaksi_item;
DROP TABLE IF EXISTS transaksi;
DROP TABLE IF EXISTS barang;
DROP TABLE IF EXISTS kategori;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  nama          VARCHAR(100) NOT NULL,
  role          ENUM('pengurus','penjaga') NOT NULL
) ENGINE=InnoDB;

CREATE TABLE kategori (
  id   INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE barang (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nama          VARCHAR(100) NOT NULL UNIQUE,
  kategori_id   INT UNSIGNED NOT NULL,
  harga         INT UNSIGNED NOT NULL,
  stok          INT UNSIGNED NOT NULL DEFAULT 0,
  batas_minimum INT UNSIGNED NOT NULL DEFAULT 5,
  dibuat_pada   DATETIME NOT NULL,
  diubah_pada   DATETIME NOT NULL,
  CONSTRAINT fk_barang_kategori FOREIGN KEY (kategori_id) REFERENCES kategori(id)
) ENGINE=InnoDB;

CREATE TABLE transaksi (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kode             VARCHAR(30) NULL UNIQUE,
  user_id          INT UNSIGNED NOT NULL,
  total            INT UNSIGNED NOT NULL,
  catatan          VARCHAR(200) NULL,
  status           ENUM('selesai','dibatalkan') NOT NULL DEFAULT 'selesai',
  dibuat_pada      DATETIME NOT NULL,
  dibatalkan_pada  DATETIME NULL,
  dibatalkan_oleh  INT UNSIGNED NULL,
  alasan_batal     VARCHAR(200) NULL,
  CONSTRAINT fk_trx_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_trx_batal FOREIGN KEY (dibatalkan_oleh) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE transaksi_item (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  transaksi_id  INT UNSIGNED NOT NULL,
  barang_id     INT UNSIGNED NOT NULL,
  nama_barang   VARCHAR(100) NOT NULL,
  harga         INT UNSIGNED NOT NULL,
  jumlah        INT UNSIGNED NOT NULL,
  subtotal      INT UNSIGNED NOT NULL,
  CONSTRAINT fk_item_trx FOREIGN KEY (transaksi_id) REFERENCES transaksi(id),
  CONSTRAINT fk_item_barang FOREIGN KEY (barang_id) REFERENCES barang(id),
  INDEX idx_item_barang (barang_id)
) ENGINE=InnoDB;

-- Data awal -----------------------------------------------------------
INSERT INTO users (username, password_hash, nama, role) VALUES
 ('pengurus', '$2y$10$rCMJ2lGsqB/MuaR1ZvF0d.3/qr.WHZzSAVJrSD6nhGAnAW29MATuW', 'Pengurus Koperasi', 'pengurus'),
 ('penjaga',  '$2y$10$f1HKoicgqlUwtGxpfovVruqwJucQ6931wi9EfbXJUBu81vgjnk5Lu', 'Penjaga Koperasi',  'penjaga');

INSERT INTO kategori (nama) VALUES ('Alat tulis'), ('Makanan'), ('Perlengkapan praktikum');

INSERT INTO barang (nama, kategori_id, harga, stok, batas_minimum, dibuat_pada, diubah_pada) VALUES
 ('Pulpen',            1,  2500,  3,  5, NOW(), NOW()),
 ('Kertas folio',      1,  1000, 40, 50, NOW(), NOW()),
 ('Buku tulis',        1,  5000, 25, 10, NOW(), NOW()),
 ('Pensil 2B',         1,  2000, 30, 10, NOW(), NOW()),
 ('Penghapus',         1,  1500, 20,  5, NOW(), NOW()),
 ('Roti',              2,  3500, 12,  5, NOW(), NOW()),
 ('Air mineral',       2,  3000, 48, 12, NOW(), NOW()),
 ('Mie instan',        2,  3500,  0,  6, NOW(), NOW()),
 ('Jas lab',           3, 55000,  8,  3, NOW(), NOW()),
 ('Masker',            3,  2000, 60, 20, NOW(), NOW()),
 ('Sarung tangan lateks', 3, 1500, 4, 10, NOW(), NOW());
