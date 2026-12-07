<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Model Dashboard Penjualan & Piutang.
 *
 * Definisi (disamakan dengan modul lain di aplikasi, lihat helpers/penjualan_helper.php):
 * - Penjualan   : SUM(grand_total - nilai CN) INCLUDE PPN, filter created_on (tanggal invoice).
 *                 Invoice yang dibuang hanya yang is_cancel = 1 (batal penuh); invoice ber-CN
 *                 tetap dihitung tetapi nilainya dikurangi Credit Note-nya, sehingga CN penuh
 *                 otomatis bernilai nol dan CN sebagian menyisakan nilai bersihnya.
 *                 is_cancel = 2 TIDAK berarti "CN sebagian" - lihat penjualan_helper.php.
 * - Sisa piutang: grand_total - (total_bayar_idr + total_cn_idr + pembulatan_idr) dari
 *                 tr_invoice_payment_detail - CN retur (sama dengan Report_piutang / Report_debt).
 *                 Pembayaran yang dibatalkan (tr_invoice_payment.is_cancel = 'YES') tidak dihitung.
 * - Jatuh tempo : tr_invoice_sales.jatuh_tempo. Jika NULL: tanggal kirim (atau tanggal invoice)
 *                 + TOP hari dari sales_order.payment_term -> list_help.data1.
 * - Umur        : hari lewat jatuh tempo (hari ini - jatuh tempo), dipakai untuk chart aging.
 * - Late Debt   : umur 15-30 hari, Bad Debt: umur > 30 hari. Kartu & tabel "Jatuh Tempo"/"Macet"
 *                 memakai rumus Report_debt (lihat get_open_invoices).
 * - Tertagih    : SUM(COALESCE tiap komponen: total_bayar_idr + total_cn_idr + pembulatan_idr)
 *                 berdasarkan tgl_pembayaran
 *                 pada bulan tersebut, yaitu seluruh komponen yang mengurangi piutang lewat
 *                 dokumen pembayaran. Dipecah jadi pelunasan invoice bulan itu sendiri dan
 *                 pelunasan tagihan bulan sebelumnya.
 * - Collection rate: tertagih bulan terpilih / (piutang awal bulan + penjualan bulan terpilih),
 *                 yaitu berapa persen dari total tagihan yang tersedia untuk ditagih pada bulan itu
 *                 yang benar-benar tertagih. Penyebut memakai basis yang sama dengan pembilang,
 *                 sehingga rasionya wajar berada di bawah 100% dan bisa dibandingkan antar bulan.
 *                 Rumus lama (tertagih / penjualan bulan itu) membandingkan dua kohort berbeda:
 *                 kas masuk lintas periode dibagi penjualan satu bulan, sehingga bisa tembus 278%
 *                 pada bulan berjalan yang penjualannya baru beberapa hari.
 *
 * Identitas yang selalu berlaku (dipakai untuk verifikasi angka):
 *   piutang awal bulan + penjualan bersih bulan - tertagih bulan = piutang akhir bulan
 * Credit Note TIDAK muncul sebagai suku tersendiri karena sudah ikut mengurangi
 * "penjualan bersih". Satu-satunya hal yang menggeser identitas ini adalah CN yang
 * tanggal returnya jatuh di bulan berbeda dari tanggal invoice-nya.
 */
class Dashboard_sbf_model extends BF_Model
{
    const MACET_HARI = 90;      // batas bucket aging chart
    const LATE_HARI_MIN = 15;   // Late Debt: 15-30 hari
    const BAD_HARI_MIN  = 31;   // Bad Debt: > 30 hari

    public function __construct()
    {
        parent::__construct();
    }

    /* ------------------------------------------------------------------
     * Piutang (posisi per hari ini)
     * ------------------------------------------------------------------ */

