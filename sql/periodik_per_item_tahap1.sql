-- =====================================================================
-- Pengajuan Pembayaran Periodik: approval per item  (TAHAP 1)
-- Target DB : db_harapan
-- Tanggal   : 2026-12-09
-- Dijalankan manual (project ini tidak punya migration runner).
--
-- PENTING, khusus harapan85:
--   tr_pengajuan_rutin_detail SUDAH punya kolom `status` sendiri, yaitu
--   siklus pembayaran -- dibaca expense sebagai status='3' dan
--   request_payment sebagai status>=1. Kolom approval per item di bawah
--   sengaja dinamai `item_status` dan TIDAK BOLEH dicampur:
--       item_status = approval pengajuan  (Pengajuan / Approval Pengajuan)
--       status      = siklus pembayaran   (Request Payment / Expense)
--
-- Tiap ALTER ditulis SATU KOLOM per statement. Kalau ada kolom yang
-- ternyata sudah ada, MySQL menolak dengan "Duplicate column name" --
-- lewati baris itu saja, statement lain tetap bisa jalan.
-- =====================================================================


-- ---------------------------------------------------------------------
-- STEP 0. Cek dulu kondisi sekarang (tidak mengubah apa pun).
--         Jalankan ini lebih dulu dan simpan hasilnya.
-- ---------------------------------------------------------------------
SHOW CREATE TABLE `tr_pengajuan_rutin`;
SHOW CREATE TABLE `tr_pengajuan_rutin_detail`;

-- Sebaran status header sekarang, sebagai pembanding untuk STEP 5.
SELECT h.`status`, h.`sts_reject`, COUNT(*) AS jml_batch
FROM `tr_pengajuan_rutin` h
GROUP BY h.`status`, h.`sts_reject`;


