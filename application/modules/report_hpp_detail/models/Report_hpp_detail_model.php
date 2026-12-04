<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Report_hpp_detail_model extends BF_Model
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Ambil data Report HPP Detail.
     *
     * Dipakai bersama oleh tampilan layar (index) dan download Excel,
     * sehingga kolom & isinya selalu identik.
     *
     * Tujuan report: mengetahui HPP (costbook) tiap produk per invoice.
     *   - Kolom selain Tgl Dibuat & Tgl Kirim diambil dari tr_invoice_sales_detail.
     *   - Tgl Dibuat (created_on) & Tgl Kirim (delivery_date) diambil dari tr_invoice_sales.
     *   - Total = Qty x Costbook (harga_beli) = nilai HPP per baris.
     *
     * Hanya invoice batal penuh (is_cancel = 1) yang dikecualikan. Invoice ber-Credit Note
     * tetap dihitung dengan qty & HPP bersih (dikurangi bagian yang diretur).
     * Hanya baris dengan qty bersih > 0 yang ditampilkan.
     *
     * @param string $start_date  format Y-m-d (opsional)
     * @param string $end_date    format Y-m-d (opsional)
     * @param string $date_basis  'created' (Tgl Dibuat) atau 'delivery' (Tgl Kirim)
     */
    public function get_report_hpp_detail($start_date = '', $end_date = '', $date_basis = 'created')
    {
        // Tentukan kolom tanggal yang dipakai untuk filter periode.
        $date_col = ($date_basis === 'delivery') ? 'i.delivery_date' : 'i.created_on';

        $this->load->helper('penjualan');
        $cn = sql_cn_per_produk();

        // Qty & HPP dihitung bersih: bagian yang diretur lewat Credit Note dikurangkan.
        $net_qty = '(dt.qty - IFNULL(cn.qty_cn, 0))';

        $this->db->select("
            dt.id_invoice,
            i.created_on,
            i.delivery_date,
            dt.id_delivery,
            dt.id_so,
            dt.id_produk,
            dt.nm_produk,
            {$net_qty} AS qty,
            dt.harga_beli,
            ({$net_qty} * IFNULL(dt.harga_beli, 0)) AS total_hpp
        ", false);
        $this->db->from('tr_invoice_sales_detail dt');
        $this->db->join('tr_invoice_sales i', 'i.id_invoice = dt.id_invoice', 'inner');
        $this->db->join("{$cn} cn", 'cn.id_invoice = dt.id_invoice AND cn.id_produk = dt.id_produk', 'left');

        // Hanya invoice batal penuh (is_cancel = 1) yang dibuang. Invoice ber-Credit Note
        // tetap dihitung karena barangnya memang sempat terjual; porsi yang diretur sudah
        // dikurangkan lewat qty bersih di atas. is_cancel = 2 hanya menandai "ada CN",
        // bukan "CN sebagian" - lihat helpers/penjualan_helper.php.
        $this->db->where(sql_invoice_bukan_batal('i'), null, false);
        $this->db->where("{$net_qty} > 0", null, false);

        if (!empty($start_date)) {
            $this->db->where("DATE($date_col) >=", $start_date);
        }
        if (!empty($end_date)) {
            $this->db->where("DATE($date_col) <=", $end_date);
        }

        // Urutkan agar baris satu invoice berdekatan (untuk grouping Sub Total).
        $this->db->order_by("$date_col", 'asc');
        $this->db->order_by('dt.id_invoice', 'asc');
        $this->db->order_by('dt.id', 'asc');

        return $this->db->get()->result();
    }
}