    /**
     * Semua invoice yang masih punya sisa piutang per tanggal tertentu (inklusif),
     * beserta hari lewat jatuh tempo pada tanggal itu.
     * Rumus disamakan dengan modul Report_debt (Report Late & Bad Debt per Sales):
     * - umur = tanggal posisi - tr_invoice_sales.jatuh_tempo (tanpa jatuh tempo = belum jatuh tempo)
     * - sisa = grand_total - bayar - CN - pembulatan - CN retur (tr_retur jenis 2 status 2), min 0
     * - invoice aktif = is_cancel NULL atau 2
     *
     * Join ke customer/sales sengaja LEFT: invoice dari customer yang belum punya sales
     * tetap harus masuk hitungan piutang perusahaan. Report_debt memakai INNER JOIN karena
     * laporannya memang dipecah per sales; di dashboard ini angkanya company-wide.
     */
    public function get_open_invoices($tanggal)
    {
        // Batas eksklusif = hari berikutnya, supaya tanggal yang punya komponen jam ikut terhitung.
        $batas = date('Y-m-d', strtotime($tanggal . ' +1 day'));

        $sql = "
            SELECT
                a.id_invoice,
                a.id_customer,
                a.nm_customer,
                a.jatuh_tempo,
                COALESCE(e.nm_karyawan, 'Tanpa Sales') AS nm_karyawan,
                bayar.tgl_terakhir_bayar,
                GREATEST(a.grand_total - COALESCE(bayar.total_bayar, 0) - COALESCE(bayar.total_cn, 0) - COALESCE(bayar.total_pembulatan, 0) - COALESCE(cn.total_cn_retur, 0), 0) AS sisa_piutang
            FROM tr_invoice_sales a
            LEFT JOIN master_customers b ON a.id_customer = b.id_customer
            LEFT JOIN employee e ON b.id_karyawan = e.id
            LEFT JOIN (
                SELECT pd.no_invoice,
                       SUM(pd.total_bayar_idr) AS total_bayar,
                       SUM(pd.total_cn_idr) AS total_cn,
                       SUM(pd.pembulatan_idr) AS total_pembulatan,
                       MAX(p.tgl_pembayaran) AS tgl_terakhir_bayar
                FROM tr_invoice_payment_detail pd
                INNER JOIN tr_invoice_payment p ON p.kd_pembayaran = pd.kd_pembayaran
                WHERE p.tgl_pembayaran < ?
                  AND (p.is_cancel IS NULL OR p.is_cancel != 'YES')
                GROUP BY pd.no_invoice
            ) bayar ON bayar.no_invoice = a.id_invoice
            LEFT JOIN (
                SELECT id_invoice, SUM(total_harga) AS total_cn_retur
                FROM tr_retur
                WHERE jenis_retur = 2 AND status = 2 AND tgl_retur < ?
                GROUP BY id_invoice
            ) cn ON cn.id_invoice = a.id_invoice
            WHERE a.created_on < ?
              AND (a.is_cancel IS NULL OR a.is_cancel = 2)
            HAVING sisa_piutang > 0
        ";

        $rows = $this->db->query($sql, [$batas, $batas, $batas])->result_array();

        $posisi_ts = strtotime($tanggal);
        foreach ($rows as &$r) {
            $r['sisa_piutang'] = (float) $r['sisa_piutang'];
            $r['hari_telat']   = 0;
            if (!empty($r['jatuh_tempo']) && strtotime($r['jatuh_tempo']) !== false) {
                $r['hari_telat'] = (int) floor(($posisi_ts - strtotime($r['jatuh_tempo'])) / 86400);
            }
        }
        unset($r);

        return $rows;
    }

    /**
     * Total sisa piutang per tanggal tertentu (inklusif).
     * Sengaja memakai get_open_invoices supaya rumus sisa piutang hanya ada di satu tempat:
     * piutang awal bulan yang jadi penyebut collection rate dijamin konsisten dengan
     * kartu Total Piutang.
     */
    public function get_piutang_posisi($tanggal)
    {
        $total = 0;
        foreach ($this->get_open_invoices($tanggal) as $r) {
            $total += $r['sisa_piutang'];
        }
        return $total;
    }

    /* ------------------------------------------------------------------
     * Target & realisasi penagihan
     *
     * Dua method di bawah ini SENGAJA menyalin persis definisi modul
     * Report Target Penagihan vs Realisasi Tagihan (report_penagihan),
     * supaya Collection Rate di dashboard sama dengan pencapaian di report itu.
     * Kalau definisi di report_penagihan berubah, ubah juga di sini.
     * ------------------------------------------------------------------ */