-- ---------------------------------------------------------------------
-- STEP 1. Counter penomoran (atomik, reset per periode).
--         BP-YYMM-NNN   = nomor batch pengajuan
--         PI-YYYY-NNNNN = nomor item
--         Idempoten, aman diulang.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ms_periodik_counter` (
  `kode`    VARCHAR(5)   NOT NULL COMMENT 'BP atau PI',
  `periode` VARCHAR(6)   NOT NULL COMMENT 'YYMM untuk BP, YYYY untuk PI',
  `last_no` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`kode`, `periode`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;


-- ---------------------------------------------------------------------
-- STEP 2. Header: periode pembayaran.
-- ---------------------------------------------------------------------
ALTER TABLE `tr_pengajuan_rutin`
  ADD COLUMN `periode` CHAR(7) NULL DEFAULT NULL COMMENT 'Periode pembayaran YYYY-MM' AFTER `tanggal_doc`;

-- Jejak keputusan approver di header. Kode harapan85 sekarang belum
-- memakainya; dipakai oleh save_decision yang baru. Kalau salah satu
-- sudah ada, lewati baris yang error itu saja.
ALTER TABLE `tr_pengajuan_rutin` ADD COLUMN `approved_by`   VARCHAR(10) NULL DEFAULT NULL;
ALTER TABLE `tr_pengajuan_rutin` ADD COLUMN `approved_date` DATETIME    NULL DEFAULT NULL;
ALTER TABLE `tr_pengajuan_rutin` ADD COLUMN `reject_by`     VARCHAR(10) NULL DEFAULT NULL;
ALTER TABLE `tr_pengajuan_rutin` ADD COLUMN `reject_date`   DATETIME    NULL DEFAULT NULL;


-- ---------------------------------------------------------------------
-- STEP 3. Detail: nomor item, status approval per item, revisi, tutup.
--
-- item_status:
--   0 = menunggu approval
--   1 = approved  (siap diajukan di Request Payment)
--   2 = sedang diproses finance
--   8 = ditolak approver   (boleh diajukan ulang di batch baru)
--   9 = ditolak di Request Payment
-- ---------------------------------------------------------------------
ALTER TABLE `tr_pengajuan_rutin_detail` ADD COLUMN `no_item` VARCHAR(30) NULL DEFAULT NULL COMMENT 'Nomor item, format PI-YYYY-NNNNN' AFTER `no_doc`;
ALTER TABLE `tr_pengajuan_rutin_detail` ADD COLUMN `item_status` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Approval pengajuan: 0 menunggu, 1 approved, 2 proses finance, 8 ditolak approver, 9 ditolak RP. BUKAN kolom status (siklus pembayaran).';
ALTER TABLE `tr_pengajuan_rutin_detail` ADD COLUMN `item_reject_ket` TEXT NULL DEFAULT NULL;
ALTER TABLE `tr_pengajuan_rutin_detail` ADD COLUMN `item_approved_by` VARCHAR(100) NULL DEFAULT NULL;
ALTER TABLE `tr_pengajuan_rutin_detail` ADD COLUMN `item_approved_date` DATETIME NULL DEFAULT NULL;

-- Tautan revisi: item yang ditolak boleh diajukan ulang di batch baru.
ALTER TABLE `tr_pengajuan_rutin_detail` ADD COLUMN `revisi_dari` VARCHAR(30) NULL DEFAULT NULL COMMENT 'no_item yang direvisi oleh item ini';
ALTER TABLE `tr_pengajuan_rutin_detail` ADD COLUMN `diajukan_ulang_sebagai` VARCHAR(30) NULL DEFAULT NULL COMMENT 'no_item pengganti bila item ini ditolak lalu diajukan ulang';

-- Tutup item: ditolak lalu diputuskan tidak diajukan ulang.
-- Tetap item_status = 8; pembedanya closed_at IS NOT NULL.
ALTER TABLE `tr_pengajuan_rutin_detail` ADD COLUMN `closed_note` TEXT NULL DEFAULT NULL COMMENT 'Alasan tidak diajukan ulang';
ALTER TABLE `tr_pengajuan_rutin_detail` ADD COLUMN `closed_by` VARCHAR(100) NULL DEFAULT NULL;
ALTER TABLE `tr_pengajuan_rutin_detail` ADD COLUMN `closed_at` DATETIME NULL DEFAULT NULL;

-- Index. UNIQUE pada no_item tetap mengizinkan banyak NULL (data lama).
ALTER TABLE `tr_pengajuan_rutin_detail` ADD UNIQUE KEY `uq_no_item` (`no_item`);
ALTER TABLE `tr_pengajuan_rutin_detail` ADD KEY `idx_item_status` (`item_status`);
ALTER TABLE `tr_pengajuan_rutin_detail` ADD KEY `idx_revisi_dari` (`revisi_dari`);
ALTER TABLE `tr_pengajuan_rutin_detail` ADD KEY `idx_id_budget` (`id_budget`);


-- ---------------------------------------------------------------------
-- STEP 4. Backfill data lama.
--
-- no_item DIBIARKAN NULL untuk data lama, supaya dokumen yang sudah
-- masuk pembayaran tetap terbaca persis seperti sebelumnya. Batch lama
-- yang masih menunggu approval akan mendapat no_item saat diputuskan.
-- ---------------------------------------------------------------------

-- 4a. Periode batch lama diambil dari tanggal dokumen.
UPDATE `tr_pengajuan_rutin`
SET `periode` = DATE_FORMAT(`tanggal_doc`, '%Y-%m')
WHERE `periode` IS NULL;

-- 4b. Status per item diturunkan dari status header lama.
--     Urutan CASE penting: status 9 (ditolak di Request Payment) dicek
--     lebih dulu, karena jalur itu menyetel sts_reject = 1 juga.
UPDATE `tr_pengajuan_rutin_detail` d
JOIN `tr_pengajuan_rutin` h ON h.no_doc = d.no_doc
SET d.`item_status` = CASE
      WHEN h.`status` = 9     THEN 9
      WHEN h.`sts_reject` = 1 THEN 8
      WHEN h.`status` = 2     THEN 2
      WHEN h.`status` = 1     THEN 1
      ELSE 0
    END,
    d.`item_reject_ket` = IF(h.`status` = 9 OR h.`sts_reject` = 1, h.`reject_ket`, NULL);


-- ---------------------------------------------------------------------
-- STEP 5. Verifikasi. Jalankan setelah STEP 1-4.
-- ---------------------------------------------------------------------

-- 5a. Sebaran item_status. Harus masuk akal dibanding hasil STEP 0.
SELECT `item_status`, COUNT(*) AS jml
FROM `tr_pengajuan_rutin_detail`
GROUP BY `item_status`
ORDER BY `item_status`;

-- 5b. Tidak boleh ada header yang periode-nya masih NULL.
SELECT COUNT(*) AS periode_masih_null
FROM `tr_pengajuan_rutin`
WHERE `periode` IS NULL;

-- 5c. Perbandingan gating lama vs baru di Request Payment.
--     "hanya_lolos_gating_lama" = item yang lolos ke Finance pakai gating
--     lama padahal approval per itemnya bukan approved. Pada data lama
--     wajar 0; inilah yang dicegah setelah ada batch Partially Approved.
SELECT
  SUM(h.`status` = '1')                           AS lolos_gating_lama,
  SUM(d.`item_status` = 1)                        AS lolos_gating_baru,
  SUM(h.`status` = '1' AND d.`item_status` <> 1)  AS hanya_lolos_gating_lama
FROM `tr_pengajuan_rutin_detail` d
JOIN `tr_pengajuan_rutin` h ON h.no_doc = d.no_doc
WHERE d.`id_payment` = '0' OR d.`id_payment` IS NULL;

-- 5d. Pastikan kolom `status` (siklus pembayaran) TIDAK tersentuh migrasi.
--     Bandingkan dengan hasil sebelum migrasi; harus identik.
SELECT `status`, COUNT(*) AS jml
FROM `tr_pengajuan_rutin_detail`
GROUP BY `status`
ORDER BY `status`;
