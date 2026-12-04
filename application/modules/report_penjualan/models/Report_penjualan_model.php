<?php

use Mpdf\Tag\P;

if (!defined('BASEPATH')) exit('No direct script access allowed');

class Report_penjualan_model extends BF_Model
{

    public function __construct()
    {
        parent::__construct();
        $this->load->helper('penjualan');
        $this->ENABLE_ADD     = has_permission('Report_Penjualan.Add');
        $this->ENABLE_MANAGE  = has_permission('Report_Penjualan.Manage');
        $this->ENABLE_VIEW    = has_permission('Report_Penjualan.View');
        $this->ENABLE_DELETE  = has_permission('Report_Penjualan.Delete');
    }

    /* ------------------------------------------------------------------
     * Credit Note
     *
     * Penjualan dihitung bersih: invoice yang punya Credit Note tetap masuk,
     * tapi nilainya dikurangi CN-nya. Hanya invoice is_cancel = 1 (batal penuh)
     * yang dibuang. Definisi lengkap ada di helpers/penjualan_helper.php.
     * ------------------------------------------------------------------ */

    /** Filter invoice + join CN pada grain invoice (report per customer / per bulan). */
    private function _filter_invoice_cn($alias = 'i')
    {
        $this->db->where(sql_invoice_bukan_batal($alias), null, false);
        $this->db->join(sql_cn_per_invoice() . ' cn', "cn.id_invoice = {$alias}.id_invoice", 'left');
    }

    /** Filter invoice + join CN pada grain produk (report per produk / per barang). */
    private function _filter_produk_cn($alias_inv = 'i', $alias_det = 'd')
    {
        $this->db->where(sql_invoice_bukan_batal($alias_inv), null, false);
        $this->db->join(
            sql_cn_per_produk() . ' cn',
            "cn.id_invoice = {$alias_det}.id_invoice AND cn.id_produk = {$alias_det}.id_produk",
            'left'
        );
    }

    /** Ekspresi nilai penjualan bersih pada grain invoice. */
    private function _net_invoice($alias = 'i')
    {
        return "({$alias}.grand_total - IFNULL(cn.nilai_cn, 0))";
    }

    /** Ekspresi nilai penjualan bersih pada grain produk. */
    private function _net_produk($alias = 'd')
    {
        return "({$alias}.subtotal - IFNULL(cn.nilai_cn, 0))";
    }

    /** Ekspresi qty bersih pada grain produk. */
    private function _net_qty($alias = 'd')
    {
        return "({$alias}.qty - IFNULL(cn.qty_cn, 0))";
    }

    /**
     * Ekspresi HPP bersih pada grain produk.
     * Qty yang diretur dikalikan costbook invoice itu sendiri, bukan harga_beli di
     * tr_retur_detail yang masih kosong untuk CN lama - kalau pakai itu, qty berkurang
     * tapi HPP tidak, dan marginnya jadi minus palsu.
     */
    private function _net_hpp($alias = 'd')
    {
        return "(IFNULL({$alias}.harga_beli, 0) * ({$alias}.qty - IFNULL(cn.qty_cn, 0)))";
    }

    // =============================
    // Report Seluruh Penjualan
    // =============================
    public function data_side_report()
    {
        $requestData = $_REQUEST;

        $tgl_dari   = $requestData['tgl_dari'] ?? null;   // format: YYYY-MM-DD
        $tgl_sampai = $requestData['tgl_sampai'] ?? null;
        $id_sales   = $requestData['id_sales'] ?? null;

        $fetch = $this->get_query_json_report(
            $requestData['search']['value'],
            $requestData['order'][0]['column'],
            $requestData['order'][0]['dir'],
            $requestData['start'],
            $requestData['length'],
            $tgl_dari,
            $tgl_sampai,
            $id_sales,
        );

        $totalData     = $fetch['totalData'];
        $totalFiltered = $fetch['totalFiltered'];
        $query         = $fetch['query'];

        $data  = [];
        $urut = intval($requestData['start']) + 1;

        foreach ($query->result_array() as $row) {
            $nestedData = [];
            $status = '';

            // is_cancel = 1 berarti invoice dibatalkan. Adanya Credit Note dinilai dari nilai CN-nya,
            // bukan dari is_cancel = 2: flag itu hanya menandai "ada CN", tidak menyatakan besarnya.
            $nilai_cn    = (float) ($row['nilai_cn'] ?? 0);
            $total_bruto = (float) ($row['total_bruto'] ?? 0);

            if ($row['is_cancel'] == 1) {
                $status = "<span class='badge bg-red'>Batal</span>";
            } elseif ($nilai_cn > 0 && $nilai_cn >= $total_bruto) {
                $status = "<span class='badge bg-red'>Credit Note Penuh</span>";
            } elseif ($nilai_cn > 0) {
                $status = "<span class='badge bg-orange'>CN Sebagian</span>";
            } elseif ($row['sts'] == 1) {
                $status = "<span class='badge bg-yellow'>Belum Lunas</span>";
            } else {
                $status = " <span class='badge bg-green'>Lunas</span>";
            }

            $nestedData[] = "<div class='text-center'>{$urut}</div>";
            $nestedData[] = "<div class='text-center'>" . strtoupper($row['id_invoice']) . "</div>";
            $nestedData[] = "<div class='text-center'>" . (($row['created_on'] != null) ? date('d/M/Y', strtotime($row['created_on'])) : '') . "</div>";
            $nestedData[] = "<div>" . strtoupper($row['nm_customer']) . "</div>";
            $nestedData[] = "<div class='text-right'>" . number_format($row['total']) . "</div>";
            $nestedData[] = "<div class='text-right'>" . number_format($row['total_dpp']) . "</div>";
            $nestedData[] = "<div class='text-right'>" . number_format($row['total_bayar']) . "</div>";
            $nestedData[] = "<div class='text-right'>" . number_format($row['piutang']) . "</div>";
            $nestedData[] = "<div class='text-center'>" . number_format($row['umur']) . "</div>";
            $nestedData[] = "<div class='text-center'>" . $status . "</div>";

            $data[] = $nestedData;
            $urut++;
        }


        $json_data = [
            "draw"            => intval($requestData['draw']),
            "recordsTotal"    => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data"            => $data
        ];

        echo json_encode($json_data);
    }

    public function get_query_json_report($like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL, $tgl_dari = NULL, $tgl_sampai = NULL, $id_sales = NULL)
    {
        // Mapping sesuai index kolom tabel di view:
        // 0=No, 1=Nomor Invoice, 2=Tanggal, 3=Customer, 4=Total Invoice,
        // 5=Revenue (exclude PPn), 6=Total Bayar, 7=Piutang, 8=Umur, 9=Status
        $columns_order_by = [
            1 => 'i.id_invoice',
            2 => 'i.created_on',
            3 => 'i.nm_customer',
            4 => 'total',
            5 => 'total_dpp',
            6 => 'i.total_bayar',
            7 => 'i.piutang',
            8 => 'umur',
        ];

        // Helper filter (Tanggal & Sales)
        $apply_filters = function () use ($tgl_dari, $tgl_sampai, $id_sales) {
            // Filter Tanggal
            if (!empty($tgl_dari) && !empty($tgl_sampai)) {
                $this->db->where('DATE(i.created_on) >=', $tgl_dari);
                $this->db->where('DATE(i.created_on) <=', $tgl_sampai);
            }

            // Filter Sales (Join ke master customer)
            if (!empty($id_sales)) {
                $this->db->join('master_customers c', 'i.id_customer = c.id_customer');
                $this->db->where('c.id_karyawan', $id_sales);
            }
        };

        // total        = Total Invoice INCLUDE PPN (nilai riil tagihan ke customer).
        // total_dpp    = Total Invoice EXCLUDE PPN (DPP), ROUND(grand_total / 1.11),
        //                disamakan dengan Pendapatan Penjualan 4101-01-01.
        // Nilai invoice ditampilkan BERSIH (sudah dikurangi Credit Note) supaya satu baris di sini
        // sama dengan kontribusinya di report per pelanggan / per produk / per sales.
        $net    = $this->_net_invoice('i');
        $select = "i.id_invoice, i.created_on, {$net} as total, ROUND({$net} / 1.11) as total_dpp, i.total_bayar, i.piutang, i.jatuh_tempo, i.id_customer, i.nm_customer, i.sts, i.is_cancel,
               IFNULL(cn.nilai_cn, 0) AS nilai_cn, i.grand_total AS total_bruto,
               DATEDIFF(i.jatuh_tempo, DATE(i.created_on)) AS umur";

        // 1) totalData (opsional: mau dihitung setelah filter tanggal atau tidak)
        $this->db->select($select, false)->from('tr_invoice_sales i');
        $this->db->join(sql_cn_per_invoice() . ' cn', 'cn.id_invoice = i.id_invoice', 'left');
        $apply_filters();                 // <-- kalau totalData ikut filter periode
        $this->db->group_by('i.id_invoice');
        $totalData = $this->db->count_all_results();

        // 2) totalFiltered
        $this->db->select($select, false)->from('tr_invoice_sales i');
        $this->db->join(sql_cn_per_invoice() . ' cn', 'cn.id_invoice = i.id_invoice', 'left');
        $apply_filters();                 // <-- penting
        $this->db->group_by('i.id_invoice');

        if (!empty($like_value)) {
            $this->db->group_start();
            $this->db->like('i.id_invoice', $like_value);
            $this->db->or_like('i.nm_customer', $like_value);
            $this->db->group_end();
        }
        $totalFiltered = $this->db->count_all_results();

        // 3) data
        $this->db->select($select, false)->from('tr_invoice_sales i');
        $this->db->join(sql_cn_per_invoice() . ' cn', 'cn.id_invoice = i.id_invoice', 'left');
        $apply_filters();                 // <-- penting
        $this->db->group_by('i.id_invoice');

        if (!empty($like_value)) {
            $this->db->group_start();
            $this->db->like('i.id_invoice', $like_value);
            $this->db->or_like('i.nm_customer', $like_value);
            $this->db->group_end();
        }

        if (isset($columns_order_by[$column_order])) {
            $this->db->order_by($columns_order_by[$column_order], $column_dir);
        } else {
            $this->db->order_by('i.created_on', 'desc');
        }

        if ($limit_length != -1) {
            $this->db->limit($limit_length, $limit_start);
        }

        $query = $this->db->get();

        return [
            'totalData' => $totalData,
            'totalFiltered' => $totalFiltered,
            'query' => $query
        ];
    }