    /**
     * Target Tagihan bulan terpilih, company-wide (seluruh sales digabung).
     *
     * Replika Report_penagihan::hitung_rekap_target() untuk satu bulan:
     * - invoice milik sales (employee.department = 2)
     * - Term of Payment COD (list_help 100) & Cash Before Delivery (95) dikecualikan
     * - invoice batal penuh (is_cancel = 1) dikecualikan
     * - hanya invoice yang jatuh tempo <= akhir bulan terpilih (termasuk tunggakan bulan lalu)
     * - sisa dihitung pada posisi AWAL bulan: pembayaran & Credit Note yang masuk
     *   sebelum tanggal 1 bulan itu sudah mengurangi target
     * - hanya sisa > 0 yang menjadi target
     *
     * @return float
     */
    public function get_target_tagihan($bulan_no, $tahun)
    {
        $awal_bulan  = sprintf('%04d-%02d-01', (int) $tahun, (int) $bulan_no);
        $akhir_bulan = date('Y-m-t', strtotime($awal_bulan));

        $sql = "
            SELECT COALESCE(SUM(GREATEST(x.sisa, 0)), 0) AS target
            FROM (
                SELECT a.grand_total
                       - COALESCE(bayar.amt, 0)
                       - COALESCE(cn.amt, 0) AS sisa
                FROM tr_invoice_sales a
                INNER JOIN master_customers b ON a.id_customer = b.id_customer
                INNER JOIN employee c ON b.id_karyawan = c.id
                LEFT JOIN penawaran pn ON pn.id_penawaran = a.id_penawaran
                LEFT JOIN (
                    SELECT pd.no_invoice AS id_invoice,
                           SUM(pd.total_bayar_idr + COALESCE(pd.total_cn_idr, 0) + COALESCE(pd.pembulatan_idr, 0)) AS amt
                    FROM tr_invoice_payment_detail pd
                    INNER JOIN tr_invoice_payment p ON p.kd_pembayaran = pd.kd_pembayaran
                    WHERE p.tgl_pembayaran < ?
                    GROUP BY pd.no_invoice
                ) bayar ON bayar.id_invoice = a.id_invoice
                LEFT JOIN (
                    SELECT r.id_invoice, SUM(r.total_harga) AS amt
                    FROM tr_retur r
                    WHERE r.jenis_retur = 2 AND r.status = 2 AND r.tgl_retur < ?
                    GROUP BY r.id_invoice
                ) cn ON cn.id_invoice = a.id_invoice
                WHERE c.department = '2'
                  AND (pn.payment_term IS NULL OR pn.payment_term NOT IN ('100','95'))
                  AND (a.is_cancel IS NULL OR a.is_cancel <> 1)
                  AND a.jatuh_tempo IS NOT NULL
                  AND a.jatuh_tempo <= ?
            ) x
        ";

        $row = $this->db->query($sql, [$awal_bulan, $awal_bulan, $akhir_bulan])->row_array();
        return (float) ($row['target'] ?? 0);
    }

    /**
     * Realisasi Tagihan bulan terpilih, company-wide.
     *
     * Replika query "Realisasi Tagihan" di Report_penagihan::index():
     * SUM(total_bayar_idr) berdasarkan tgl_pembayaran, hanya invoice yang
     * pelanggannya punya sales. Sengaja TIDAK memakai angka "Tertagih" di kartu
     * sebelah, karena yang ini harus sama persis dengan report penagihan.
     *
     * @return float
     */
    public function get_realisasi_tagihan($bulan_no, $tahun)
    {
        $sql = "
            SELECT COALESCE(SUM(pd.total_bayar_idr), 0) AS realisasi
            FROM tr_invoice_payment_detail pd
            INNER JOIN tr_invoice_payment p ON p.kd_pembayaran = pd.kd_pembayaran
            INNER JOIN tr_invoice_sales a ON a.id_invoice = pd.no_invoice
            INNER JOIN master_customers b ON a.id_customer = b.id_customer
            INNER JOIN employee c ON b.id_karyawan = c.id
            WHERE YEAR(p.tgl_pembayaran) = ? AND MONTH(p.tgl_pembayaran) = ?
        ";

        $row = $this->db->query($sql, [(int) $tahun, (int) $bulan_no])->row_array();
        return (float) ($row['realisasi'] ?? 0);
    }

