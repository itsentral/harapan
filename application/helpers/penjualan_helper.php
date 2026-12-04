<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Definisi tunggal "penjualan bersih" yang dipakai seluruh report.
 *
 * LATAR BELAKANG
 * --------------
 * tr_invoice_sales.is_cancel punya tiga nilai yang dipakai:
 *   NULL = invoice normal
 *   1    = invoice dibatalkan penuh (Invoice_produk::cancel_invoice)
 *   2    = invoice punya Credit Note (Retur_credit_note), nilai invoice TIDAK diubah
 *
 * is_cancel = 2 TIDAK berarti "CN sebagian". Modul Credit Note selalu menulis 2 berapa pun
 * proporsi returnya, dan ada data lama yang punya CN tetapi is_cancel-nya masih NULL.
 * Karena itu is_cancel tidak boleh dipakai untuk menilai berapa besar returnya; yang boleh
 * disimpulkan dari is_cancel hanyalah "invoice ini batal penuh atau tidak".
 *
 * ATURAN
 * ------
 * 1. Invoice yang dihitung sebagai penjualan: semua kecuali is_cancel = 1.
 * 2. Nilai penjualan = grand_total invoice dikurangi nilai Credit Note atas invoice itu.
 *    Sumber nilai CN = tr_retur (jenis_retur = 2, status = 2).
 * 3. CN dibebankan ke invoice-nya (bukan ke bulan tgl_retur), supaya angka per invoice,
 *    per pelanggan, per produk, per sales dan per bulan semuanya turun dari satu nilai
 *    bersih yang sama. Konsekuensinya CN yang terbit di bulan berikutnya ikut mengoreksi
 *    bulan invoice-nya; di GL koreksinya tetap bertanggal tgl_retur (akun 4102-01-01).
 *
 * NILAI CN: HEADER vs DETAIL
 * --------------------------
 * tr_retur.total_harga (header) adalah nilai yang benar-benar dijurnal ke GL dan yang
 * dipakai seluruh report piutang, jadi itulah yang otoritatif untuk angka rupiah.
 * tr_retur_detail dipakai HANYA untuk report yang perlu rincian per produk, karena
 * itu satu-satunya sumber yang punya grain produk.
 */

if (!function_exists('sql_invoice_bukan_batal')) {
    /**
     * Kondisi WHERE: invoice masih dihitung sebagai penjualan.
     * Hanya is_cancel = 1 (batal penuh) yang dibuang; invoice ber-CN tetap masuk
     * dan nilainya dikoreksi lewat sql_cn_per_invoice() / sql_cn_per_produk().
     *
     * @param string $alias alias tabel tr_invoice_sales
     */
    function sql_invoice_bukan_batal($alias = 'i')
    {
        $p = $alias === '' ? '' : $alias . '.';
        return "IFNULL({$p}is_cancel, 0) <> 1";
    }
}

if (!function_exists('sql_cn_per_invoice')) {
    /**
     * Subquery nilai Credit Note per invoice (grain: invoice).
     * Nilai diambil dari header tr_retur.total_harga = angka yang dijurnal ke GL.
     *
     * Pakai sebagai:
     *   LEFT JOIN  . sql_cn_per_invoice() .  cn ON cn.id_invoice = i.id_invoice
     *   lalu: (i.grand_total - IFNULL(cn.nilai_cn, 0))
     */
    function sql_cn_per_invoice()
    {
        return "(
            SELECT r.id_invoice, SUM(r.total_harga) AS nilai_cn
            FROM tr_retur r
            WHERE r.jenis_retur = 2 AND r.status = 2
            GROUP BY r.id_invoice
        )";
    }
}

if (!function_exists('sql_cn_per_produk')) {
    /**
     * Subquery nilai Credit Note per invoice + produk (grain: baris detail).
     * Hanya untuk report yang memang dipecah per produk. Join-nya 1:1 terhadap
     * tr_invoice_sales_detail karena satu invoice tidak pernah memuat produk yang sama dua kali.
     *
     * SUMBERNYA surat_jalan_retur_detail, BUKAN tr_retur_detail.
     * tr_retur_detail diisi saat CN masih berupa pengajuan (status 0) dengan SELURUH baris
     * invoice pada qty invoice - lihat komentar "qty masih dari invoice, belum final" di
     * Retur_credit_note::add(). Jadi isinya daftar kandidat, bukan barang yang benar-benar
     * diretur. Barang yang betul-betul kembali difinalkan di surat_jalan_retur_detail, dan
     * itulah yang menggerakkan kartu stok, jurnal HPP, serta tr_retur.total_harga.
     *
     * HPP tidak diambil dari sini (kolomnya memang tidak ada di tabel ini); HPP retur
     * dihitung sebagai qty_cn x costbook invoice itu sendiri.
     *
     * COLLATE dipasang eksplisit karena tiga tabel yang disambung memakai collation berbeda
     * (surat_jalan_retur_detail utf8mb4_0900_ai_ci, tr_retur utf8mb4_general_ci,
     * tr_invoice_sales_detail latin1_swedish_ci) sehingga join mentahnya error.
     *
     * Pakai sebagai:
     *   LEFT JOIN  . sql_cn_per_produk() .  cn
     *       ON cn.id_invoice = d.id_invoice AND cn.id_produk = d.id_produk
     */
    function sql_cn_per_produk()
    {
        return "(
            SELECT r.id_invoice COLLATE utf8mb4_general_ci AS id_invoice,
                   sd.id_product COLLATE utf8mb4_general_ci AS id_produk,
                   SUM(sd.qty_retur) AS qty_cn,
                   SUM(sd.total) AS nilai_cn
            FROM tr_retur r
            INNER JOIN surat_jalan_retur_detail sd
                ON sd.no_retur COLLATE utf8mb4_general_ci = r.no_retur COLLATE utf8mb4_general_ci
            WHERE r.jenis_retur = 2 AND r.status = 2
            GROUP BY r.id_invoice, sd.id_product
        )";
    }
}
