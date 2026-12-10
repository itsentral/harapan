-- =====================================================================
-- Budget Pembayaran Periodik: masa berlaku dan status aktif  (TAHAP 3)
-- Target DB : db_harapan
-- Tanggal   : 2026-12-09
-- Prasyarat : periodik_per_item_tahap1.sql sudah dijalankan.
-- Dijalankan manual (project ini tidak punya migration runner).
--
-- Tiga kolom ini yang menyalakan di modul Pengajuan Pembayaran Periodik:
--   label "Pembayaran ke-3 dari 12 (terakhir)" di form pengajuan
--   item yang masa berlakunya habis otomatis disembunyikan (state "done")
--   item nonaktif tidak lagi bisa diajukan (state "off")
--
-- DEFAULT-nya dipilih supaya perilaku sekarang tidak berubah sama sekali:
-- seluruh baris lama menjadi masa_berlaku = 0 (Selalu) dan aktif = 1, yaitu
-- persis seperti yang berlaku sebelum kolom ini ada. TIDAK ADA BACKFILL.
--
-- Tiap ALTER ditulis SATU KOLOM per statement. Kalau ada kolom yang
-- ternyata sudah ada, MySQL menolak dengan "Duplicate column name" --
-- lewati baris itu saja, statement lain tetap bisa jalan.
-- =====================================================================


-- ---------------------------------------------------------------------
-- STEP 0. Cek kondisi sekarang (tidak mengubah apa pun).
-- ---------------------------------------------------------------------
SHOW CREATE TABLE `ms_budget_rutin`;

-- Jumlah baris budget per departemen, sebagai pembanding untuk STEP 2.
SELECT `departement`, COUNT(*) AS jml_budget
FROM `ms_budget_rutin`
GROUP BY `departement`
ORDER BY `departement`;


-- ---------------------------------------------------------------------
-- STEP 1. Kolom masa berlaku dan status aktif.
--
--   masa_berlaku 0 = Selalu, n = Terbatas n kali pembayaran
--   masa_awal      = jumlah pembayaran yang sudah jalan SEBELUM dicatat
--                    di sistem; dipakai supaya hitungan "ke-x dari n"
--                    tidak mulai dari 1 untuk kontrak yang sudah berjalan
--   aktif        1 = bisa diajukan, 0 = tidak muncul di form pengajuan
-- ---------------------------------------------------------------------
ALTER TABLE `ms_budget_rutin` ADD COLUMN `masa_berlaku` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = Selalu, n = Terbatas n kali';
ALTER TABLE `ms_budget_rutin` ADD COLUMN `masa_awal` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Sudah dibayar sebelum dicatat di sistem';
ALTER TABLE `ms_budget_rutin` ADD COLUMN `aktif` TINYINT(1) NOT NULL DEFAULT 1;


-- ---------------------------------------------------------------------
-- STEP 2. Verifikasi. Jalankan setelah STEP 1.
-- ---------------------------------------------------------------------

-- 2a. Semua baris lama harus jadi Selalu + aktif, artinya perilaku tidak berubah.
--     Harapan: masa_terbatas = 0 dan nonaktif = 0.
SELECT
  COUNT(*)                        AS total_budget,
  SUM(`masa_berlaku` > 0)         AS masa_terbatas,
  SUM(`aktif` = 0)                AS nonaktif,
  SUM(`masa_awal` > 0)            AS ada_masa_awal
FROM `ms_budget_rutin`;

-- 2b. Pemakaian per item budget: berapa kali sudah disetujui approver.
--     Ini angka yang dipakai form budget untuk mencegah masa berlaku
--     diisi lebih kecil dari yang sudah terpakai.
SELECT
  b.`id`,
  b.`departement`,
  b.`nama`,
  b.`masa_berlaku`,
  b.`masa_awal`,
  b.`masa_awal` + COUNT(d.`id`) AS sudah_terpakai
FROM `ms_budget_rutin` b
LEFT JOIN `tr_pengajuan_rutin_detail` d
       ON d.`id_budget` = b.`id`
      AND d.`item_status` NOT IN (0, 8)
GROUP BY b.`id`, b.`departement`, b.`nama`, b.`masa_berlaku`, b.`masa_awal`
HAVING sudah_terpakai > 0
ORDER BY b.`departement`, b.`nama`;