    /**
     * Ringkasan piutang: total, per bucket aging, dan daftar tabel.
     * Kartu & tabel "jatuh tempo" = Late Debt (15-30 hr), "macet" = Bad Debt (>30 hr),
     * diambil dari rumus Report_debt.
     */
    public function get_piutang_summary($today, $limit = 10)
    {
        $rows = $this->get_open_invoices($today);

        $bucket_keys = ['belum_jt', 'b_1_30', 'b_31_60', 'b_61_90', 'b_90_plus'];
        $buckets     = array_fill_keys($bucket_keys, 0);

        $total        = 0;
        $jt_total     = 0;
        $jt_invoice   = 0;
        $jt_customers = [];
        $macet_total  = 0;
        $macet_inv    = 0;
        $jt_rows      = [];
        $macet_rows   = [];

        foreach ($rows as $r) {
            $h = $r['hari_telat'];
            $s = $r['sisa_piutang'];
            $total += $s;

            if ($h <= 0) {
                $buckets['belum_jt'] += $s;
                continue;
            }

            if ($h <= 30) {
                $buckets['b_1_30'] += $s;
            } elseif ($h <= 60) {
                $buckets['b_31_60'] += $s;
            } elseif ($h <= self::MACET_HARI) {
                $buckets['b_61_90'] += $s;
            } else {
                $buckets['b_90_plus'] += $s;
            }
        }

        // Late Debt (15-30 hr) & Bad Debt (>30 hr) dari rumus Report_debt
        foreach ($rows as $r) {
            $h = $r['hari_telat'];
            $s = $r['sisa_piutang'];

            if ($h < self::LATE_HARI_MIN) {
                continue;
            }

            $item = [
                'nm_customer'        => $r['nm_customer'],
                'id_invoice'         => $r['id_invoice'],
                'jatuh_tempo'        => $r['jatuh_tempo'],
                'hari_telat'         => $h,
                'sisa_piutang'       => $s,
                'nm_sales'           => $r['nm_karyawan'],
                'tgl_terakhir_bayar' => $r['tgl_terakhir_bayar'],
            ];

            if ($h >= self::BAD_HARI_MIN) {
                $macet_total += $s;
                $macet_inv++;
                $macet_rows[] = $item;
            } else {
                $jt_total += $s;
                $jt_invoice++;
                $jt_customers[$r['id_customer']] = true;
                $jt_rows[] = $item;
            }
        }

        // Jatuh tempo: nilai terbesar dulu. Macet: paling lama dulu.
        usort($jt_rows, function ($a, $b) {
            return $b['sisa_piutang'] <=> $a['sisa_piutang'];
        });
        usort($macet_rows, function ($a, $b) {
            return $b['hari_telat'] <=> $a['hari_telat'];
        });

        return [
            'total_piutang'     => $total,
            'total_invoice'     => count($rows),
            'jt_total'          => $jt_total,
            'jt_invoice'        => $jt_invoice,
            'jt_customer'       => count($jt_customers),
            'macet_total'       => $macet_total,
            'macet_invoice'     => $macet_inv,
            'buckets'           => $buckets,
            'jt_rows'           => array_slice($jt_rows, 0, $limit),
            'macet_rows'        => array_slice($macet_rows, 0, $limit),
        ];
    }

    /* ------------------------------------------------------------------
     * Penjualan & penagihan (per bulan)
     * ------------------------------------------------------------------ */