    public function get_export_report($like_value = NULL, $tgl_dari = NULL, $tgl_sampai = NULL, $id_sales = NULL)
    {
        $net = $this->_net_invoice('i');
        $this->db->select("
        i.id_invoice,
        i.created_on,
        {$net} as total,
        ROUND({$net} / 1.11) as total_dpp,
        i.total_bayar,
        i.piutang,
        i.jatuh_tempo,
        i.nm_customer,
        i.sts,
        i.is_cancel,
        IFNULL(cn.nilai_cn, 0) AS nilai_cn,
        i.grand_total AS total_bruto,
        DATEDIFF(i.jatuh_tempo, DATE(i.created_on)) AS umur
    ", false);
        $this->db->from('tr_invoice_sales i');
        $this->db->join(sql_cn_per_invoice() . ' cn', 'cn.id_invoice = i.id_invoice', 'left');

        // Filter Sales (Join ke master customer)
        if (!empty($id_sales)) {
            $this->db->join('master_customers c', 'i.id_customer = c.id_customer');
            $this->db->where('c.id_karyawan', $id_sales);
        }

        // Filter tanggal (created_on)
        if (!empty($tgl_dari)) {
            $this->db->where('DATE(i.created_on) >=', $tgl_dari);
        }
        if (!empty($tgl_sampai)) {
            $this->db->where('DATE(i.created_on) <=', $tgl_sampai);
        }

        // Search
        if (!empty($like_value)) {
            $this->db->group_start();
            $this->db->like('i.id_invoice', $like_value);
            $this->db->or_like('i.nm_customer', $like_value);
            $this->db->group_end();
        }

        $this->db->group_by('i.id_invoice');
        $this->db->order_by('i.created_on', 'desc');

        return $this->db->get()->result();
    }

    // =============================
    // Report Penjualan Per Customer
    // =============================
    public function data_side_customer()
    {
        $requestData = $_REQUEST;

        $tgl_dari   = $requestData['tgl_dari'] ?? null;   // format: YYYY-MM-DD
        $tgl_sampai = $requestData['tgl_sampai'] ?? null; // format: YYYY-MM-DD
        $id_sales = $requestData['id_sales'] ?? null; // format: YYYY-MM-DD

        $fetch = $this->get_query_json_customer(
            $requestData['search']['value'],
            $requestData['order'][0]['column'],
            $requestData['order'][0]['dir'],
            $requestData['start'],
            $requestData['length'],
            $tgl_dari,
            $tgl_sampai,
            $id_sales
        );

        $totalData     = $fetch['totalData'];
        $totalFiltered = $fetch['totalFiltered'];
        $query         = $fetch['query'];

        $data  = [];
        $urut = intval($requestData['start']) + 1;

        foreach ($query->result_array() as $row) {
            $nestedData = [];
            $id_customer = $row['id_customer'];
            $nm_customer = $row['nm_customer'];

            $nestedData[] = "<div class='text-center'>{$urut}</div>";
            $nestedData[] = "<div>" . strtoupper($row['nm_customer']) . "</div>";
            $nestedData[] = "<div class='text-right'>" . number_format($row['total_invoice']) . "</div>";
            $nestedData[] = "<div class='text-right'>" . number_format($row['total_invoice_dpp']) . "</div>";
            $nestedData[] = "<div class='text-right'>" . number_format($row['total_bayar']) . "</div>";
            $nestedData[] = "<div class='text-right'>" . number_format($row['total_piutang']) . "</div>";
            $nestedData[] = "<a href='javascript:void(0)' class='btn btn-sm btn-warning view-detail' data-name='{$nm_customer}' data-customer='{$id_customer}'><i class='fa fa-eye'></i> View</a>";

            $data[] = $nestedData;
            $urut++;
        }

        // Grand total keseluruhan (semua data terfilter, bukan per halaman)
        $grand = $this->get_grand_total_customer(
            $requestData['search']['value'],
            $tgl_dari,
            $tgl_sampai,
            $id_sales
        );

        $json_data = [
            "draw"            => intval($requestData['draw']),
            "recordsTotal"    => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data"            => $data,
            "grandTotal"      => [
                "total_invoice"     => number_format($grand['total_invoice']),
                "total_invoice_dpp" => number_format($grand['total_invoice_dpp']),
                "total_bayar"       => number_format($grand['total_bayar']),
                "total_piutang"     => number_format($grand['total_piutang']),
            ]
        ];

        echo json_encode($json_data);
    }

    public function get_query_json_customer($like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL, $tgl_dari = NULL, $tgl_sampai = NULL, $id_sales = NULL)
    {
        // Mapping sesuai index kolom tabel di view:
        // 0=No, 1=Customer, 2=Total Invoice, 3=Revenue (exclude PPn),
        // 4=Total Bayar, 5=Total Piutang, 6=Aksi
        $columns_order_by = [
            1 => 'nm_customer',
            2 => 'total_invoice',
            3 => 'total_invoice_dpp',
            4 => 'total_bayar',
            5 => 'total_piutang',
        ];

        // Helper filter (Tanggal & Sales)
        $apply_filters = function () use ($tgl_dari, $tgl_sampai, $id_sales) {
            // Filter Tanggal
            if (!empty($tgl_dari) && !empty($tgl_sampai)) {
                $this->db->where('DATE(i.created_on) >=', $tgl_dari);
                $this->db->where('DATE(i.created_on) <=', $tgl_sampai);
            }

            // Filter Sales (Join ke master customer)
            if (!empty($id_sales)) {
                $this->db->join('master_customers c', 'i.id_customer = c.id_customer');
                $this->db->where('c.id_karyawan', $id_sales);
            }
        };

        // total_invoice     = INCLUDE PPN (nilai riil tagihan).
        // total_invoice_dpp = EXCLUDE PPN (DPP), ROUND(SUM(grand_total)/1.11), setara 4101-01-01.
        $net    = $this->_net_invoice('i');
        $select = "
        i.id_customer,
        i.nm_customer,
        SUM({$net}) AS total_invoice,
        ROUND(SUM({$net}) / 1.11) AS total_invoice_dpp,
        SUM(i.total_bayar) AS total_bayar,
        SUM(i.piutang) AS total_piutang
    ";

        // =============================
        // 1) totalData (jumlah customer yang muncul)
        // =============================
        $this->db->select('i.id_customer');
        $this->db->from('tr_invoice_sales i');
        $this->_filter_invoice_cn('i');
        $apply_filters();
        $this->db->group_by('i.id_customer, i.nm_customer');
        $totalData = $this->db->count_all_results();

        // =============================
        // 2) totalFiltered
        // =============================
        $this->db->select('i.id_customer');
        $this->db->from('tr_invoice_sales i');
        $this->_filter_invoice_cn('i');
        $apply_filters();

        if (!empty($like_value)) {
            $this->db->group_start();
            $this->db->like('i.nm_customer', $like_value);
            $this->db->group_end();
        }

        $this->db->group_by('i.id_customer, i.nm_customer');
        $totalFiltered = $this->db->count_all_results();

        // =============================
        // 3) data paginasi
        // =============================
        $this->db->select($select);
        $this->db->from('tr_invoice_sales i');
        $this->_filter_invoice_cn('i');
        $apply_filters();

        if (!empty($like_value)) {
            $this->db->group_start();
            $this->db->like('i.nm_customer', $like_value);
            $this->db->group_end();
        }

        $this->db->group_by('i.id_customer, i.nm_customer');

        if (isset($columns_order_by[$column_order])) {
            $this->db->order_by($columns_order_by[$column_order], $column_dir);
        } else {
            $this->db->order_by('i.nm_customer', 'asc');
        }

        if ($limit_length != -1) {
            $this->db->limit($limit_length, $limit_start);
        }

        $query = $this->db->get();

        return [
            'totalData' => $totalData,
            'totalFiltered' => $totalFiltered,
            'query' => $query
        ];
    }

    public function get_detail_inv_by_customer($id_customer)
    {
        $sql = "SELECT 
                inv.id_invoice,
                inv.created_on AS tgl_invoice,
                inv.grand_total,

                pay.kd_pembayaran,
                p.tgl_pembayaran AS tgl_bayar,
                pay.total_bayar_idr AS nilai_bayar,

                pay.sisa_invoice_idr AS sisa_piutang

            FROM tr_invoice_sales inv

            LEFT JOIN tr_invoice_payment_detail pay 
                ON pay.no_invoice = inv.id_invoice

            LEFT JOIN tr_invoice_payment p 
                ON p.kd_pembayaran = pay.kd_pembayaran

            WHERE inv.id_customer = ?

            ORDER BY inv.id_invoice, p.tgl_pembayaran ASC, pay.id_payment_detail ASC";

        return $this->db->query($sql, [$id_customer])->result();
    }

    public function get_export_customer($like_value = NULL, $tgl_dari = NULL, $tgl_sampai = NULL, $id_sales = NULL)
    {
        // Disamakan dengan tampilan (get_query_json_customer): ambil total_invoice,
        // total_bayar, dan total_piutang, group per id_customer + nm_customer.
        // total_invoice (include PPN) + total_invoice_dpp (exclude PPN / DPP) utk export.
        $net = $this->_net_invoice('i');
        $this->db->select("
        i.id_customer,
        i.nm_customer,
        SUM({$net}) AS total_invoice,
        ROUND(SUM({$net}) / 1.11) AS total_invoice_dpp,
        SUM(i.total_bayar) AS total_bayar,
        SUM(i.piutang) AS total_piutang
    ", false);
        $this->db->from('tr_invoice_sales i');
        $this->_filter_invoice_cn('i');

        // Filter Sales (Join ke master customer)
        if (!empty($id_sales)) {
            $this->db->join('master_customers c', 'i.id_customer = c.id_customer');
            $this->db->where('c.id_karyawan', $id_sales);
        }

        // filter tanggal (created_on) - samakan dengan grid: hanya aktif kalau
        // kedua tanggal terisi
        if (!empty($tgl_dari) && !empty($tgl_sampai)) {
            $this->db->where('DATE(i.created_on) >=', $tgl_dari);
            $this->db->where('DATE(i.created_on) <=', $tgl_sampai);
        }

        // search - samakan dengan grid (hanya nm_customer)
        if (!empty($like_value)) {
            $this->db->group_start();
            $this->db->like('i.nm_customer', $like_value);
            $this->db->group_end();
        }

        // group per id_customer + nm_customer & order by nama, sama dengan grid
        $this->db->group_by('i.id_customer, i.nm_customer');
        $this->db->order_by('i.nm_customer', 'asc');
        return $this->db->get()->result();
    }

    /**
     * Grand total keseluruhan (semua data terfilter, tanpa paging) untuk footer grid.
     * Filter disamakan dengan get_query_json_customer / grid.
     */
    public function get_grand_total_customer($like_value = NULL, $tgl_dari = NULL, $tgl_sampai = NULL, $id_sales = NULL)
    {
        // Grand total footer: include PPN + exclude PPN (DPP).
        $net = $this->_net_invoice('i');
        $this->db->select("
            SUM({$net}) AS total_invoice,
            ROUND(SUM({$net}) / 1.11) AS total_invoice_dpp,
            SUM(i.total_bayar) AS total_bayar,
            SUM(i.piutang) AS total_piutang
        ", false);
        $this->db->from('tr_invoice_sales i');
        $this->_filter_invoice_cn('i');

        // Filter Sales (Join ke master customer)
        if (!empty($id_sales)) {
            $this->db->join('master_customers c', 'i.id_customer = c.id_customer');
            $this->db->where('c.id_karyawan', $id_sales);
        }

        // filter tanggal (created_on) - samakan dengan grid
        if (!empty($tgl_dari) && !empty($tgl_sampai)) {
            $this->db->where('DATE(i.created_on) >=', $tgl_dari);
            $this->db->where('DATE(i.created_on) <=', $tgl_sampai);
        }

        // search - samakan dengan grid (hanya nm_customer)
        if (!empty($like_value)) {
            $this->db->group_start();
            $this->db->like('i.nm_customer', $like_value);
            $this->db->group_end();
        }

        $row = $this->db->get()->row();

        return [
            'total_invoice'     => (float) ($row->total_invoice ?? 0),
            'total_invoice_dpp' => (float) ($row->total_invoice_dpp ?? 0),
            'total_bayar'       => (float) ($row->total_bayar ?? 0),
            'total_piutang'     => (float) ($row->total_piutang ?? 0),
        ];
    }

    // =============================
    // Report Penjualan Per Produk
    // =============================
    public function data_side_product()
    {
        $requestData = $_REQUEST;

        $tgl_dari   = $requestData['tgl_dari'] ?? null;   // format: YYYY-MM-DD
        $tgl_sampai = $requestData['tgl_sampai'] ?? null; // format: YYYY-MM-DD

        $fetch = $this->get_query_json_product(
            $requestData['search']['value'],
            $requestData['order'][0]['column'],
            $requestData['order'][0]['dir'],
            $requestData['start'],
            $requestData['length'],
            $tgl_dari,
            $tgl_sampai
        );

        $totalData     = $fetch['totalData'];
        $totalFiltered = $fetch['totalFiltered'];
        $query         = $fetch['query'];

        $data  = [];
        $urut = intval($requestData['start']) + 1;

        foreach ($query->result_array() as $row) {
            // Margin = Revenue (exclude PPn) - HPP; % Margin = Margin / Revenue * 100
            $salesDpp      = (float) $row['penjualan_total_dpp'];
            $margin        = $salesDpp - (float) $row['hpp_total'];
            $persen_margin = $salesDpp > 0 ? round(($margin / $salesDpp) * 100) : 0;

            $nestedData = [];

            $nestedData[] = "<div class='text-center'>{$urut}</div>";
            $nestedData[] = "<div>" . $row['nama_barang'] . "</div>";
            $nestedData[] = "<div class='text-center'>" . strtoupper($row['satuan']) . "</div>";
            $nestedData[] = "<div class='text-right'>" . number_format($row['qty_total']) . "</div>";
            $nestedData[] = "<div class='text-right'>" . number_format($row['penjualan_total']) . "</div>";
            $nestedData[] = "<div class='text-right'>" . number_format($row['penjualan_total_dpp']) . "</div>";
            $nestedData[] = "<div class='text-right'>" . number_format($margin) . "</div>";
            $nestedData[] = "<div class='text-center'>{$persen_margin}%</div>";

            $data[] = $nestedData;
            $urut++;
        }

        // Grand total keseluruhan (semua data terfilter, bukan per halaman)
        $grand = $this->get_grand_total_product(
            $requestData['search']['value'],
            $tgl_dari,
            $tgl_sampai
        );

        $json_data = [
            "draw"            => intval($requestData['draw']),
            "recordsTotal"    => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data"            => $data,
            "grandTotal"      => [
                "qty_total"           => number_format($grand['qty_total']),
                "penjualan_total"     => number_format($grand['penjualan_total']),
                "penjualan_total_dpp" => number_format($grand['penjualan_total_dpp']),
                "margin_total"        => number_format($grand['margin_total']),
                "persen_margin"       => round($grand['persen_margin']) . '%',
            ]
        ];

        echo json_encode($json_data);
    }

    public function get_query_json_product($like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL, $tgl_dari = NULL, $tgl_sampai = NULL)
    {
        // Mapping sesuai index kolom tabel di view:
        // 0=No, 1=Produk, 2=Satuan, 3=Kuantitas, 4=Penjualan, 5=Revenue (exclude PPn), 6=Margin, 7=% Margin
        $columns_order_by = [
            1 => 'nama_barang',
            2 => 'd.uom',
            3 => 'qty_total',
            4 => 'penjualan_total',
            5 => 'penjualan_total_dpp',
            6 => 'margin_total',
            7 => 'persen_margin',
        ];

        $apply_date_filter = function () use ($tgl_dari, $tgl_sampai) {
            if (!empty($tgl_dari) && !empty($tgl_sampai)) {
                $this->db->where('DATE(i.created_on) >=', $tgl_dari);
                $this->db->where('DATE(i.created_on) <=', $tgl_sampai);
            } elseif (!empty($tgl_dari)) {
                $this->db->where('DATE(i.created_on) >=', $tgl_dari);
            } elseif (!empty($tgl_sampai)) {
                $this->db->where('DATE(i.created_on) <=', $tgl_sampai);
            }
        };

        $apply_search_filter = function () use ($like_value) {
            if (!empty($like_value)) {
                $this->db->group_start();
                $this->db->like('d.nm_produk', $like_value);
                $this->db->or_like('d.uom', $like_value);
                $this->db->group_end();
            }
        };

        // =============================
        // 1) totalData (jumlah group produk+satuan)
        // =============================
        $this->db->from('tr_invoice_sales i');
        $this->db->join('tr_invoice_sales_detail d', 'd.id_invoice = i.id_invoice', 'inner'); // <-- sesuaikan kalau key beda
        $this->_filter_produk_cn('i', 'd');
        $apply_date_filter();

        // count group unik produk+satuan (pakai id_produk jika ada, fallback nm_produk)
        $this->db->select("COUNT(DISTINCT CONCAT(IFNULL(d.nm_produk,''),'|',IFNULL(d.uom,''))) AS total", false);
        $totalData = (int) $this->db->get()->row()->total;

        // =============================
        // 2) totalFiltered
        // =============================
        $this->db->from('tr_invoice_sales i');
        $this->db->join('tr_invoice_sales_detail d', 'd.id_invoice = i.id_invoice', 'inner');
        $this->_filter_produk_cn('i', 'd');
        $apply_date_filter();
        $apply_search_filter();

        $this->db->select("COUNT(DISTINCT CONCAT(IFNULL(d.nm_produk,''),'|',IFNULL(d.uom,''))) AS total", false);
        $totalFiltered = (int) $this->db->get()->row()->total;

        // =============================
        // 3) data paginasi (group by nama produk+satuan - historis nama produk)
        // =============================
        // penjualan_total     = INCLUDE PPN. penjualan_total_dpp = EXCLUDE PPN (DPP), setara 4101-01-01.
        // hpp_total = Costbook HPP (d.harga_beli * d.qty); margin_total = DPP - HPP (dipakai utk sorting).
        $this->db->select("
        d.nm_produk AS nama_barang,
        d.uom AS satuan,
        SUM(d.qty - IFNULL(cn.qty_cn, 0)) AS qty_total,
        SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) AS penjualan_total,
        ROUND(SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) / 1.11) AS penjualan_total_dpp,
        SUM(IFNULL(d.harga_beli,0) * (d.qty - IFNULL(cn.qty_cn, 0))) AS hpp_total,
        (ROUND(SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) / 1.11) - SUM(IFNULL(d.harga_beli,0) * (d.qty - IFNULL(cn.qty_cn, 0)))) AS margin_total,
        IF(ROUND(SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) / 1.11) > 0,
            (ROUND(SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) / 1.11) - SUM(IFNULL(d.harga_beli,0) * (d.qty - IFNULL(cn.qty_cn, 0)))) / ROUND(SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) / 1.11) * 100,
            0) AS persen_margin
    ", false);

        $this->db->from('tr_invoice_sales i');
        $this->db->join('tr_invoice_sales_detail d', 'd.id_invoice = i.id_invoice', 'inner');
        $this->_filter_produk_cn('i', 'd');
        $apply_date_filter();
        $apply_search_filter();

        $this->db->group_by('d.nm_produk, d.uom');

        if (isset($columns_order_by[$column_order])) {
            $this->db->order_by($columns_order_by[$column_order], $column_dir);
        } else {
            $this->db->order_by('nama_barang', 'asc');
        }

        if ($limit_length != -1) {
            $this->db->limit($limit_length, $limit_start);
        }

        $query = $this->db->get();

        return [
            'totalData' => $totalData,
            'totalFiltered' => $totalFiltered,
            'query' => $query
        ];
    }

    public function get_export_product($like_value = NULL, $tgl_dari = NULL, $tgl_sampai = NULL)
    {
        // NOTE: rumus & grouping harus identik dengan get_query_json_product()
        // supaya angka di grid (index) dan di export Excel selalu sama.
        // Export: include PPN + exclude PPN (DPP) + HPP (costbook).
        $this->db->select("
        d.nm_produk AS nama_barang,
        d.uom AS satuan,
        SUM(d.qty - IFNULL(cn.qty_cn, 0)) AS qty_total,
        SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) AS penjualan_total,
        ROUND(SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) / 1.11) AS penjualan_total_dpp,
        SUM(IFNULL(d.harga_beli,0) * (d.qty - IFNULL(cn.qty_cn, 0))) AS hpp_total
    ", false);
        $this->db->from('tr_invoice_sales i');
        $this->db->join('tr_invoice_sales_detail d', 'd.id_invoice = i.id_invoice', 'inner');
        $this->_filter_produk_cn('i', 'd');

        // filter tanggal (created_on)
        if (!empty($tgl_dari)) {
            $this->db->where('DATE(i.created_on) >=', $tgl_dari);
        }
        if (!empty($tgl_sampai)) {
            $this->db->where('DATE(i.created_on) <=', $tgl_sampai);
        }

        // search
        if (!empty($like_value)) {
            $this->db->group_start();
            $this->db->like('d.nm_produk', $like_value);
            $this->db->or_like('d.uom', $like_value);
            $this->db->group_end();
        }

        // group per nama produk+uom & order by nama, konsisten dengan grid
        $this->db->group_by('d.nm_produk, d.uom');
        $this->db->order_by('nama_barang', 'asc');

        return $this->db->get()->result();
    }

    /**
     * Grand total keseluruhan (semua data terfilter, tanpa paging) untuk footer grid produk.
     * Filter disamakan dengan get_query_json_product / grid.
     */
    public function get_grand_total_product($like_value = NULL, $tgl_dari = NULL, $tgl_sampai = NULL)
    {
        // Grand total footer: include PPN + exclude PPN (DPP).
        $this->db->select("
            SUM(d.qty - IFNULL(cn.qty_cn, 0)) AS qty_total,
            SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) AS penjualan_total,
            ROUND(SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) / 1.11) AS penjualan_total_dpp,
            SUM(IFNULL(d.harga_beli,0) * (d.qty - IFNULL(cn.qty_cn, 0))) AS hpp_total
        ", false);
        $this->db->from('tr_invoice_sales i');
        $this->db->join('tr_invoice_sales_detail d', 'd.id_invoice = i.id_invoice', 'inner');
        $this->_filter_produk_cn('i', 'd');

        // filter tanggal (created_on) - samakan dengan grid
        if (!empty($tgl_dari)) {
            $this->db->where('DATE(i.created_on) >=', $tgl_dari);
        }
        if (!empty($tgl_sampai)) {
            $this->db->where('DATE(i.created_on) <=', $tgl_sampai);
        }

        // search - samakan dengan grid
        if (!empty($like_value)) {
            $this->db->group_start();
            $this->db->like('d.nm_produk', $like_value);
            $this->db->or_like('d.uom', $like_value);
            $this->db->group_end();
        }

        $row = $this->db->get()->row();

        $salesDpp = (float) ($row->penjualan_total_dpp ?? 0);
        $margin   = $salesDpp - (float) ($row->hpp_total ?? 0);

        return [
            'qty_total'           => (float) ($row->qty_total ?? 0),
            'penjualan_total'     => (float) ($row->penjualan_total ?? 0),
            'penjualan_total_dpp' => $salesDpp,
            'margin_total'        => $margin,
            'persen_margin'       => $salesDpp > 0 ? ($margin / $salesDpp) * 100 : 0,
        ];
    }

    // =============================
    // Report Penjualan Produk per Customer
    // =============================
    public function data_side_barang_per_pelanggan()
    {
        $requestData = $_REQUEST;

        $tgl_dari   = $requestData['tgl_dari'] ?? null;
        $tgl_sampai = $requestData['tgl_sampai'] ?? null;

        $like_value  = $requestData['search']['value'] ?? '';
        $order_col   = $requestData['order'][0]['column'] ?? 0;
        $order_dir   = $requestData['order'][0]['dir'] ?? 'asc';
        $limit_start = $requestData['start'] ?? 0;
        $limit_len   = $requestData['length'] ?? -1;

        $fetch = $this->get_query_json_barang_per_pelanggan(
            $like_value,
            $order_col,
            $order_dir,
            $limit_start,
            $limit_len,
            $tgl_dari,
            $tgl_sampai
        );

        $totalData     = $fetch['totalData'];
        $totalFiltered = $fetch['totalFiltered'];
        $rows          = $fetch['query']->result_array();

        // =========================
        // Build data + subtotal/grand total
        // =========================
        $data = [];

        $currentBarang = null;
        $subQty = 0;
        $subSales = 0;
        $subSalesDpp = 0;

        $grandQty = 0;
        $grandSales = 0;
        $grandSalesDpp = 0;

        foreach ($rows as $idx => $r) {
            $barang   = $r['nama_barang'];
            $pelanggan = $r['pelanggan'];
            $qty      = (float)$r['qty_total'];
            $sales    = (float)$r['penjualan_total'];
            $salesDpp = (float)$r['penjualan_total_dpp'];

            // kalau barang berganti -> sisipkan subtotal barang sebelumnya
            if ($currentBarang !== null && $barang !== $currentBarang) {
                $data[] = [
                    'nama_barang'   => '',
                    'pelanggan'     => '<b>Total Pelanggan</b>',
                    'kuantitas'     => "<div class='text-right'><b>" . number_format($subQty, 0, ',', '.') . "</b></div>",
                    'penjualan'     => "<div class='text-right'><b>" . number_format($subSales, 0, ',', '.') . "</b></div>",
                    'penjualan_dpp' => "<div class='text-right'><b>" . number_format($subSalesDpp, 0, ',', '.') . "</b></div>",
                    'DT_RowClass' => 'row-subtotal'
                ];
                $subQty = 0;
                $subSales = 0;
                $subSalesDpp = 0;
            }

            $isFirstRowBarang = ($barang !== $currentBarang);
            $currentBarang = $barang;

            $subQty   += $qty;
            $subSales += $sales;
            $subSalesDpp += $salesDpp;

            $grandQty   += $qty;
            $grandSales += $sales;
            $grandSalesDpp += $salesDpp;

            $data[] = [
                'nama_barang' => $isFirstRowBarang
                    ? "<div class='cell-produk'><b>{$barang}<b></div>"
                    : "<div class='cell-produk cell-produk-empty'></div>",
                'pelanggan' => "<div>{$pelanggan}</div>",
                'kuantitas' => "<div class='text-right'>" . number_format($qty, 0, ',', '.') . "</div>",
                'penjualan' => "<div class='text-right'>" . number_format($sales, 0, ',', '.') . "</div>",
                'penjualan_dpp' => "<div class='text-right'>" . number_format($salesDpp, 0, ',', '.') . "</div>",
                'DT_RowClass' => 'row-detail'
            ];
        }

        // subtotal terakhir
        if ($currentBarang !== null) {
            $data[] = [
                'nama_barang'   => '',
                'pelanggan'     => '<b>Total Pelanggan</b>',
                'kuantitas'     => "<div class='text-right'><b>" . number_format($subQty, 0, ',', '.') . "</b></div>",
                'penjualan'     => "<div class='text-right'><b>" . number_format($subSales, 0, ',', '.') . "</b></div>",
                'penjualan_dpp' => "<div class='text-right'><b>" . number_format($subSalesDpp, 0, ',', '.') . "</b></div>",
                'DT_RowClass' => 'row-subtotal'
            ];

            // grand total
            $data[] = [
                'nama_barang'   => '<b>Total Nama Barang</b>',
                'pelanggan'     => '',
                'kuantitas'     => "<div class='text-right'><b>" . number_format($grandQty, 0, ',', '.') . "</b></div>",
                'penjualan'     => "<div class='text-right'><b>" . number_format($grandSales, 0, ',', '.') . "</b></div>",
                'penjualan_dpp' => "<div class='text-right'><b>" . number_format($grandSalesDpp, 0, ',', '.') . "</b></div>",
                'DT_RowClass' => 'row-grandtotal'
            ];
        }

        // NOTE: recordsTotal/Filtered tetap pakai hasil asli (tanpa subtotal row)
        // supaya tidak mengacau serverSide paging. Kita matikan paging & info di JS.
        $json_data = [
            "draw"            => intval($requestData['draw'] ?? 1),
            "recordsTotal"    => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data"            => $data
        ];

        echo json_encode($json_data);
    }

    public function get_query_json_barang_per_pelanggan($like_value = null, $column_order = null, $column_dir = null, $limit_start = null, $limit_length = null, $tgl_dari = null, $tgl_sampai = null)
    {
        $columns_order_by = [
            0 => 'd.nm_produk',
            1 => 'pelanggan',
            2 => 'qty_total',
            3 => 'penjualan_total',
        ];

        $apply_date_filter = function () use ($tgl_dari, $tgl_sampai) {
            if (!empty($tgl_dari) && !empty($tgl_sampai)) {
                $this->db->where('DATE(i.created_on) >=', $tgl_dari);
                $this->db->where('DATE(i.created_on) <=', $tgl_sampai);
            } elseif (!empty($tgl_dari)) {
                $this->db->where('DATE(i.created_on) >=', $tgl_dari);
            } elseif (!empty($tgl_sampai)) {
                $this->db->where('DATE(i.created_on) <=', $tgl_sampai);
            }
        };

        $apply_search_filter = function () use ($like_value) {
            if (!empty($like_value)) {
                $this->db->group_start();
                $this->db->like('d.nm_produk', $like_value);
                // pilih salah satu sesuai kolom kamu:
                $this->db->or_like('i.nm_customer', $like_value); // HAPUS kalau kolom ini tidak ada
                // $this->db->or_like('c.nm_customer', $like_value); // pakai ini kalau join customer master
                $this->db->group_end();
            }
        };

        // =============================
        // 1) totalData (jumlah kombinasi barang+pelanggan)
        // =============================
        $this->db->from('tr_invoice_sales i');
        $this->db->join('tr_invoice_sales_detail d', 'd.id_invoice = i.id_invoice', 'inner');
        // $this->db->join('ms_customer c', 'c.id_customer = i.id_customer', 'left'); // kalau perlu
        $this->_filter_produk_cn('i', 'd');
        $apply_date_filter();

        $this->db->select("COUNT(DISTINCT CONCAT(IFNULL(d.id_produk,''),'|',IFNULL(i.id_customer,''))) AS total", false);
        // kalau tidak ada i.id_customer, ganti jadi customer name:
        // $this->db->select("COUNT(DISTINCT CONCAT(IFNULL(d.id_produk,''),'|',IFNULL(i.nm_customer,''))) AS total", false);

        $totalData = (int)$this->db->get()->row()->total;

        // =============================
        // 2) totalFiltered
        // =============================
        $this->db->from('tr_invoice_sales i');
        $this->db->join('tr_invoice_sales_detail d', 'd.id_invoice = i.id_invoice', 'inner');
        // $this->db->join('ms_customer c', 'c.id_customer = i.id_customer', 'left');
        $this->_filter_produk_cn('i', 'd');
        $apply_date_filter();
        $apply_search_filter();

        $this->db->select("COUNT(DISTINCT CONCAT(IFNULL(d.id_produk,''),'|',IFNULL(i.id_customer,''))) AS total", false);
        // alternatif:
        // $this->db->select("COUNT(DISTINCT CONCAT(IFNULL(d.id_produk,''),'|',IFNULL(i.nm_customer,''))) AS total", false);

        $totalFiltered = (int)$this->db->get()->row()->total;

        // =============================
        // 3) data
        // =============================
        // penjualan_total = INCLUDE PPN. penjualan_total_dpp = EXCLUDE PPN (DPP), setara 4101-01-01.
        $this->db->select("
        d.id_produk,
        d.nm_produk AS nama_barang,
        IFNULL(i.nm_customer,'-') AS pelanggan,
        SUM(d.qty - IFNULL(cn.qty_cn, 0)) AS qty_total,
        SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) AS penjualan_total,
        ROUND(SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) / 1.11) AS penjualan_total_dpp
    ", false);

        $this->db->from('tr_invoice_sales i');
        $this->db->join('tr_invoice_sales_detail d', 'd.id_invoice = i.id_invoice', 'inner');
        // $this->db->join('ms_customer c', 'c.id_customer = i.id_customer', 'left'); // kalau dipakai, ubah pelanggan jadi IFNULL(c.nm_customer,i.nm_customer)
        $this->_filter_produk_cn('i', 'd');
        $apply_date_filter();
        $apply_search_filter();

        $this->db->group_by('d.id_produk, d.nm_produk, pelanggan');

        // penting: urutkan by barang dulu biar grouping rapih
        $this->db->order_by('d.nm_produk', 'asc');
        $this->db->order_by('pelanggan', 'asc');

        // Kalau kamu mau tetap dukung order dari DataTables:
        /*
    if (isset($columns_order_by[$column_order])) {
        $this->db->order_by($columns_order_by[$column_order], $column_dir);
    }
    */

        if ($limit_length != -1) {
            $this->db->limit($limit_length, $limit_start);
        }

        $query = $this->db->get();

        return [
            'totalData' => $totalData,
            'totalFiltered' => $totalFiltered,
            'query' => $query
        ];
    }

    public function get_export_barang_per_pelanggan($like_value = NULL, $tgl_dari = NULL, $tgl_sampai = NULL)
    {
        // Export: include PPN + exclude PPN (DPP).
        $this->db->select("
        d.id_produk,
        d.nm_produk AS nama_barang,
        IFNULL(i.nm_customer,'-') AS pelanggan,
        SUM(d.qty - IFNULL(cn.qty_cn, 0)) AS qty_total,
        SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) AS penjualan_total,
        ROUND(SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) / 1.11) AS penjualan_total_dpp
    ", false);

        $this->db->from('tr_invoice_sales i');
        $this->db->join('tr_invoice_sales_detail d', 'd.id_invoice = i.id_invoice', 'inner');
        $this->_filter_produk_cn('i', 'd');

        // filter tanggal (created_on)
        if (!empty($tgl_dari)) {
            $this->db->where('DATE(i.created_on) >=', $tgl_dari);
        }
        if (!empty($tgl_sampai)) {
            $this->db->where('DATE(i.created_on) <=', $tgl_sampai);
        }

        // search (produk atau pelanggan)
        if (!empty($like_value)) {
            $this->db->group_start();
            $this->db->like('d.nm_produk', $like_value);
            $this->db->or_like('i.nm_customer', $like_value);
            $this->db->group_end();
        }

        // group sesuai report: per barang per pelanggan
        $this->db->group_by('d.id_produk, d.nm_produk, pelanggan');

        // penting untuk grouping export: urutkan barang dulu, lalu pelanggan
        $this->db->order_by('d.nm_produk', 'asc');
        $this->db->order_by('pelanggan', 'asc');

        return $this->db->get()->result();
    }

    // =============================
    // Report Penjualan Customer per Product
    // =============================
    public function data_side_customer_per_barang()
    {
        $requestData = $_REQUEST;

        $tgl_dari   = $requestData['tgl_dari'] ?? null;
        $tgl_sampai = $requestData['tgl_sampai'] ?? null;
        $id_sales = $requestData['id_sales'] ?? null;

        $fetch = $this->get_query_json_customer_per_barang(
            $requestData['search']['value'] ?? '',
            $requestData['order'][0]['column'] ?? 0,
            $requestData['order'][0]['dir'] ?? 'asc',
            $requestData['start'] ?? 0,
            $requestData['length'] ?? -1,
            $tgl_dari,
            $tgl_sampai,
            $id_sales
        );

        $totalData     = $fetch['totalData'];
        $totalFiltered = $fetch['totalFiltered'];
        $query         = $fetch['query'];

        $data = [];

        $currentCust = null;
        $subQty = 0;
        $subSales = 0;
        $subSalesDpp = 0;
        $subHpp = 0;

        $grandQty = 0;
        $grandSales = 0;
        $grandSalesDpp = 0;
        $grandHpp = 0;

        foreach ($query->result_array() as $row) {
            $cust   = $row['pelanggan'];
            $produk = $row['nama_barang'];
            $satuan = $row['satuan'];
            $qty    = (float)$row['qty_total'];
            $sales  = (float)$row['penjualan_total'];
            $salesDpp = (float)$row['penjualan_total_dpp'];
            $hpp    = (float)$row['hpp_total'];

            // Margin = Revenue (exclude PPn) - HPP; % Margin = Margin / Revenue * 100
            $margin        = $salesDpp - $hpp;
            $persen_margin = $salesDpp > 0 ? round(($margin / $salesDpp) * 100) : 0;

            // saat customer berganti -> subtotal customer sebelumnya
            if ($currentCust !== null && $cust !== $currentCust) {
                $subMargin        = $subSalesDpp - $subHpp;
                $subPersenMargin  = $subSalesDpp > 0 ? round(($subMargin / $subSalesDpp) * 100) : 0;
                $data[] = [
                    "", // Pelanggan
                    "<b>Total Nama Barang</b>",
                    "",
                    "<div class='text-right'><b>" . number_format($subQty, 0, ',', '.') . "</b></div>",
                    "<div class='text-right'><b>" . number_format($subSales, 0, ',', '.') . "</b></div>",
                    "<div class='text-right'><b>" . number_format($subSalesDpp, 0, ',', '.') . "</b></div>",
                    "<div class='text-right'><b>" . number_format($subMargin, 0, ',', '.') . "</b></div>",
                    "<div class='text-center'><b>{$subPersenMargin}%</b></div>",
                ];
                $subQty = 0;
                $subSales = 0;
                $subSalesDpp = 0;
                $subHpp = 0;
            }

            $isFirst = ($cust !== $currentCust);
            $currentCust = $cust;

            $subQty += $qty;
            $subSales += $sales;
            $subSalesDpp += $salesDpp;
            $subHpp += $hpp;
            $grandQty += $qty;
            $grandSales += $sales;
            $grandSalesDpp += $salesDpp;
            $grandHpp += $hpp;

            $data[] = [
                $isFirst ? "<div class='cell-cust'>{$cust}</div>" : "<div class='cell-cust cell-cust-empty'></div>",
                "<div>{$produk}</div>",
                "<div class='text-center'>" . strtoupper($satuan) . "</div>",
                "<div class='text-right'>" . number_format($qty, 0, ',', '.') . "</div>",
                "<div class='text-right'>" . number_format($sales, 0, ',', '.') . "</div>",
                "<div class='text-right'>" . number_format($salesDpp, 0, ',', '.') . "</div>",
                "<div class='text-right'>" . number_format($margin, 0, ',', '.') . "</div>",
                "<div class='text-center'>{$persen_margin}%</div>",
            ];
        }

        // subtotal terakhir + grand total
        if ($currentCust !== null) {
            $subMargin        = $subSalesDpp - $subHpp;
            $subPersenMargin  = $subSalesDpp > 0 ? round(($subMargin / $subSalesDpp) * 100) : 0;
            $data[] = [
                "",
                "<b>Total Nama Barang</b>",
                "",
                "<div class='text-right'><b>" . number_format($subQty, 0, ',', '.') . "</b></div>",
                "<div class='text-right'><b>" . number_format($subSales, 0, ',', '.') . "</b></div>",
                "<div class='text-right'><b>" . number_format($subSalesDpp, 0, ',', '.') . "</b></div>",
                "<div class='text-right'><b>" . number_format($subMargin, 0, ',', '.') . "</b></div>",
                "<div class='text-center'><b>{$subPersenMargin}%</b></div>",
            ];

            $grandMargin       = $grandSalesDpp - $grandHpp;
            $grandPersenMargin = $grandSalesDpp > 0 ? round(($grandMargin / $grandSalesDpp) * 100) : 0;
            $data[] = [
                "<b>Total Pelanggan</b>",
                "",
                "",
                "<div class='text-right'><b>" . number_format($grandQty, 0, ',', '.') . "</b></div>",
                "<div class='text-right'><b>" . number_format($grandSales, 0, ',', '.') . "</b></div>",
                "<div class='text-right'><b>" . number_format($grandSalesDpp, 0, ',', '.') . "</b></div>",
                "<div class='text-right'><b>" . number_format($grandMargin, 0, ',', '.') . "</b></div>",
                "<div class='text-center'><b>{$grandPersenMargin}%</b></div>",
            ];
        }

        echo json_encode([
            "draw"            => intval($requestData['draw'] ?? 1),
            "recordsTotal"    => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data"            => $data
        ]);
    }

    public function get_query_json_customer_per_barang($like_value = NULL, $column_order = NULL, $column_dir = NULL, $limit_start = NULL, $limit_length = NULL, $tgl_dari = NULL, $tgl_sampai = NULL, $id_sales = NULL)
    {

        // Helper filter (Tanggal & Sales)
        $apply_filters = function () use ($tgl_dari, $tgl_sampai, $id_sales) {
            // Filter Tanggal
            if (!empty($tgl_dari) && !empty($tgl_sampai)) {
                $this->db->where('DATE(i.created_on) >=', $tgl_dari);
                $this->db->where('DATE(i.created_on) <=', $tgl_sampai);
            }

            // Filter Sales (Join ke master customer)
            if (!empty($id_sales)) {
                $this->db->join('master_customers c', 'i.id_customer = c.id_customer');
                $this->db->where('c.id_karyawan', $id_sales);
            }
        };

        $apply_search_filter = function () use ($like_value) {
            if (!empty($like_value)) {
                $this->db->group_start();
                $this->db->like('i.nm_customer', $like_value);
                $this->db->or_like('d.nm_produk', $like_value);
                $this->db->or_like('d.uom', $like_value);
                $this->db->group_end();
            }
        };

        // ===== totalData (jumlah kombinasi customer+produk+uom) =====
        $this->db->from('tr_invoice_sales i');
        $this->db->join('tr_invoice_sales_detail d', 'd.id_invoice = i.id_invoice', 'inner');
        $this->_filter_produk_cn('i', 'd');
        $apply_filters();

        $this->db->select("COUNT(DISTINCT CONCAT(IFNULL(i.nm_customer,''),'|',IFNULL(d.nm_produk,''),'|',IFNULL(d.uom,''))) AS total", false);

        $totalData = (int)$this->db->get()->row()->total;

        // ===== totalFiltered =====
        $this->db->from('tr_invoice_sales i');
        $this->db->join('tr_invoice_sales_detail d', 'd.id_invoice = i.id_invoice', 'inner');
        $this->_filter_produk_cn('i', 'd');
        $apply_filters();
        $apply_search_filter();

        $this->db->select("COUNT(DISTINCT CONCAT(IFNULL(i.nm_customer,''),'|',IFNULL(d.nm_produk,''),'|',IFNULL(d.uom,''))) AS total", false);

        $totalFiltered = (int)$this->db->get()->row()->total;

        // ===== data =====
        // penjualan_total = INCLUDE PPN. penjualan_total_dpp = EXCLUDE PPN (DPP), setara 4101-01-01.
        // hpp_total = Costbook HPP (d.harga_beli * d.qty), konsisten dgn Report Penjualan vs HPP.
        $this->db->select("
        IFNULL(i.nm_customer,'-') AS pelanggan,
        d.nm_produk AS nama_barang,
        d.uom AS satuan,
        SUM(d.qty - IFNULL(cn.qty_cn, 0)) AS qty_total,
        SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) AS penjualan_total,
        ROUND(SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) / 1.11) AS penjualan_total_dpp,
        SUM(IFNULL(d.harga_beli,0) * (d.qty - IFNULL(cn.qty_cn, 0))) AS hpp_total
    ", false);

        $this->db->from('tr_invoice_sales i');
        $this->db->join('tr_invoice_sales_detail d', 'd.id_invoice = i.id_invoice', 'inner');
        $this->_filter_produk_cn('i', 'd');
        $apply_filters();
        $apply_search_filter();

        $this->db->group_by('pelanggan, d.nm_produk, d.uom');
        $this->db->order_by('pelanggan', 'asc');
        $this->db->order_by('d.nm_produk', 'asc');
        $this->db->order_by('d.uom', 'asc');

        // rekomendasi: report ini tanpa limit, biar subtotal akurat
        // kalau mau tetap pakai limit, boleh, tapi subtotal jadi per halaman.
        if ($limit_length != -1) {
            $this->db->limit($limit_length, $limit_start);
        }

        $query = $this->db->get();

        return [
            'totalData' => $totalData,
            'totalFiltered' => $totalFiltered,
            'query' => $query
        ];
    }

    public function get_export_customer_per_barang($like_value = NULL, $tgl_dari = NULL, $tgl_sampai = NULL, $id_sales = NULL)
    {
        // Group per nm_customer + nm_produk + uom, konsisten dengan grid.
        // Export: include PPN + exclude PPN (DPP) + HPP (costbook).
        $this->db->select("
        IFNULL(i.nm_customer,'-') AS pelanggan,
        d.nm_produk AS nama_barang,
        d.uom AS satuan,
        SUM(d.qty - IFNULL(cn.qty_cn, 0)) AS qty_total,
        SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) AS penjualan_total,
        ROUND(SUM(d.subtotal - IFNULL(cn.nilai_cn, 0)) / 1.11) AS penjualan_total_dpp,
        SUM(IFNULL(d.harga_beli,0) * (d.qty - IFNULL(cn.qty_cn, 0))) AS hpp_total
    ", false);

        $this->db->from('tr_invoice_sales i');
        $this->db->join('tr_invoice_sales_detail d', 'd.id_invoice = i.id_invoice', 'inner');
        $this->_filter_produk_cn('i', 'd');

        // Filter Sales (join ke master customer) - samakan dengan grid
        if (!empty($id_sales)) {
            $this->db->join('master_customers c', 'i.id_customer = c.id_customer');
            $this->db->where('c.id_karyawan', $id_sales);
        }

        if (!empty($tgl_dari))   $this->db->where('DATE(i.created_on) >=', $tgl_dari);
        if (!empty($tgl_sampai)) $this->db->where('DATE(i.created_on) <=', $tgl_sampai);

        if (!empty($like_value)) {
            $this->db->group_start();
            $this->db->like('i.nm_customer', $like_value);
            $this->db->or_like('d.nm_produk', $like_value);
            $this->db->or_like('d.uom', $like_value);
            $this->db->group_end();
        }

        $this->db->group_by('pelanggan, d.nm_produk, d.uom');
        $this->db->order_by('pelanggan', 'asc');
        $this->db->order_by('d.nm_produk', 'asc');
        $this->db->order_by('d.uom', 'asc');

        return $this->db->get()->result();
    }

    // =============================
    // Report Target Sales per Bulan
    // =============================
    public function data_side_report_sales_bulanan()
    {
        $requestData = $_REQUEST;

        $tahun = $requestData['tahun'] ?? date('Y');

        $result = $this->get_query_report_sales_bulanan($tahun);

        echo json_encode([
            "status" => true,
            "data" => $result
        ]);
    }

    public function get_query_report_sales_bulanan($tahun)
    {
        // =========================
        // A) Ambil SEMUA sales dari tabel employee (department = 2)
        // =========================
        $allSales = $this->db->select("id, nm_karyawan")
            ->from("employee")
            ->where("department", 2)
            ->order_by("nm_karyawan", "asc")
            ->get()
            ->result_array();

        // =========================
        // B) TARGET dari target_penjualan
        // =========================
        $targetRows = $this->db->select("
            tp.id_karyawan,
            tp.nm_karyawan,
            tp.jan, tp.feb, tp.mar, tp.apr, tp.mei, tp.jun,
            tp.jul, tp.agu, tp.sep, tp.okt, tp.nov, tp.des
        ", false)
            ->from("target_penjualan tp")
            ->get()
            ->result_array();

        // jadikan map supaya gampang merge
        $targetMap = [];
        foreach ($targetRows as $t) {
            $targetMap[$t['id_karyawan']] = $t;
        }

        // =========================
        // C) ACTUAL dari tr_invoice_sales (pivot per bulan)
        // =========================
        $this->db->select("
        c.id_karyawan,
        SUM(CASE WHEN MONTH(i.created_on)=1  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS jan,
        SUM(CASE WHEN MONTH(i.created_on)=2  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS feb,
        SUM(CASE WHEN MONTH(i.created_on)=3  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS mar,
        SUM(CASE WHEN MONTH(i.created_on)=4  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS apr,
        SUM(CASE WHEN MONTH(i.created_on)=5  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS mei,
        SUM(CASE WHEN MONTH(i.created_on)=6  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS jun,
        SUM(CASE WHEN MONTH(i.created_on)=7  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS jul,
        SUM(CASE WHEN MONTH(i.created_on)=8  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS agu,
        SUM(CASE WHEN MONTH(i.created_on)=9  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS sep,
        SUM(CASE WHEN MONTH(i.created_on)=10 THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS okt,
        SUM(CASE WHEN MONTH(i.created_on)=11 THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS nov,
        SUM(CASE WHEN MONTH(i.created_on)=12 THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS des
    ", false);

        $this->db->from("tr_invoice_sales i");
        $this->db->join("master_customers c", "c.id_customer = i.id_customer", "left");

        // filter tahun / tanggal
        $this->db->where("YEAR(i.created_on)", $tahun);

        if (!empty($tgl_dari)) {
            $this->db->where("DATE(i.created_on) >=", $tgl_dari);
        }
        if (!empty($tgl_sampai)) {
            $this->db->where("DATE(i.created_on) <=", $tgl_sampai);
        }

        // optional: invoice cancel tidak dihitung
        $this->_filter_invoice_cn('i');

        $this->db->group_by("c.id_karyawan");

        $actualRows = $this->db->get()->result_array();

        $actualMap = [];
        foreach ($actualRows as $a) {
            $actualMap[$a['id_karyawan']] = $a;
        }

        // =========================
        // D) MERGE + bentuk 2 baris per sales (berdasarkan SEMUA sales)
        // =========================
        $months = ['jan', 'feb', 'mar', 'apr', 'mei', 'jun', 'jul', 'agu', 'sep', 'okt', 'nov', 'des'];

        $resultRows = [];

        // total cabang (target + actual + actual DPP)
        $totalTarget = array_fill_keys($months, 0);
        $totalActual = array_fill_keys($months, 0);
        $totalActualDpp = array_fill_keys($months, 0);

        foreach ($allSales as $sales) {
            $id_karyawan = $sales['id'];
            $nama_sales  = strtoupper($sales['nm_karyawan']);

            // ambil target kalau ada, kalau tidak 0 semua
            $t = $targetMap[$id_karyawan] ?? array_merge(['id_karyawan' => $id_karyawan, 'nm_karyawan' => $sales['nm_karyawan']], array_fill_keys($months, 0));

            // ambil actual kalau ada, kalau tidak 0 semua
            $a = $actualMap[$id_karyawan] ?? array_merge(['id_karyawan' => $id_karyawan], array_fill_keys($months, 0));

            // --- HITUNG TSCORE
            $t_score_target = 0;
            $t_score_actual = 0;
            $t_score_actual_dpp = 0;

            // Actual DPP per bulan = Actual (include PPN) / 1.11, dibulatkan,
            // selaras dengan Pendapatan Penjualan 4101-01-01.
            $aDpp = [];

            foreach ($months as $m) {
                $aDpp[$m] = round((float)$a[$m] / 1.11);

                $t_score_target += (float)$t[$m];
                $t_score_actual += (float)$a[$m];
                $t_score_actual_dpp += $aDpp[$m];

                $totalTarget[$m] += (float)$t[$m];
                $totalActual[$m] += (float)$a[$m];
                $totalActualDpp[$m] += $aDpp[$m];
            }

            // BARIS 1: TARGET
            $resultRows[] = [
                'nama_sales' => $nama_sales,
                'tipe' => 'Target',
                'jan' => (float)$t['jan'],
                'feb' => (float)$t['feb'],
                'mar' => (float)$t['mar'],
                'apr' => (float)$t['apr'],
                'mei' => (float)$t['mei'],
                'jun' => (float)$t['jun'],
                'jul' => (float)$t['jul'],
                'agu' => (float)$t['agu'],
                'sep' => (float)$t['sep'],
                'okt' => (float)$t['okt'],
                'nov' => (float)$t['nov'],
                'des' => (float)$t['des'],
                't_score' => (float)$t_score_target
            ];

            // BARIS 2: ACTUAL (include PPN)
            $resultRows[] = [
                'nama_sales' => '', // biar tampil kayak excel (nama cuma sekali)
                'tipe' => 'Actual (based on invoice)',
                'jan' => (float)$a['jan'],
                'feb' => (float)$a['feb'],
                'mar' => (float)$a['mar'],
                'apr' => (float)$a['apr'],
                'mei' => (float)$a['mei'],
                'jun' => (float)$a['jun'],
                'jul' => (float)$a['jul'],
                'agu' => (float)$a['agu'],
                'sep' => (float)$a['sep'],
                'okt' => (float)$a['okt'],
                'nov' => (float)$a['nov'],
                'des' => (float)$a['des'],
                't_score' => (float)$t_score_actual
            ];

            // BARIS 3: Revenue (exclude PPn) = Actual / 1.11, selaras 4101-01-01
            $resultRows[] = [
                'nama_sales' => '',
                'tipe' => 'Revenue (exclude PPn)',
                'jan' => (float)$aDpp['jan'],
                'feb' => (float)$aDpp['feb'],
                'mar' => (float)$aDpp['mar'],
                'apr' => (float)$aDpp['apr'],
                'mei' => (float)$aDpp['mei'],
                'jun' => (float)$aDpp['jun'],
                'jul' => (float)$aDpp['jul'],
                'agu' => (float)$aDpp['agu'],
                'sep' => (float)$aDpp['sep'],
                'okt' => (float)$aDpp['okt'],
                'nov' => (float)$aDpp['nov'],
                'des' => (float)$aDpp['des'],
                't_score' => (float)$t_score_actual_dpp
            ];
        }

        // =========================
        // D) TOTAL CABANG (baris bawah)
        // =========================
        $totalTargetScore = array_sum($totalTarget);
        $totalActualScore = array_sum($totalActual);
        $totalActualDppScore = array_sum($totalActualDpp);

        $resultRows[] = [
            'nama_sales' => 'TARGET CABANG',
            'tipe' => 'Target',
            'jan' => $totalTarget['jan'],
            'feb' => $totalTarget['feb'],
            'mar' => $totalTarget['mar'],
            'apr' => $totalTarget['apr'],
            'mei' => $totalTarget['mei'],
            'jun' => $totalTarget['jun'],
            'jul' => $totalTarget['jul'],
            'agu' => $totalTarget['agu'],
            'sep' => $totalTarget['sep'],
            'okt' => $totalTarget['okt'],
            'nov' => $totalTarget['nov'],
            'des' => $totalTarget['des'],
            't_score' => $totalTargetScore
        ];

        $resultRows[] = [
            'nama_sales' => '',
            'tipe' => 'Actual (based on invoice)',
            'jan' => $totalActual['jan'],
            'feb' => $totalActual['feb'],
            'mar' => $totalActual['mar'],
            'apr' => $totalActual['apr'],
            'mei' => $totalActual['mei'],
            'jun' => $totalActual['jun'],
            'jul' => $totalActual['jul'],
            'agu' => $totalActual['agu'],
            'sep' => $totalActual['sep'],
            'okt' => $totalActual['okt'],
            'nov' => $totalActual['nov'],
            'des' => $totalActual['des'],
            't_score' => $totalActualScore
        ];

        $resultRows[] = [
            'nama_sales' => '',
            'tipe' => 'Revenue (exclude PPn)',
            'jan' => $totalActualDpp['jan'],
            'feb' => $totalActualDpp['feb'],
            'mar' => $totalActualDpp['mar'],
            'apr' => $totalActualDpp['apr'],
            'mei' => $totalActualDpp['mei'],
            'jun' => $totalActualDpp['jun'],
            'jul' => $totalActualDpp['jul'],
            'agu' => $totalActualDpp['agu'],
            'sep' => $totalActualDpp['sep'],
            'okt' => $totalActualDpp['okt'],
            'nov' => $totalActualDpp['nov'],
            'des' => $totalActualDpp['des'],
            't_score' => $totalActualDppScore
        ];

        return $resultRows;
    }

    public function get_export_sales_bulanan($tahun = 2025)
    {
        // =========================
        // A) Ambil SEMUA sales dari tabel employee (department = 2)
        // =========================
        $allSales = $this->db->select("id, nm_karyawan")
            ->from("employee")
            ->where("department", 2)
            ->order_by("nm_karyawan", "asc")
            ->get()
            ->result_array();

        // =========================
        // B) TARGET dari target_penjualan
        // =========================
        $targetRows = $this->db->select("
        tp.id_karyawan,
        tp.nm_karyawan,
        tp.jan, tp.feb, tp.mar, tp.apr, tp.mei, tp.jun,
        tp.jul, tp.agu, tp.sep, tp.okt, tp.nov, tp.des
    ", false)
            ->from("target_penjualan tp")
            ->order_by("tp.nm_karyawan", "asc")
            ->get()
            ->result_array();

        $targetMap = [];
        foreach ($targetRows as $t) {
            $targetMap[$t['id_karyawan']] = $t;
        }

        // =========================
        // C) ACTUAL dari tr_invoice_sales (per sales per bulan)
        // =========================
        $this->db->select("
        c.id_karyawan,
        SUM(CASE WHEN MONTH(i.created_on)=1  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS jan,
        SUM(CASE WHEN MONTH(i.created_on)=2  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS feb,
        SUM(CASE WHEN MONTH(i.created_on)=3  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS mar,
        SUM(CASE WHEN MONTH(i.created_on)=4  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS apr,
        SUM(CASE WHEN MONTH(i.created_on)=5  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS mei,
        SUM(CASE WHEN MONTH(i.created_on)=6  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS jun,
        SUM(CASE WHEN MONTH(i.created_on)=7  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS jul,
        SUM(CASE WHEN MONTH(i.created_on)=8  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS agu,
        SUM(CASE WHEN MONTH(i.created_on)=9  THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS sep,
        SUM(CASE WHEN MONTH(i.created_on)=10 THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS okt,
        SUM(CASE WHEN MONTH(i.created_on)=11 THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS nov,
        SUM(CASE WHEN MONTH(i.created_on)=12 THEN (i.grand_total - IFNULL(cn.nilai_cn, 0)) ELSE 0 END) AS des
    ", false);

        $this->db->from("tr_invoice_sales i");
        $this->db->join("master_customers c", "c.id_customer = i.id_customer", "left");
        $this->db->where("YEAR(i.created_on)", $tahun);
        $this->_filter_invoice_cn('i');

        // hanya customer yg punya sales
        $this->db->where("c.id_karyawan >", 0);

        $this->db->group_by("c.id_karyawan");

        $actualRows = $this->db->get()->result_array();

        $actualMap = [];
        foreach ($actualRows as $a) {
            $actualMap[$a['id_karyawan']] = $a;
        }

        // =========================
        // D) Build output 2 baris per sales + total cabang (berdasarkan SEMUA sales)
        // =========================
        $months = ['jan', 'feb', 'mar', 'apr', 'mei', 'jun', 'jul', 'agu', 'sep', 'okt', 'nov', 'des'];

        $resultRows = [];

        $totalTarget = array_fill_keys($months, 0);
        $totalActual = array_fill_keys($months, 0);
        $totalActualDpp = array_fill_keys($months, 0);

        foreach ($allSales as $sales) {
            $id_karyawan = $sales['id'];
            $nama_sales  = $sales['nm_karyawan'];

            // ambil target kalau ada, kalau tidak 0 semua
            $t = $targetMap[$id_karyawan] ?? array_merge(['id_karyawan' => $id_karyawan, 'nm_karyawan' => $nama_sales], array_fill_keys($months, 0));

            // ambil actual kalau ada, kalau tidak 0 semua
            $a = $actualMap[$id_karyawan] ?? array_merge(['id_karyawan' => $id_karyawan], array_fill_keys($months, 0));

            $t_score_target = 0;
            $t_score_actual = 0;
            $t_score_actual_dpp = 0;

            // Actual DPP per bulan = Actual (include PPN) / 1.11, selaras 4101-01-01.
            $aDpp = [];

            foreach ($months as $m) {
                $aDpp[$m] = round((float)$a[$m] / 1.11);

                $t_score_target += (float)$t[$m];
                $t_score_actual += (float)$a[$m];
                $t_score_actual_dpp += $aDpp[$m];

                $totalTarget[$m] += (float)$t[$m];
                $totalActual[$m] += (float)$a[$m];
                $totalActualDpp[$m] += $aDpp[$m];
            }

            // TARGET row
            $resultRows[] = (object)[
                'nama_sales' => $nama_sales,
                'tipe' => 'Target',
                'jan' => (float)$t['jan'],
                'feb' => (float)$t['feb'],
                'mar' => (float)$t['mar'],
                'apr' => (float)$t['apr'],
                'mei' => (float)$t['mei'],
                'jun' => (float)$t['jun'],
                'jul' => (float)$t['jul'],
                'agu' => (float)$t['agu'],
                'sep' => (float)$t['sep'],
                'okt' => (float)$t['okt'],
                'nov' => (float)$t['nov'],
                'des' => (float)$t['des'],
                't_score' => (float)$t_score_target
            ];

            // ACTUAL row (include PPN)
            $resultRows[] = (object)[
                'nama_sales' => '',
                'tipe' => 'Actual (based on invoice)',
                'jan' => (float)$a['jan'],
                'feb' => (float)$a['feb'],
                'mar' => (float)$a['mar'],
                'apr' => (float)$a['apr'],
                'mei' => (float)$a['mei'],
                'jun' => (float)$a['jun'],
                'jul' => (float)$a['jul'],
                'agu' => (float)$a['agu'],
                'sep' => (float)$a['sep'],
                'okt' => (float)$a['okt'],
                'nov' => (float)$a['nov'],
                'des' => (float)$a['des'],
                't_score' => (float)$t_score_actual
            ];

            // Revenue (exclude PPn) row = Actual / 1.11
            $resultRows[] = (object)[
                'nama_sales' => '',
                'tipe' => 'Revenue (exclude PPn)',
                'jan' => (float)$aDpp['jan'],
                'feb' => (float)$aDpp['feb'],
                'mar' => (float)$aDpp['mar'],
                'apr' => (float)$aDpp['apr'],
                'mei' => (float)$aDpp['mei'],
                'jun' => (float)$aDpp['jun'],
                'jul' => (float)$aDpp['jul'],
                'agu' => (float)$aDpp['agu'],
                'sep' => (float)$aDpp['sep'],
                'okt' => (float)$aDpp['okt'],
                'nov' => (float)$aDpp['nov'],
                'des' => (float)$aDpp['des'],
                't_score' => (float)$t_score_actual_dpp
            ];
        }

        // TOTAL CABANG
        $totalTargetScore = array_sum($totalTarget);
        $totalActualScore = array_sum($totalActual);
        $totalActualDppScore = array_sum($totalActualDpp);

        $resultRows[] = (object)[
            'nama_sales' => 'TARGET CABANG',
            'tipe' => 'Target',
            'jan' => $totalTarget['jan'],
            'feb' => $totalTarget['feb'],
            'mar' => $totalTarget['mar'],
            'apr' => $totalTarget['apr'],
            'mei' => $totalTarget['mei'],
            'jun' => $totalTarget['jun'],
            'jul' => $totalTarget['jul'],
            'agu' => $totalTarget['agu'],
            'sep' => $totalTarget['sep'],
            'okt' => $totalTarget['okt'],
            'nov' => $totalTarget['nov'],
            'des' => $totalTarget['des'],
            't_score' => $totalTargetScore
        ];

        $resultRows[] = (object)[
            'nama_sales' => '',
            'tipe' => 'Actual (based on invoice)',
            'jan' => $totalActual['jan'],
            'feb' => $totalActual['feb'],
            'mar' => $totalActual['mar'],
            'apr' => $totalActual['apr'],
            'mei' => $totalActual['mei'],
            'jun' => $totalActual['jun'],
            'jul' => $totalActual['jul'],
            'agu' => $totalActual['agu'],
            'sep' => $totalActual['sep'],
            'okt' => $totalActual['okt'],
            'nov' => $totalActual['nov'],
            'des' => $totalActual['des'],
            't_score' => $totalActualScore
        ];

        $resultRows[] = (object)[
            'nama_sales' => '',
            'tipe' => 'Revenue (exclude PPn)',
            'jan' => $totalActualDpp['jan'],
            'feb' => $totalActualDpp['feb'],
            'mar' => $totalActualDpp['mar'],
            'apr' => $totalActualDpp['apr'],
            'mei' => $totalActualDpp['mei'],
            'jun' => $totalActualDpp['jun'],
            'jul' => $totalActualDpp['jul'],
            'agu' => $totalActualDpp['agu'],
            'sep' => $totalActualDpp['sep'],
            'okt' => $totalActualDpp['okt'],
            'nov' => $totalActualDpp['nov'],
            'des' => $totalActualDpp['des'],
            't_score' => $totalActualDppScore
        ];

        return $resultRows;
    }
}