    /**
     * Penjualan bersih (include PPN, sesudah dikurangi Credit Note) per bulan
     * dalam rentang [start, endExclusive).
     * @return array ['YYYY-MM' => float]
     */
    public function get_penjualan_per_bulan($start, $end_exclusive)
    {
        $this->load->helper('penjualan');
        $cn = sql_cn_per_invoice();

        $sql = "
            SELECT DATE_FORMAT(i.created_on, '%Y-%m') AS ym,
                   COALESCE(SUM(i.grand_total - IFNULL(cn.nilai_cn, 0)), 0) AS total
            FROM tr_invoice_sales i
            LEFT JOIN {$cn} cn ON cn.id_invoice = i.id_invoice
            WHERE i.created_on >= ? AND i.created_on < ?
              AND " . sql_invoice_bukan_batal('i') . "
            GROUP BY ym
        ";
        $map = [];
        foreach ($this->db->query($sql, [$start, $end_exclusive])->result_array() as $r) {
            $map[$r['ym']] = (float) $r['total'];
        }
        return $map;
    }

    /**
     * Penerimaan per bulan dalam rentang [start, endExclusive).
     * Nilainya memakai seluruh komponen pelunasan pada dokumen pembayaran
     * (bayar + CN + pembulatan) agar sebanding dengan rumus sisa piutang.
     * Setiap bulan dipecah: pelunasan invoice bulan itu sendiri vs tagihan bulan sebelumnya.
     *
     * @return array ['YYYY-MM' => ['total' => float, 'kohort' => float, 'tunggakan' => float]]
     */
    public function get_tertagih_per_bulan($start, $end_exclusive)
    {
        // Tiap komponen WAJIB dibungkus COALESCE sebelum dijumlahkan: total_cn_idr NULL pada
        // sebagian besar baris, dan NULL + angka = NULL akan membuang seluruh baris itu dari SUM.
        $bayar = "(COALESCE(d.total_bayar_idr, 0) + COALESCE(d.total_cn_idr, 0) + COALESCE(d.pembulatan_idr, 0))";

        $sql = "
            SELECT DATE_FORMAT(p.tgl_pembayaran, '%Y-%m') AS ym,
                   COALESCE(SUM({$bayar}), 0) AS total,
                   COALESCE(SUM(
                       CASE WHEN DATE_FORMAT(i.created_on, '%Y-%m') = DATE_FORMAT(p.tgl_pembayaran, '%Y-%m')
                            THEN {$bayar} ELSE 0 END
                   ), 0) AS kohort
            FROM tr_invoice_payment_detail d
            INNER JOIN tr_invoice_payment p ON p.kd_pembayaran = d.kd_pembayaran
            LEFT JOIN tr_invoice_sales i ON i.id_invoice = d.no_invoice
            WHERE p.tgl_pembayaran >= ? AND p.tgl_pembayaran < ?
              AND (p.is_cancel IS NULL OR p.is_cancel != 'YES')
            GROUP BY ym
        ";
        $map = [];
        foreach ($this->db->query($sql, [$start, $end_exclusive])->result_array() as $r) {
            $total  = (float) $r['total'];
            $kohort = (float) $r['kohort'];
            $map[$r['ym']] = [
                'total'     => $total,
                'kohort'    => $kohort,
                'tunggakan' => $total - $kohort,
            ];
        }
        return $map;
    }

    /**
     * Jumlah sales order baru per bulan dalam rentang [start, endExclusive).
     * @return array ['YYYY-MM' => int]
     */
    public function get_order_per_bulan($start, $end_exclusive)
    {
        $sql = "
            SELECT DATE_FORMAT(tgl_so, '%Y-%m') AS ym, COUNT(DISTINCT no_so) AS jml
            FROM sales_order
            WHERE tgl_so >= ? AND tgl_so < ?
              AND IFNULL(status_so, '') != 'CLOSED'
            GROUP BY ym
        ";
        $map = [];
        foreach ($this->db->query($sql, [$start, $end_exclusive])->result_array() as $r) {
            $map[$r['ym']] = (int) $r['jml'];
        }
        return $map;
    }

    /**
     * Penjualan per kategori produk untuk 1 bulan.
     * Kategori = new_inventory_2 (Product Category), dihubungkan lewat
     * tr_invoice_sales_detail.id_produk -> new_inventory_4.code_lv4 -> code_lv2.
     * Nilai = SUM(detail.subtotal) (include PPN, sebelum diskon khusus header).
     * Kategori di luar top N digabung menjadi "Lainnya".
     */
    public function get_penjualan_kategori($bulan_no, $tahun, $limit = 5)
    {
        $start = sprintf('%04d-%02d-01', (int) $tahun, (int) $bulan_no);
        $end   = date('Y-m-d', strtotime($start . ' +1 month'));

        $this->load->helper('penjualan');
        $cn = sql_cn_per_produk();

        $sql = "
            SELECT COALESCE(n2.nama, 'Tanpa Kategori') AS kategori,
                   COALESCE(SUM(dt.subtotal - IFNULL(cn.nilai_cn, 0)), 0) AS total
            FROM tr_invoice_sales_detail dt
            INNER JOIN tr_invoice_sales i ON i.id_invoice = dt.id_invoice
            LEFT JOIN {$cn} cn
                ON cn.id_invoice = dt.id_invoice AND cn.id_produk = dt.id_produk
            LEFT JOIN new_inventory_4 n4 ON n4.code_lv4 = dt.id_produk
            LEFT JOIN (
                SELECT code_lv2, MAX(nama) AS nama
                FROM new_inventory_2
                GROUP BY code_lv2
            ) n2 ON n2.code_lv2 = n4.code_lv2
            WHERE i.created_on >= ? AND i.created_on < ?
              AND " . sql_invoice_bukan_batal('i') . "
            GROUP BY kategori
            HAVING total > 0
            ORDER BY total DESC
        ";

        $rows = $this->db->query($sql, [$start, $end])->result_array();

        $out    = [];
        $lainnya = 0;
        foreach ($rows as $idx => $r) {
            if ($idx < $limit) {
                $out[] = ['kategori' => $r['kategori'], 'total' => (float) $r['total']];
            } else {
                $lainnya += (float) $r['total'];
            }
        }
        if ($lainnya > 0) {
            $out[] = ['kategori' => 'Lainnya', 'total' => $lainnya];
        }
        return $out;
    }

    /* ------------------------------------------------------------------
     * Top sales vs target (sama dengan Report_margin_achievement)
     * ------------------------------------------------------------------ */

    public function get_top_sales($bulan_no, $tahun, $limit = 5)
    {
        $bln_row  = $this->db->where('bulan_no', (int) $bulan_no)->get('cr_bulan')->row_array();
        $bulan_id = $bln_row['bulan_id'] ?? null;

        // Nama kolom dinamis: hanya huruf kecil, sisanya ditolak.
        $target_map = [];
        if (!empty($bulan_id) && preg_match('/^[a-z]+$/', $bulan_id)) {
            $rows = $this->db->select("id_karyawan, `{$bulan_id}` AS target_omset", false)
                ->from('target_penjualan')
                ->get()
                ->result_array();
            foreach ($rows as $t) {
                $target_map[$t['id_karyawan']] = (float) $t['target_omset'];
            }
        }

        $this->load->helper('penjualan');
        $cn = sql_cn_per_invoice();

        $sql = "
            SELECT c.id_karyawan, e.nm_karyawan,
                   SUM(i.grand_total - IFNULL(cn.nilai_cn, 0)) AS realisasi
            FROM tr_invoice_sales i
            INNER JOIN master_customers c ON c.id_customer = i.id_customer
            INNER JOIN employee e ON e.id = c.id_karyawan
            LEFT JOIN {$cn} cn ON cn.id_invoice = i.id_invoice
            WHERE YEAR(i.created_on) = ?
              AND MONTH(i.created_on) = ?
              AND " . sql_invoice_bukan_batal('i') . "
              AND c.id_karyawan > 0
              AND e.deleted_date IS NULL
            GROUP BY c.id_karyawan, e.nm_karyawan
            ORDER BY realisasi DESC
            LIMIT " . (int) $limit;

        $out = [];
        foreach ($this->db->query($sql, [(int) $tahun, (int) $bulan_no])->result_array() as $r) {
            $target = $target_map[$r['id_karyawan']] ?? 0;
            $real   = (float) $r['realisasi'];
            $out[]  = [
                'nm_sales'  => $r['nm_karyawan'],
                'target'    => $target,
                'realisasi' => $real,
                'persen'    => $target > 0 ? round($real / $target * 100, 1) : null,
            ];
        }
        return $out;
    }
}
