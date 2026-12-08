<?php

if (!defined('BASEPATH')) {
	exit('No direct script access allowed');
}

/*
 * @author Syamsudin
 * @copyright Copyright (c) 2022, Syamsudin
 *
 * This is controller for Purchase Order Payment
 */

class Purchase_order_payment extends Admin_Controller
{
	//Permission
	protected $viewPermission 	= 'Purchase_Order.View';
	protected $addPermission  	= 'Purchase_Order.Add';
	protected $managePermission = 'Purchase_Order.Manage';
	protected $deletePermission = 'Purchase_Order.Delete';

	// COA debet biaya kirim PO Non Product di jurnal Receive Invoice Incoming (pelunasan, proporsional qty).
	// WAJIB diisi sesuai arahan finance. Jika kosong, simpan invoice yang punya biaya kirim akan ditolak.
	const COA_BIAYA_KIRIM = '6104-01-01';

	// COA jurnal Receive Invoice DP / Progress / Retensi (IDR maupun valas, nilai sudah dikali kurs)
	const COA_UANG_MUKA_PEMBELIAN = '1103-01-01'; // Uang Muka Pembelian (debet DPP)
	const COA_PPN_DIBAYAR_DIMUKA  = '1107-01-06'; // PPN Dibayar Dimuka (debet PPN)
	const COA_HUTANG_DAGANG       = '2101-01-01'; // Hutang Dagang (kredit DPP + PPN)

	public function __construct()
	{
		parent::__construct();
		$this->load->library(array('upload', 'Image_lib'));
		$this->load->model(array(
			'Purchase_order_payment/Pr_model',
			'Purchase_order_payment/Jurnal_model',
		));
		$this->template->title('Receive Invoice');
		$this->template->page_icon('fa fa-building-o');

		date_default_timezone_set('Asia/Bangkok');
	}
	public function index()
	{
		$this->auth->restrict($this->viewPermission);
		$session = $this->session->userdata('app_session');
		$this->template->page_icon('fa fa-users');

		$this->db->select('a.*, b.nm_lengkap');
		$this->db->from('tr_purchase_order a');
		$this->db->join('users b', 'b.id_user = a.created_by', 'left');
		$this->db->where('a.status', '2');
		$get_list_po = $this->db->get()->result_array();

		$this->template->set('list_po', $get_list_po);
		$this->template->title('Receive Invoice');
		$this->template->render('index_incoming');
	}

	/**
	 * Kunci PO Non Product = no_po (prefix PNP). no_surat PO Non Product bisa sama dengan
	 * no_surat PO biasa (penomoran terpisah), jadi tr_invoice_po.no_po untuk PO Non Product
	 * memakai kode no_po (PNP...), sedangkan PO biasa tetap memakai no_surat.
	 */
	private function is_np_key($key)
	{
		return strpos((string) $key, 'PNP') === 0;
	}

	/**
	 * Ambil header PO berdasarkan kunci invoice (no_surat untuk PO biasa, no_po PNP... untuk PO Non Product).
	 */
	private function get_po_by_key($key)
	{
		if ($this->is_np_key($key)) {
			return $this->db->get_where('tr_purchase_order_non_product', ['no_po' => $key])->row();
		}

		return $this->db->get_where('tr_purchase_order', ['no_surat' => $key])->row();
	}

	/**
	 * Update header PO sesuai tabel asalnya. Kolom yang tidak ada di tabel tujuan dilewati.
	 */
	private function update_po_by_key($key, $data)
	{
		if ($this->is_np_key($key)) {
			$table = 'tr_purchase_order_non_product';
			$where = ['no_po' => $key];
		} else {
			$table = 'tr_purchase_order';
			$where = ['no_surat' => $key];
		}

		$filtered = [];
		foreach ($data as $field => $value) {
			if ($this->db->field_exists($field, $table)) {
				$filtered[$field] = $value;
			}
		}

		if (empty($filtered)) {
			return true;
		}

		return $this->db->update($table, $filtered, $where);
	}

	/**
	 * Daftar PO + TOP (DP / Progress / Retensi) dari PO biasa dan PO Non Product.
	 * Kolom inv_key = kunci yang dipakai di tr_invoice_po.no_po.
	 */
	private function get_list_top_po($group_top, $kode_supplier = '')
	{
		$sources = [
			['table' => 'tr_purchase_order', 'key_col' => 'a.no_surat'],
			['table' => 'tr_purchase_order_non_product', 'key_col' => 'a.no_po'],
		];

		$result = [];
		foreach ($sources as $src) {
			$this->db->select('a.*, ' . $src['key_col'] . ' as inv_key, b.nm_lengkap, c.nama as nm_supplier, d.id as id_invoice, IF(SUM(d.persen_dp) IS NULL, 0, SUM(d.persen_dp)) as ttl_persen_dp, e.id as id_top, e.progress, e.nilai as nilai_top, e.keterangan as keterangan_top');
			$this->db->from($src['table'] . ' a');
			$this->db->join('users b', 'b.id_user = a.created_by', 'left');
			$this->db->join('new_supplier c', 'c.kode_supplier = a.id_suplier', 'left');
			$this->db->join('tr_top_po e', 'e.no_po = a.no_po');
			$this->db->join('tr_invoice_po d', 'd.no_po = ' . $src['key_col'] . ' AND d.id_top = e.id', 'left');
			$this->db->where('e.group_top', $group_top);
			$this->db->where('a.status', '2');
			if ($src['table'] == 'tr_purchase_order_non_product') {
				// Hanya kode PNP... yang bisa dibedakan dari PO biasa (tr_top_po dipakai bersama, kuncinya no_po).
				// Data lama PO Non Product dengan kode P... bentrok dengan PO biasa, jadi tidak ditampilkan.
				$this->db->like('a.no_po', 'PNP', 'after');
			}
			if ($kode_supplier !== '' && $kode_supplier !== null) {
				$this->db->where('a.id_suplier', $kode_supplier);
			}
			$this->db->group_by('e.id');
			$rows = $this->db->get()->result_array();

			foreach ($rows as $row) {
				$result[] = $row;
			}
		}

		usort($result, function ($x, $y) {
			return strcmp((string) $y['created_on'], (string) $x['created_on']);
		});

		return $result;
	}

	/**
	 * Value DP / Progress / Retensi untuk satu termin TOP.
	 * PO Non Product: (DPP + PPN) x progress, TANPA biaya kirim. Biaya kirim ditagih proporsional
	 * di Receive Invoice Incoming. Ini juga menetralkan TOP lama yang nilainya masih termasuk biaya kirim.
	 * PO biasa: tetap memakai tr_top_po.nilai (perilaku lama).
	 */
	private function get_value_top($inv_key, $po, $top)
	{
		$po = (array) $po;
		if (!$this->is_np_key($inv_key)) {
			return (float) $top->nilai;
		}

		$progress = (float) $top->progress;
		$dpp = ((float) $po['hargatotal'] - (float) $po['nilai_disc']) * $progress / 100;
		$ppn = (float) $po['total_ppn'] * $progress / 100;

		return round($dpp + $ppn, 2);
	}

	/**
	 * Biaya kirim PO Non Product yang ditagih di Receive Invoice Incoming, proporsional per qty:
	 * biaya kirim PO x (qty diterima di incoming terpilih / qty PO), maksimal 100%.
	 *
	 * @param string $in_np daftar kode_trans incoming PO Non Product yang sudah di-escape ('TRS1','TRS2')
	 * @return array ['total' => float, 'per_po' => [no_po => float]]
	 */
	private function get_biaya_kirim_incoming($in_np)
	{
		$hasil = ['total' => 0, 'per_po' => []];
		if ($in_np === "''" || $in_np === '') {
			return $hasil;
		}

		$rows = $this->db->query("
			SELECT b.no_po, b.taxtotal, x.qty_in,
				(SELECT SUM(z.qty) FROM dt_trans_po_non_product z WHERE z.no_po = b.no_po) AS qty_po
			FROM (
				SELECT d.no_po, SUM(m.qty_oke) AS qty_in
				FROM (" . $this->np_incoming_map_sql($in_np) . ") m
				JOIN dt_trans_po_non_product d ON d.id = m.dt_id
				GROUP BY d.no_po
			) x
			JOIN tr_purchase_order_non_product b ON b.no_po = x.no_po
		")->result();

		foreach ($rows as $row) {
			$taxtotal = (float) $row->taxtotal;
			$qty_po = (float) $row->qty_po;
			if ($taxtotal <= 0 || $qty_po <= 0) {
				continue;
			}

			$rasio = min(1, (float) $row->qty_in / $qty_po);
			$nilai = round($taxtotal * $rasio, 2);

			$hasil['per_po'][$row->no_po] = $nilai;
			$hasil['total'] += $nilai;
		}

		$hasil['total'] = round($hasil['total'], 2);
		return $hasil;
	}

	/**
	 * Pisahkan daftar kode incoming menjadi incoming PO Non Product (sudah di-escape untuk IN clause).
	 */
	private function get_in_np($no_incoming)
	{
		$no_incoming = array_values(array_filter(array_map('trim', (array) $no_incoming)));
		if (empty($no_incoming)) {
			return "''";
		}

		$in_all = "'" . implode("','", array_map([$this->db, 'escape_str'], $no_incoming)) . "'";
		$np_kode = [];
		$res_np = $this->db->query("SELECT DISTINCT m.kode_trans FROM (" . $this->np_incoming_map_sql($in_all) . ") m")->result();
		foreach ($res_np as $item_np) {
			$np_kode[] = $item_np->kode_trans;
		}

		return !empty($np_kode) ? "'" . implode("','", array_map([$this->db, 'escape_str'], $np_kode)) . "'" : "''";
	}

	public function checkbx()
	{
		$post = $this->input->post();

		if ($post['checkbx'] == 'dp') {
			$get_list_po = $this->get_list_top_po(76);

			$get_supplier = $this->db->get('new_supplier')->result();

			$this->template->set('list_po', $get_list_po);
			$this->template->set('list_supplier', $get_supplier);
			$this->template->render('list_dp');
		} else if ($post['checkbx'] == 'pro') {
			$get_list_po = $this->get_list_top_po(77);

			$get_supplier = $this->db->get('new_supplier')->result();

			$this->template->set('list_po', $get_list_po);
			$this->template->set('list_supplier', $get_supplier);
			$this->template->render('list_pro');
		} else if ($post['checkbx'] == 'ret') {
			$get_list_po = $this->get_list_top_po(78);

			$get_supplier = $this->db->get('new_supplier')->result();

			$this->template->set('list_po', $get_list_po);
			$this->template->set('list_supplier', $get_supplier);
			$this->template->render('list_ret');
		} else {
			$this->db->select('a.*');
			$this->db->from('tr_invoice_po a');
			//$this->db->like('a.no_po', 'TR');
			$this->db->order_by('a.created_date', 'desc');
			$get_list_inc = $this->db->get()->result_array();

			$get_supplier = $this->db->get('new_supplier')->result();

			$this->template->set('list_inc', $get_list_inc);
			$this->template->set('list_supplier', $get_supplier);
			$this->template->render('list_inc');
		}
	}

	public function req_app()
	{
		$no_surat = $this->input->post('no_po');
		$id_top = $this->input->post('id_top');
		$tipe = $this->input->post('tipe');


		// $no_surat di sini adalah kunci invoice: no_surat (PO biasa) atau no_po PNP... (PO Non Product)
		$inv_key = $no_surat;
		$po_table = $this->is_np_key($inv_key) ? 'tr_purchase_order_non_product' : 'tr_purchase_order';
		if ($po_table == 'tr_purchase_order_non_product') {
			$get_po = $this->db->get_where($po_table, ['no_po' => $inv_key])->row_array();
		} else {
			$get_po = $this->db->get_where($po_table, ['no_surat' => $inv_key])->row_array();
		}
		$get_currency = $this->db->get('mata_uang')->result_array();
		$get_supplier = $this->db->get_where('new_supplier', ['kode_supplier' => $get_po['id_suplier']])->row_array();

		$get_total_po = $this->db->select('hargatotal as ttl_po')->get_where($po_table, ['no_po' => $get_po['no_po']])->row_array();

		$get_top = $this->db->get_where('tr_top_po', ['id' => $id_top])->row();

		$progress = $get_top->progress;
		$nilai_disc = ($get_po['nilai_disc']);
		$nilai_ppn = (($get_po['total_ppn']) * $progress / 100);

		$this->template->set('data_po', $get_po);
		$this->template->set('inv_key', $inv_key);
		$this->template->set('list_currency', $get_currency);
		$this->template->set('get_total_po', $get_total_po);
		$this->template->set('get_supplier', $get_supplier);
		$this->template->set('get_top', $get_top);
		$this->template->set('id_top', $id_top);
		$this->template->set('nilai_ppn', $nilai_ppn);
		$this->template->set('nilai_disc', $nilai_disc);
		$this->template->set('progress', $progress);
		$this->template->set('value_top', $this->get_value_top($inv_key, $get_po, $get_top));

		if ($tipe == 'dp') {
			$this->template->render('add');
		}
		if ($tipe == 'pro') {
			$this->template->render('add_pro');
		}
		if ($tipe == 'ret') {
			$this->template->render('add_ret');
		}
	}

	public function req_inc_app()
	{
		$no_surat = $this->input->post('no_po');
		$tipe_incoming = $this->input->post('tipe_incoming');


		$get_currency = $this->db->get('mata_uang')->result_array();

		if ($tipe_incoming == 'incoming material') {
			$get_inc = $this->db->get_where('tr_incoming_check', ['kode_trans' => $no_surat])->row_array();
			$get_total_po = $this->db->query('
				SELECT SUM(a.jumlahharga) as ttl_po
				FROM
					dt_trans_po a 
				WHERE
					a.id IN (SELECT aa.id_po_detail FROM tr_incoming_check_detail aa WHERE aa.kode_trans = "' . $no_surat . '")
			')->row_array();

			$get_po = $this->db->get_where('tr_purchase_order', ['no_po' => $get_inc['no_ipp']])->row();

			$this->db->select('a.nama as nm_supplier');
			$this->db->from('new_supplier a');
			$this->db->join('tr_purchase_order b', 'b.id_suplier = a.kode_supplier', 'left');
			$this->db->where('b.no_po', $get_inc['no_ipp']);
			$get_supplier = $this->db->get()->row();

			// $get_list_inc = $this->db->get_where('tr_incoming_check_detail', ['kode_trans' => $no_surat])->result_array();

			$this->db->select('a.*, b.hargasatuan, b.qty as qty_po, c.no_surat, (d.qty_ng + d.qty_oke) as qty_incoming');
			$this->db->from('tr_incoming_check_detail a');
			$this->db->join('dt_trans_po b', 'b.id = a.id_po_detail', 'left');
			$this->db->join('tr_purchase_order c', 'c.no_po = b.no_po', 'left');
			$this->db->join('tr_checked_incoming_detail d', 'd.id_detail = a.id', 'left');
			$this->db->where('a.kode_trans', $no_surat);
			// $this->db->group_by('a.id');
			$get_list_inc = $this->db->get()->result_array();

			$no_surat = $get_list_inc[0]['no_surat'];

			$get_invoice = $this->db->get_where('tr_invoice_po', ['no_po' => $no_surat])->row_array();

			$total_dp = 0;
			$get_total_dp = $this->db->get_where('tr_invoice_po', ['no_po' => $no_surat])->row_array();
			if (!empty($get_total_dp)) {
				$total_dp = $get_total_dp['value_dp'];
			}

			$total_incoming = 0;
			foreach ($get_list_inc as $item) {
				$total_incoming += ($item['qty_incoming'] * $item['hargasatuan']);
			}
		} else {
			$get_inc = $this->db->get_where('warehouse_adjustment', ['kode_trans' => $no_surat])->row_array();
			$get_total_po = $this->db->query('
				SELECT SUM(a.jumlahharga) as ttl_po
				FROM
					dt_trans_po a 
				WHERE
					a.id IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans = "' . $no_surat . '")
			')->row_array();

			// $get_list_inc = $this->db->get_where('tr_incoming_check_detail', ['kode_trans' => $no_surat])->result_array();

			$get_po = $this->db->get_where('tr_purchase_order', ['no_po' => $get_inc['no_ipp']])->row();

			$this->db->select('a.nama as nm_supplier');
			$this->db->from('new_supplier a');
			$this->db->join('tr_purchase_order b', 'b.id_suplier = a.kode_supplier', 'left');
			$this->db->where('b.no_po', $get_inc['no_ipp']);
			$get_supplier = $this->db->get()->row();

			$get_list_inc = $this->db->query("
				SELECT
					a.*, b.hargasatuan, b.qty as qty_po, c.no_surat, (a.qty_oke + a.qty_rusak) as qty_incoming
				FROM
					warehouse_adjustment_detail a
					LEFT JOIN dt_trans_po b ON b.id = a.no_ipp
					LEFT JOIN tr_purchase_order c ON c.no_po = b.no_po
				WHERE
					a.kode_trans = '" . $no_surat . "'
			")->result_array();

			$no_surat = $get_list_inc[0]['no_surat'];

			$get_invoice = $this->db->get_where('tr_invoice_po', ['no_po' => $no_surat])->row_array();

			$total_dp = 0;
			$get_total_dp = $this->db->get_where('tr_invoice_po', ['no_po' => $no_surat])->row_array();
			if (!empty($get_total_dp)) {
				$total_dp = $get_total_dp['value_dp'];
			}

			$total_incoming = 0;
			foreach ($get_list_inc as $item) {
				$total_incoming += ($item['qty_incoming'] * $item['hargasatuan']);
			}
		}

		$this->template->set('data_inc', $get_inc);
		$this->template->set('list_currency', $get_currency);
		$this->template->set('get_total_po', $get_total_po);
		$this->template->set('list_inc', $get_list_inc);
		$this->template->set('total_dp', $total_dp);
		$this->template->set('total_incoming', $total_incoming);
		$this->template->set('tipe_incoming', $tipe_incoming);
		$this->template->set('get_supplier', $get_supplier);
		$this->template->set('data_po', $get_po);
		$this->template->render('add_inc');
	}

	public function view()
	{
		$id = $this->input->post('id');
		$tipe = $this->input->post('tipe');

		$get_invoice = $this->db->get_where('tr_invoice_po', ['id' => $id])->row_array();
		$id_top = $get_invoice['id_top'];

		$get_po = $this->db->get_where('tr_purchase_order', ['no_surat' => $get_invoice['no_po']])->row();
		$get_top = $this->db->get_where('tr_top_po', ['id' => $id_top])->row();

		$this->template->set('data_invoice', $get_invoice);
		$this->template->set('nilai_ppn', $get_invoice['nilai_ppn']);
		$this->template->set('nilai_disc', $get_invoice['nilai_disc']);
		$this->template->set('nilai_top', $get_top->nilai);
		if ($tipe == 'dp') {
			$this->template->render('view');
		}
		if ($tipe == 'pro') {
			$this->template->render('view_pro');
		}
		if ($tipe == 'ret') {
			$this->template->render('view_ret');
		}
	}

	public function view_inc()
	{
		$id = $this->input->post('id');

		$get_invoice = $this->db->get_where('tr_invoice_po', ['id' => $id])->row_array();
		$kode_trans = str_replace(', ', ',', $get_invoice['no_incoming']);
		$no_incoming = explode(',', $kode_trans);

		// Hitung ulang Total Incoming dari data detail (sama seperti rec_invoice_btn)
		$in_clause = "'" . implode("','", $no_incoming) . "'";

		$total_invoice = 0;
		$query_ttl = "
			SELECT SUM(b.qty_oke * c.hargasatuan) as subtotal
			FROM tr_incoming_check_detail a
			JOIN tr_checked_incoming_detail b ON b.id_detail = a.id
			JOIN dt_trans_po c ON c.id = a.id_po_detail
			WHERE a.kode_trans IN ($in_clause)
			UNION ALL

			SELECT (a.qty_oke * b.hargasatuan) FROM warehouse_adjustment_detail a 
			JOIN dt_trans_po b ON b.id = a.no_ipp 
			LEFT JOIN warehouse_adjustment c ON c.kode_trans = a.kode_trans
			WHERE a.kode_trans IN ($in_clause) AND c.category = 'incoming stok'
			AND NOT EXISTS (SELECT 1 FROM dt_trans_po_non_product x WHERE x.id = a.no_ipp AND FIND_IN_SET(x.no_po, REPLACE(c.no_ipp, ' ', '')))
			UNION ALL

			SELECT (m.qty_oke * x.hargasatuan)
			FROM (" . $this->np_incoming_map_sql($in_clause) . ") m
			JOIN dt_trans_po_non_product x ON x.id = m.dt_id
			UNION ALL

			SELECT (a.qty_oke * b.harga) FROM warehouse_adjustment_detail a 
			JOIN tr_pr_detail_kasbon b ON b.id_detail = a.id_po_detail AND b.id_kasbon = a.no_ipp 
			LEFT JOIN warehouse_adjustment c ON c.kode_trans = a.kode_trans
			WHERE a.kode_trans IN ($in_clause) AND c.category = 'incoming non rutin'
			UNION ALL

			SELECT (a.qty_oke * d.hargasatuan) FROM warehouse_adjustment_detail a 
			JOIN tr_purchase_order b ON b.no_surat = a.no_ipp 
			JOIN dt_trans_po d ON d.no_po = b.no_po AND a.nm_material = d.namamaterial 
			LEFT JOIN warehouse_adjustment c ON c.kode_trans = a.kode_trans
			WHERE a.kode_trans IN ($in_clause) AND c.category = 'incoming asset'
		";
		$res_ttl = $this->db->query($query_ttl)->result();
		foreach ($res_ttl as $row) $total_invoice += $row->subtotal;

		// Override total_pembelian dan nilai_ppn dengan perhitungan ulang
		$kurs = (!empty($get_invoice['kurs']) && $get_invoice['kurs'] > 0) ? $get_invoice['kurs'] : 1;
		$total_invoice_final = $total_invoice * $kurs;
		$nilai_ppn = $total_invoice_final * 11 / 100;

		$get_invoice['total_pembelian'] = $total_invoice;
		$get_invoice['nilai_ppn'] = $nilai_ppn;

		$this->template->set('data_invoice', $get_invoice);
		$this->template->set('no_incoming', $no_incoming);

		$this->template->render('view_inc');
	}

	/**
	 * Normalisasi string angka berformat (dari field autoNumeric / number_format)
	 * menjadi nilai numeric murni yang aman disimpan ke DB.
	 *
	 * Menangani kasus di mana pemisah ribuan bisa berupa koma (default autoNumeric)
	 * ATAU titik (locale Indonesia), sehingga "709.000" tidak lagi terbaca menjadi 709.
	 *
	 * Aturan:
	 *  - Jika ada koma DAN titik: separator terakhir dianggap desimal, sisanya ribuan.
	 *  - Jika hanya koma: koma dianggap pemisah ribuan (bawaan autoNumeric) -> dibuang.
	 *  - Jika hanya titik:
	 *      * tepat 3 digit setelah titik tunggal -> pemisah ribuan -> dibuang (709.000 => 709000)
	 *      * selain itu (1, 2, atau >=4 digit) -> dianggap desimal.
	 *      * lebih dari satu titik -> semua dianggap pemisah ribuan.
	 */
	private function clean_number($value)
	{
		if ($value === null) {
			return 0;
		}

		$s = trim((string) $value);
		if ($s === '') {
			return 0;
		}

		// Tangani tanda negatif
		$neg = (strpos($s, '-') === 0) ? '-' : '';

		// Sisakan hanya digit, koma, dan titik
		$s = preg_replace('/[^0-9.,]/', '', $s);
		if ($s === '') {
			return 0;
		}

		$hasComma = strpos($s, ',') !== false;
		$hasDot   = strpos($s, '.') !== false;

		if ($hasComma && $hasDot) {
			// Separator yang muncul paling akhir = pemisah desimal
			if (strrpos($s, ',') > strrpos($s, '.')) {
				// koma sebagai desimal, titik sebagai ribuan
				$s = str_replace('.', '', $s);
				$s = str_replace(',', '.', $s);
			} else {
				// titik sebagai desimal, koma sebagai ribuan
				$s = str_replace(',', '', $s);
			}
		} elseif ($hasComma) {
			// Hanya koma -> pemisah ribuan (bawaan autoNumeric)
			$s = str_replace(',', '', $s);
		} elseif ($hasDot) {
			$dotCount = substr_count($s, '.');
			if ($dotCount > 1) {
				// Beberapa titik pasti pemisah ribuan
				$s = str_replace('.', '', $s);
			} else {
				$decimals = strlen(substr(strrchr($s, '.'), 1));
				if ($decimals === 3) {
					// Pola ribuan ala Indonesia: 709.000 -> 709000
					$s = str_replace('.', '', $s);
				}
				// selain itu: biarkan titik sebagai desimal
			}
		}

		return (float) ($neg . $s);
	}

	public function save_invoice()
	{
		$post = $this->input->post();

		$config['upload_path'] = './uploads/invoice'; //path folder
		$config['allowed_types'] = '*'; //type yang dapat diakses bisa anda sesuaikan
		$config['max_size'] = 100000000; // Maximum file size in kilobytes (2MB).
		$config['encrypt_name'] = TRUE; // Encrypt the uploaded file's name.
		$config['remove_spaces'] = FALSE; // Remove spaces from the file name.

		$this->load->library('upload', $config);
		$this->upload->initialize($config);

		$this->db->trans_begin();

		$link_doc = '';
		if ($this->upload->do_upload('upload_invoice')) {
			$data_upload_po = $this->upload->data();
			$link_doc = 'uploads/invoice/' . $data_upload_po['file_name'];
		}

		// Receive Invoice DP/Progress/Retensi: kunci invoice dikirim form lewat no_po
		// (no_surat PO biasa / no_po PNP... untuk PO Non Product). Fallback ke nomor_po.
		if ($post['tipe_req'] == 'dp' && (!isset($post['no_po']) || $post['no_po'] === '')) {
			$post['no_po'] = $post['nomor_po'];
		}

		$no_po = $post['no_po'];
		$no_po1 = $post['nomor_po'];
		$kurs = $this->clean_number($post['kurs']);

		$no_invoice = $this->Pr_model->generate_no_invoice();

		// Porsi biaya kirim (PO Non Product) untuk DP / Progress / Retensi.
		// Dihitung ulang di server, tidak memakai nilai dari form.
		$biaya_kirim_inc = 0;
		if ($post['tipe_req'] == 'dp') {
			// PO Non Product: Value DP/Progress/Retensi = DPP + PPN (tanpa biaya kirim)
			if ($this->is_np_key($post['no_po'])) {
				$get_po_top = $this->get_po_by_key($post['no_po']);
				$get_top_val = $this->db->get_where('tr_top_po', ['id' => $post['id_top']])->row();
				if (!empty($get_po_top) && !empty($get_top_val)) {
					$post['value_dp'] = number_format($this->get_value_top($post['no_po'], $get_po_top, $get_top_val), 2, '.', '');
				}
			}
		} else {
			// Receive Invoice Incoming: biaya kirim PO Non Product proporsional per qty diterima
			$kirim_inc = $this->get_biaya_kirim_incoming($this->get_in_np(explode(',', str_replace(' ', '', $post['nomor_po']))));
			$biaya_kirim_inc = $kirim_inc['total'];

			if ($biaya_kirim_inc > 0 && trim((string) self::COA_BIAYA_KIRIM) === '') {
				$this->db->trans_rollback();
				echo json_encode([
					'status' => 0,
					'pesan' => 'COA Biaya Kirim belum diatur (COA_BIAYA_KIRIM di controller Purchase_order_payment). Hubungi admin sistem.'
				]);
				return;
			}
		}

		if ($post['tipe_req'] == 'dp') {
			$get_po = $this->get_po_by_key($post['no_po']);
			$get_supplier = $this->db->get_where('new_supplier', ['kode_supplier' => $get_po->id_suplier])->row();

			$insert_invoice = $this->db->insert('tr_invoice_po', [
				'id' => $no_invoice,
				'no_po' => $post['no_po'],
				'curr' => $post['currency'],
				'invoice_date' => $post['invoice_date'],
				'value_dp' => $this->clean_number($post['value_dp']),
				'invoice_no' => $post['nomor_invoice'],
				'total_pembelian' => $this->clean_number($post['total_pembelian']),
				'no_faktur_pajak' => $post['nomor_faktur_pajak'],
				'persen_dp' => $post['persen_dp'],
				'link_doc' => $link_doc,
				'invoice_date_real' => $post['invoice_date_real'],
				'tanggal_faktur_pajak' => $post['tanggal_faktur_pajak'],
				'id_supplier' => $get_supplier->kode_supplier,
				'nm_supplier' => $get_supplier->nama,
				'id_top' => $post['id_top'],
				'bank' => $post['bank'],
				'no_bank' => $post['no_bank'],
				'nm_acc_bank' => $post['nm_acc_bank'],
				'nilai_disc' => $this->clean_number($post['nilai_disc']),
				'nilai_ppn' => $this->clean_number($post['nilai_ppn']),
				'total_invoice' => $this->clean_number($post['nilai_ppn']) + $this->clean_number($post['total_pembelian']),
				'kurs' => $this->clean_number($post['kurs']),
				'created_by' => $this->auth->user_id(),
				'created_date' => date('Y-m-d H:i:s')
			]);
			if (!$insert_invoice) {
				print_r($this->db->error($insert_invoice));
			}
		} else {
			$arr_id_suplier = [];
			$get_id_suplier = $this->db->query("SELECT a.id_suplier FROM tr_purchase_order a WHERE a.no_surat IN ('" . str_replace(",", "','", $post['nomor_po']) . "') GROUP BY a.id_suplier")->result();
			foreach ($get_id_suplier as $item_id_suplier) {
				$arr_id_suplier[] = $item_id_suplier->id_suplier;
			}

			$arr_nm_supplier = [];
			$get_nm_supplier = $this->db->query("SELECT a.nama FROM new_supplier a WHERE a.kode_supplier IN ('" . str_replace(",", "','", implode(',', $arr_id_suplier)) . "')")->result();
			foreach ($arr_nm_supplier as $item_nm_supplier) {
				$arr_nm_supplier[] = $item_nm_supplier->nama;
			}

			$insert_invoice = $this->db->insert('tr_invoice_po', [
				'id' => $no_invoice,
				'no_po' => $post['no_po'],
				'no_incoming' => $post['nomor_po'],
				'curr' => $post['currency'],
				'invoice_date' => $post['invoice_date'],
				'value_dp' => $this->clean_number($post['value_dp']),
				'invoice_no' => $post['nomor_invoice'],
				'total_pembelian' => $this->clean_number($post['total_pembelian']),
				'no_faktur_pajak' => $post['nomor_faktur_pajak'],
				'link_doc' => $link_doc,
				'req_payment_po' => $this->clean_number($post['req_payment_po']),
				'total_invoice' => $this->clean_number($post['total_invoice']),
				'notes' => $post['notes'],
				'invoice_date_real' => $post['invoice_date_real'],
				'tanggal_faktur_pajak' => $post['tanggal_faktur_pajak'],
				'id_supplier' => $post['kode_supplier'],
				'nm_supplier' => $post['nama_supplier'],
				'nilai_ppn' => $this->clean_number($post['nilai_ppn']),
				'nilai_disc' => $this->clean_number($post['nilai_disc']),
				'bank' => $post['bank'],
				'no_bank' => $post['no_bank'],
				'nm_acc_bank' => $post['nm_acc_bank'],
				'kurs' => $this->clean_number($post['kurs']),
				'nilai_retur' => $this->clean_number(isset($post['nilai_retur']) ? $post['nilai_retur'] : '0'),
				'total_tagihan' => $this->clean_number(isset($post['total_tagihan']) ? $post['total_tagihan'] : '0'),
				'id_retur_pembelian' => isset($post['id_retur_pembelian']) ? $post['id_retur_pembelian'] : null,
				'created_by' => $this->auth->user_id(),
				'created_date' => date('Y-m-d H:i:s')
			]);
			if (!$insert_invoice) {
				print_r($this->db->error($insert_invoice));
			}

			// Simpan porsi biaya kirim (kolom opsional, lihat SQL ALTER TABLE tr_invoice_po ADD biaya_kirim)
			if ($biaya_kirim_inc > 0 && $this->db->field_exists('biaya_kirim', 'tr_invoice_po')) {
				$this->db->update('tr_invoice_po', ['biaya_kirim' => $biaya_kirim_inc], ['id' => $no_invoice]);
			}

			// Update settlement di tabel retur pembelian jika ada retur yang dipilih
			$nilai_retur_settle = (float) $this->clean_number(isset($post['nilai_retur']) ? $post['nilai_retur'] : '0');
			$ids_retur_pembelian = isset($post['id_retur_pembelian']) ? $post['id_retur_pembelian'] : '';
			if ($nilai_retur_settle > 0 && !empty($ids_retur_pembelian)) {
				$arr_ids = array_filter(explode(',', $ids_retur_pembelian));
				$sisa_settle = $nilai_retur_settle;

				foreach ($arr_ids as $id_retur) {
					if ($sisa_settle <= 0) break;

					$get_retur = $this->db->get_where('tr_retur_pembelian', ['id' => $id_retur])->row();
					if (!$get_retur || $get_retur->sisa_retur <= 0) continue;

					// Settle sebesar sisa_retur atau sisa yang perlu di-settle (mana yang lebih kecil)
					$settle_amount = min($sisa_settle, $get_retur->sisa_retur);
					$new_settlement = $get_retur->settlement + $settle_amount;
					$new_sisa_retur = $get_retur->total_retur - $new_settlement;
					if ($new_sisa_retur < 0) $new_sisa_retur = 0;

					$update_status = ($new_sisa_retur <= 0) ? 3 : $get_retur->status;

					$this->db->update('tr_retur_pembelian', [
						'settlement' => $new_settlement,
						'sisa_retur' => $new_sisa_retur,
						'status' => $update_status,
						'updated_by' => $this->auth->user_id(),
						'updated_date' => date('Y-m-d H:i:s'),
					], ['id' => $id_retur]);

					$sisa_settle -= $settle_amount;
				}
			}
		}

		$get_users = $this->db->get_where('users', ['id_user' => $this->auth->user_id()])->row_array();

		if ($post['tipe_req'] == 'dp') {
			$get_po = $this->get_po_by_key($post['no_po']);
			$get_supplier = $this->db->get_where('new_supplier', ['kode_supplier' => $get_po->id_suplier])->row();

			$get_top = $this->db->get_where('tr_top_po', ['id' => $post['id_top']])->row();
			if ($get_top->group_top == 76) {
				$insert_expense = $this->db->insert('tr_expense', [
					'no_doc' => $no_invoice,
					'tgl_doc' => $post['invoice_date'],
					'nama' => $get_users['nm_lengkap'],
					'approval' => $get_users['nm_lengkap'],
					'status' => 1,
					'created_by' => $get_users['nm_lengkap'],
					'created_on' => date('Y-m-d H:i:s'),
					'approved_by' => $get_users['nm_lengkap'],
					'approved_on' => date('Y-m-d H:i:s'),
					'jumlah' => $this->clean_number($post['value_dp']),
					'informasi' => 'Pembayaran DP : ' . $no_po . ' (' . $get_supplier->nama . ')',
					'exp_inv_po' => 1,
					'bank_id' => $post['bank'],
					'accnumber' => $post['no_bank'],
					'accname' => $post['nm_acc_bank'],
					'id_po' => $post['no_po']
				]);
				if (!$insert_expense) {
					print_r($this->db->error($insert_expense));
					exit;
				}

				$insert_expense_detail = $this->db->insert('tr_expense_detail', [
					'tanggal' => $post['invoice_date'],
					'no_doc' => $no_invoice,
					'deskripsi' => 'Pembayaran DP : ' . $no_po . ' (' . $get_supplier->nama . ')',
					'qty' => 1,
					'harga' => $this->clean_number($post['value_dp']),
					'total_harga' => $this->clean_number($post['value_dp']),
					'status' => 0,
					'keterangan' => 'Pembayaran DP : ' . $no_po . ' (' . $get_supplier->nama . ')',
					'expense' => $this->clean_number($post['value_dp']),
					'created_by' => $get_users['nm_lengkap'],
					'created_on' => date('Y-m-d H:i:s')
				]);
				if (!$insert_expense_detail) {
					print_r($this->db->error($insert_expense_detail));
					exit;
				}

				if ($post['currency'] == 'IDR') {
					$kurs  = 1;
				} else {
					$kurs  = $this->clean_number($post['kurs']);
				}

				$dpp_dp_idr = ($this->clean_number($post['total_pembelian']) * $kurs);
				$dpp_dp = ($this->clean_number($post['total_pembelian']));

				$update_uang_muka = $this->update_po_by_key($no_po, ['uang_muka_idr' => $dpp_dp_idr]);
				$update_uang_muka1 = $this->update_po_by_key($no_po, ['uang_muka' => $dpp_dp]);
				$update_kurs       = $this->update_po_by_key($no_po, ['kurs_terima_invoice' => $kurs]);
			}
			if ($get_top->group_top == 77) {
				$insert_expense = $this->db->insert('tr_expense', [
					'no_doc' => $no_invoice,
					'tgl_doc' => $post['invoice_date'],
					'nama' => $get_users['nm_lengkap'],
					'approval' => $get_users['nm_lengkap'],
					'status' => 1,
					'created_by' => $get_users['nm_lengkap'],
					'created_on' => date('Y-m-d H:i:s'),
					'approved_by' => $get_users['nm_lengkap'],
					'approved_on' => date('Y-m-d H:i:s'),
					'jumlah' => $this->clean_number($post['value_dp']),
					'informasi' => 'Pembayaran Progress : ' . $no_po . ' (' . $get_supplier->nama . ')',
					'exp_inv_po' => 1,
					'bank_id' => $post['bank'],
					'accnumber' => $post['no_bank'],
					'accname' => $post['nm_acc_bank']
				]);
				if (!$insert_expense) {
					print_r($this->db->error($insert_expense));
					exit;
				}

				$insert_expense_detail = $this->db->insert('tr_expense_detail', [
					'tanggal' => $post['invoice_date'],
					'no_doc' => $no_invoice,
					'deskripsi' => 'Pembayaran Progress : ' . $no_po . ' (' . $get_supplier->nama . ')',
					'qty' => 1,
					'harga' => $this->clean_number($post['value_dp']),
					'total_harga' => $this->clean_number($post['value_dp']),
					'status' => 0,
					'keterangan' => 'Pembayaran Progress : ' . $no_po . ' (' . $get_supplier->nama . ')',
					'expense' => $this->clean_number($post['value_dp']),
					'created_by' => $get_users['nm_lengkap'],
					'created_on' => date('Y-m-d H:i:s')
				]);
				if (!$insert_expense_detail) {
					print_r($this->db->error($insert_expense_detail));
					exit;
				}

				if ($post['currency'] == 'IDR') {
					$kurs  = 1;
				} else {
					$kurs  = $this->clean_number($post['kurs']);
				}

				$dpp_dp_idr = ($this->clean_number($post['total_pembelian']) * $kurs);
				$dpp_dp = ($this->clean_number($post['total_pembelian']));

				$update_uang_muka = $this->update_po_by_key($no_po, ['uang_muka_idr' => $dpp_dp_idr]);
				$update_uang_muka1 = $this->update_po_by_key($no_po, ['uang_muka' => $dpp_dp]);
				$update_kurs       = $this->update_po_by_key($no_po, ['kurs_terima_invoice' => $kurs]);
			}
			if ($get_top->group_top == 78) {
				$insert_expense = $this->db->insert('tr_expense', [
					'no_doc' => $no_invoice,
					'tgl_doc' => $post['invoice_date'],
					'nama' => $get_users['nm_lengkap'],
					'approval' => $get_users['nm_lengkap'],
					'status' => 1,
					'created_by' => $get_users['nm_lengkap'],
					'created_on' => date('Y-m-d H:i:s'),
					'approved_by' => $get_users['nm_lengkap'],
					'approved_on' => date('Y-m-d H:i:s'),
					'jumlah' => $this->clean_number($post['value_dp']),
					'informasi' => 'Pembayaran Retensi : ' . $no_po1 . ' (' . $get_supplier->nama . ')',
					'exp_inv_po' => 1,
					'bank_id' => $post['bank'],
					'accnumber' => $post['no_bank'],
					'accname' => $post['nm_acc_bank']
				]);
				if (!$insert_expense) {
					print_r($this->db->error($insert_expense));
					exit;
				}

				$insert_expense_detail = $this->db->insert('tr_expense_detail', [
					'tanggal' => $post['invoice_date'],
					'no_doc' => $no_invoice,
					'deskripsi' => 'Pembayaran Retensi : ' . $no_po1 . ' (' . $get_supplier->nama . ')',
					'qty' => 1,
					'harga' => $this->clean_number($post['value_dp']),
					'total_harga' => $this->clean_number($post['value_dp']),
					'status' => 0,
					'keterangan' => 'Pembayaran Retensi : ' . $no_po1 . ' (' . $get_supplier->nama . ')',
					'expense' => $this->clean_number($post['value_dp']),
					'created_by' => $get_users['nm_lengkap'],
					'created_on' => date('Y-m-d H:i:s')
				]);
				if (!$insert_expense) {
					print_r($this->db->error($insert_expense));
					exit;
				}
			}
		} else {
			$arr_id_suplier = [];
			$get_id_suplier = $this->db->query("SELECT a.id_suplier FROM tr_purchase_order a WHERE a.no_surat IN ('" . str_replace(",", "','", $post['no_po']) . "') GROUP BY a.id_suplier")->result();
			foreach ($get_id_suplier as $item_id_suplier) {
				$arr_id_suplier[] = $item_id_suplier->id_suplier;
			}

			// print_r(str_replace(",", "','", $post['nomor_po']));
			// exit;

			$arr_nm_supplier = [];
			if (!empty($arr_id_suplier)) {
				$get_nm_supplier = $this->db->select('nama')->from('new_supplier')->where_in('kode_supplier', $arr_id_suplier)->get()->result();
				foreach ($get_nm_supplier as $item_nm_supplier) {
					$arr_nm_supplier[] = $item_nm_supplier->nama;
				}
			}

			$check_po = $this->db->get_where('tr_purchase_order', ['no_surat' => $no_po])->result();
			if (count($check_po) < 1) {
				$update_kurs       = $this->db->update('rutin_non_planning_header', ['kurs_terima_invoice_progress' => $kurs], ['no_pr' => $no_po]);
			} else {
				$update_kurs       = $this->db->update('tr_purchase_order', ['kurs_terima_invoice_progress' => $kurs], ['no_surat' => $no_po]);
			}


			$insert_expense = $this->db->insert('tr_expense', [
				'no_doc' => $no_invoice,
				'tgl_doc' => $post['invoice_date'],
				'nama' => $get_users['nm_lengkap'],
				'approval' => $get_users['nm_lengkap'],
				'status' => 1,
				'created_by' => $get_users['nm_lengkap'],
				'created_on' => date('Y-m-d H:i:s'),
				'approved_by' => $get_users['nm_lengkap'],
				'approved_on' => date('Y-m-d H:i:s'),
				'jumlah' => $this->clean_number($post['req_payment_po']),
				'informasi' => 'Pembayaran PO : ' . $no_po . ' (' . implode(', ', $arr_nm_supplier) . ')',
				'bank_id' => $post['bank'],
				'accnumber' => $post['no_bank'],
				'accname' => $post['nm_acc_bank'],
				'id_po' => $post['no_po'],
				'exp_inv_po' => 1
			]);
			if (!$insert_expense) {
				print_r($this->db->error($insert_expense));
				exit;
			}

			$insert_expense_detail = $this->db->insert('tr_expense_detail', [
				'tanggal' => $post['invoice_date'],
				'no_doc' => $no_invoice,
				'deskripsi' => 'Pembayaran PO : ' . $no_po . ' (' . implode(', ', $arr_nm_supplier) . ')',
				'qty' => 1,
				'harga' => $this->clean_number($post['req_payment_po']),
				'total_harga' => $this->clean_number($post['req_payment_po']),
				'status' => 0,
				'keterangan' => 'Pembayaran PO : ' . $no_po . ' (' . implode(', ', $arr_nm_supplier) . ')',
				'expense' => $this->clean_number($post['req_payment_po']),
				'created_by' => $get_users['nm_lengkap'],
				'created_on' => date('Y-m-d H:i:s')
			]);
			if (!$insert_expense_detail) {
				print_r($this->db->error($insert_expense_detail));
				exit;
			}
		}

		if ($post['tipe_req'] == 'dp') {
			$update_po = $this->update_po_by_key($post['no_po'], ['po_inv_create' => 1]);
			if (!$update_po) {
				print_r($this->db->error($update_po));
				exit;
			}
		} else {
			$clean_no_po = str_replace(', ', ',', $post['nomor_po']);

			$update_incoming = $this->db->where_in('kode_trans', explode(',', $clean_no_po));
			$update_incoming = $this->db->update('tr_incoming_check', ['inc_inv_create' => 1]);
			if (!$update_incoming) {
				print_r($this->db->error($update_incoming));
				exit;
			}

			$update_warehouse = $this->db->where_in('kode_trans', explode(',', $clean_no_po));
			$update_warehouse = $this->db->update('warehouse_adjustment', ['inc_inv_create' => 1]);
			if (!$update_warehouse) {
				print_r($this->db->error($update_warehouse));
				exit;
			}

			$update_invoice = $this->db->where_in('kode_trans', explode(',', $clean_no_po));
			$update_invoice = $this->db->delete('tr_check_invoice');
			if (!$update_invoice) {
				print_r($this->db->error($update_invoice));
				exit;
			}
		}

		//tambahan syam 16/07/2024
		//edit febry 08/04/2026

		$no_inc = $post['nomor_po'];


		$totalunbill = 0;
		$totalap = 0;
		$coaunbill = '';
		$coaap = '';


		if ($post['tipe_req'] == 'dp') {
			$get_supplier = $this->db->get_where('new_supplier', ['kode_supplier' => $get_po->id_suplier])->row();
			if ($post['currency'] == 'IDR') {
				$kurs  = 1;
				$jenis_jurnal = 'JV001';
			} else {
				$kurs  = $this->clean_number($post['kurs']);
				$jenis_jurnal = 'JV004';
			}

			$total_pembelian = $this->clean_number($post['total_pembelian']) * $kurs;
			$nilai_ppn = $this->clean_number($post['nilai_ppn']) * $kurs;
			$kode_supplier = $get_supplier->kode_supplier;
			$nama = $get_supplier->nama;
		} else {

			if ($post['currency'] == 'IDR') {
				$kurs  = 1;
				$jenis_jurnal = 'JV003';
			} else {
				$kurs  = $this->clean_number($post['kurs']);
				$jenis_jurnal = 'JV006';
			}

			$total_pembelian = $this->clean_number($post['total_pembelian']) * $kurs;
			$nilai_ppn = $this->clean_number($post['nilai_ppn']) * $kurs;
			$kode_supplier = implode(', ', $arr_id_suplier);
			$nama = implode(', ', $arr_nm_supplier);
		}

		// print_r($jenis_jurnal);
		// exit;

		$datajurnal1 = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' order by parameter_no")->result();

		$nilai_incoming = $total_pembelian;

		// $clean_no_po hanya terisi di alur incoming. Untuk DP/Progress/Retensi, referensi kartu hutang = kunci PO
		// (no_surat PO biasa / no_po PNP... PO Non Product).
		$kode_trans = ($post['tipe_req'] == 'dp') ? $post['no_po'] : $clean_no_po;
		$data_incoming = $this->db->select('
        g.no_po,
        h.no_surat,
        SUM(b.total_harga) as total_harga
    	')
			->from('tr_incoming_check_detail a')
			->join('tr_checked_incoming_detail b', 'b.id_detail = a.id', 'left')
			->join('dt_trans_po g', 'g.id = a.id_po_detail', 'left')
			->join('tr_purchase_order h', 'h.no_po = g.no_po', 'left')
			->where('a.kode_trans', $kode_trans)
			->group_by('g.no_po')
			->get()
			->result();

		$biaya_kirim_inc_idr = 0;
		if ($post['tipe_req'] != 'dp') {
			$biaya_kirim_inc_idr = $biaya_kirim_inc * $kurs;

			// Incoming PO Non Product (warehouse_adjustment) tidak tercakup query di atas,
			// sehingga baris Unbill (debet DPP) dan nilai hutangnya tidak terjurnal. Tambahkan per PO.
			$kode_inc_post = array_values(array_filter(explode(',', str_replace(' ', '', $post['nomor_po']))));

			// Incoming PO Non Product yang sudah dijurnal saat Incoming Departemen:
			// debet Unbill = Unbill yang dikredit saat incoming (sudah bersih diskon & DP).
			$this->load->library('Np_incoming_jurnal');
			$unbill_np_jurnal = $this->np_incoming_jurnal->get_unbill($kode_inc_post);
			foreach ($unbill_np_jurnal['per_po'] as $no_po_np => $item_unbill) {
				$data_incoming[] = (object) [
					'no_po'       => $no_po_np,
					'no_surat'    => $item_unbill['no_surat'],
					'total_harga' => $item_unbill['unbill'],
				];
			}

			// Incoming PO Non Product lama tanpa jurnal incoming: nilai barang penuh (perhitungan lama)
			$in_np_jurnal = $this->get_in_np(array_values(array_diff($kode_inc_post, $unbill_np_jurnal['kode'])));
			if ($in_np_jurnal !== "''") {
				$data_incoming_np = $this->db->query("
					SELECT d.no_po, b.no_surat, SUM(m.qty_oke * d.hargasatuan) AS total_harga
					FROM (" . $this->np_incoming_map_sql($in_np_jurnal) . ") m
					JOIN dt_trans_po_non_product d ON d.id = m.dt_id
					JOIN tr_purchase_order_non_product b ON b.no_po = d.no_po
					GROUP BY d.no_po, b.no_surat
				")->result();
				$data_incoming = array_merge($data_incoming, $data_incoming_np);
			}
		}

		$nomor_jurnal = $jenis_jurnal . $no_po . rand(100, 999);
		// Tanggal jurnal: untuk incoming mengikuti Tanggal Faktur Pajak (fallback ke invoice_date).
		// Tanggal invoice dan kartu hutang tetap memakai invoice_date.
		$tgl_jurnal = $post['invoice_date'];
		if ($post['tipe_req'] != 'dp' && !empty($post['tanggal_faktur_pajak'])) {
			$tgl_jurnal = $post['tanggal_faktur_pajak'];
		}
		$payment_date = $tgl_jurnal; //date("Y-m-d");
		$det_Jurnaltes1 = array();
		if ($post['tipe_req'] == 'dp') {
			// Jurnal Receive Invoice DP / Progress / Retensi (COA dari konstanta class, bukan template JV001/JV004):
			//   Dr Uang Muka Pembelian   (DPP)
			//   Dr PPN Dibayar Dimuka    (PPN)
			//      Cr Hutang Dagang      (DPP + PPN)
			if ($total_pembelian > 0) {
				$ket_dp = 'PO ' . $post['nomor_po'] . ', FP:' . $post['nomor_faktur_pajak'] . ', Sup:' . $nama;
				$baris_dp = [
					[self::COA_UANG_MUKA_PEMBELIAN, $total_pembelian, 0],
					[self::COA_PPN_DIBAYAR_DIMUKA, $nilai_ppn, 0],
					[self::COA_HUTANG_DAGANG, 0, $total_pembelian + $nilai_ppn],
				];

				foreach ($baris_dp as $baris) {
					if ($baris[1] <= 0 && $baris[2] <= 0) continue;

					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'JV',
						'no_perkiraan' => $baris[0],
						'keterangan' => $ket_dp,
						'no_reff' => $post['nomor_invoice'],
						'debet' => $baris[1],
						'kredit' => $baris[2],
						'no_request' => $post['nomor_po'],
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $kode_supplier,
						'stspos' => '1'
					);
				}

				$totalunbill = $total_pembelian;
				$coaunbill = self::COA_UANG_MUKA_PEMBELIAN;
				$totalap = $total_pembelian + $nilai_ppn;
				$coaap = self::COA_HUTANG_DAGANG;
			}
		} else {
			if ($total_pembelian > 0) {
				foreach ($datajurnal1 as $rec) {
					if ($rec->parameter_no == "1") {

						foreach ($data_incoming as $row) {

							if ($row->total_harga <= 0) continue;

							$det_Jurnaltes1[] = array(
								'nomor'        => $nomor_jurnal,
								'tanggal'      => $payment_date,
								'tipe'         => 'JV',
								'no_perkiraan' => $rec->no_perkiraan,
								'keterangan'   => 'Receive Invoice PO ' . $row->no_surat . ' dari Incoming ' . $kode_trans . ', Sup:' . $nama,
								'no_reff'      => $row->no_surat,
								'debet'        => $row->total_harga,
								'kredit'       => 0,
								'no_request'   => $row->no_po,
								'jenis_jurnal' => $jenis_jurnal,
								'nocust'       => $kode_supplier,
								'stspos'       => '1'
							);
							$coaunbill = $rec->no_perkiraan;
							$totalunbill += $row->total_harga;
						}
					}
					if ($rec->parameter_no == "2") {
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'JV',
							'no_perkiraan' => $rec->no_perkiraan,
							'keterangan' => 'Receive Invoice Incoming ' . $post['nomor_po'] . ', FP:' . $post['nomor_faktur_pajak'] . ', Sup:' . $nama,
							'no_reff' => $post['nomor_invoice'],
							'debet' => $nilai_ppn,
							'kredit' => 0,
							'no_request' => $post['nomor_po'],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $kode_supplier,
							'stspos' => '1'
						);
					}
					if ($rec->parameter_no == "3") {
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'JV',
							'no_perkiraan' => $rec->no_perkiraan,
							'keterangan' => 'Receive Invoice Incoming ' . $post['nomor_po'] . ', FP:' . $post['nomor_faktur_pajak'] . ', Sup:' . $nama,
							'no_reff' => $post['nomor_invoice'],
							'debet' => 0,
							'kredit' => $totalunbill + $nilai_ppn + $biaya_kirim_inc_idr,
							'no_request' => $post['nomor_po'],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $kode_supplier,
							'stspos' => '1'
						);
						$totalap = $totalunbill + $nilai_ppn + $biaya_kirim_inc_idr;
						$coaap = $rec->no_perkiraan;
					}

					// //gadipake 
					// if ($rec->parameter_no == "4") {
					// 	$det_Jurnaltes1[] = array(
					// 		'nomor' => $nomor_jurnal,
					// 		'tanggal' => $payment_date,
					// 		'tipe' => 'JV',
					// 		'no_perkiraan' => $rec->no_perkiraan,
					// 		'keterangan' => 'PO ' . $post['nomor_po'] . ', FP:' . $post['nomor_faktur_pajak'] . ', Sup:' . $nama,
					// 		'no_reff' => $post['nomor_invoice'],
					// 		'debet' => 0,
					// 		'kredit' => $umidr,
					// 		'no_request' => $post['nomor_po'],
					// 		'jenis_jurnal' => $jenis_jurnal,
					// 		'nocust' => $kode_supplier,
					// 		'stspos' => '1'
					// 	);
					// }
					// if ($rec->parameter_no == "5") {
					// 	$det_Jurnaltes1[] = array(
					// 		'nomor' => $nomor_jurnal,
					// 		'tanggal' => $payment_date,
					// 		'tipe' => 'JV',
					// 		'no_perkiraan' => $rec->no_perkiraan,
					// 		'keterangan' => 'PO ' . $post['nomor_po'] . ', FP:' . $post['nomor_faktur_pajak'] . ', Sup:' . $nama,
					// 		'no_reff' => $post['nomor_invoice'],
					// 		'debet' => $selisihdebet,
					// 		'kredit' => $selisihkredit,
					// 		'no_request' => $post['nomor_po'],
					// 		'jenis_jurnal' => $jenis_jurnal,
					// 		'nocust' => $kode_supplier,
					// 		'stspos' => '1'
					// 	);
					// }
				}

				// Debet biaya kirim PO Non Product (proporsional qty incoming, tanpa PPN).
				// Kreditnya sudah ikut di baris hutang (parameter 3).
				if ($biaya_kirim_inc_idr > 0) {
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'JV',
						'no_perkiraan' => self::COA_BIAYA_KIRIM,
						'keterangan' => 'Biaya Kirim Incoming ' . $post['nomor_po'] . ', FP:' . $post['nomor_faktur_pajak'] . ', Sup:' . $nama,
						'no_reff' => $post['nomor_invoice'],
						'debet' => $biaya_kirim_inc_idr,
						'kredit' => 0,
						'no_request' => $post['nomor_po'],
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $kode_supplier,
						'stspos' => '1'
					);
				}
			}
		}
		$insert_jurnaltras = $this->db->insert_batch('jurnaltras', $det_Jurnaltes1);
		if (!$insert_jurnaltras) {
			print_r($this->db->error($insert_jurnaltras));
			exit;
		}

		//auto jurnal

		// $tanggal (invoice_date) dipakai kartu hutang; $tanggal_jv dipakai jurnal GL
		$tanggal = $post['invoice_date'];
		$tanggal_jv = $tgl_jurnal;
		$Bln	= substr($tanggal_jv, 5, 2);
		$Thn	= substr($tanggal_jv, 0, 4);
		$total	= 0;
		$sum_debet  = 0.0;
		$sum_kredit = 0.0;
		$Nomor_JV = $this->Jurnal_model->get_Nomor_Jurnal_Sales('101', $tanggal_jv);
		foreach ($det_Jurnaltes1 as $vals) {
			$datadetail = array(
				'tipe'			=> 'JV',
				'nomor'			=> $Nomor_JV,
				'tanggal'		=> $tanggal_jv,
				'no_perkiraan'	=> $vals['no_perkiraan'],
				'keterangan'	=> $vals['keterangan'],
				'no_reff'		=> $vals['no_reff'],
				'debet'			=> $vals['debet'],
				'kredit'		=> $vals['kredit'],
				'created_by'   	=> $this->auth->user_id(),
				'created_on'   	=> date('Y-m-d H:i:s')
			);
			$total = ($total + $vals['debet']);
			$insert_jurnal = $this->db->insert(DBACC . '.jurnal', $datadetail);
			if (!$insert_jurnal) {
				print_r($this->db->error($insert_jurnal));
				exit;
			}

			// Akumulasi nilai yang sebenarnya tersimpan (kolom debet/kredit = bigint,
			// sehingga dibulatkan). Replikasi pembulatan DB untuk hitung selisih.
			$sum_debet  += round((float) $vals['debet']);
			$sum_kredit += round((float) $vals['kredit']);
		}

		// ===== JURNAL PEMBULATAN (balancing entry) =====
		// Selisih muncul karena tiap COA/PO dibulatkan sendiri-sendiri ke bigint,
		// sehingga round(a)+round(b) bisa != round(a+b). Tambahkan 1 baris
		// COA Biaya Pembulatan (7201-01-06) agar total debet = total kredit.
		$selisih = (int) round($sum_debet - $sum_kredit);

		if ($selisih !== 0) {
			$abs = abs($selisih);

			if ($selisih > 0) {
				// Debet lebih besar -> kekurangan di sisi kredit -> baris masuk KREDIT
				$debet_pb  = 0;
				$kredit_pb = $abs;
			} else {
				// Kredit lebih besar -> kekurangan di sisi debet -> baris masuk DEBET
				$debet_pb  = $abs;
				$kredit_pb = 0;
			}

			$insert_pembulatan = $this->db->insert(DBACC . '.jurnal', array(
				'tipe'         => 'JV',
				'nomor'        => $Nomor_JV,
				'tanggal'      => $tanggal_jv,
				'no_perkiraan' => '7201-01-06', // Biaya Pembulatan
				'keterangan'   => 'Biaya Pembulatan Receive Invoice ' . $no_invoice,
				'no_reff'      => $post['nomor_invoice'],
				'debet'        => $debet_pb,
				'kredit'       => $kredit_pb,
				'created_by'   => $this->auth->user_id(),
				'created_on'   => date('Y-m-d H:i:s')
			));
			if (!$insert_pembulatan) {
				print_r($this->db->error($insert_pembulatan));
				exit;
			}
		}
		$keterangan		= 'Receive Invoice ' . $no_invoice;
		$dataJVhead = array(
			'nomor' 	    	=> $Nomor_JV,
			'tgl'	         	=> $tanggal_jv,
			'jml'	            => $total,
			'bulan'	            => $Bln,
			'tahun'	            => $Thn,
			'kdcab'				=> '101',
			'jenis'			    => 'JV',
			'keterangan'		=> $keterangan,
			'user_id'			=> $this->auth->user_id(),
			'ho_valid'			=> '',
		);
		$insert_javh = $this->db->insert(DBACC . '.javh', $dataJVhead);
		if (!$insert_javh) {
			print_r($this->db->error($insert_javh));
			exit;
		}

		//KARTU HUTANG
		//A.UNBILL PO
		foreach ($data_incoming as $row) {
			if ($row->total_harga <= 0) continue;
			$dataunbill = array(
				'tipe'       	 => 'JV',
				'nomor'       	 => $Nomor_JV,
				'tanggal'        => $tanggal,
				'no_perkiraan'   => $coaunbill,
				'keterangan'     => 'Unbil PO ' . $row->no_surat . '; ' . $keterangan . ' dari Incoming ' . $kode_trans,
				'no_reff'     	 => $row->no_surat,
				'debet'          => round($row->total_harga), // sama dengan debet jurnal unbill (dibulatkan)
				'kredit'      	 => 0,
				'id_supplier'    => $kode_supplier,
				'nama_supplier'  => $nama,
				'no_request'     => $post['nomor_invoice'],
			);
			$insert_kartu_hutang = $this->db->insert('tr_kartu_hutang', $dataunbill);
			if (!$insert_kartu_hutang) {
				print_r($this->db->error($insert_kartu_hutang));
				exit;
			}
		}
		//B. TOTAL HUTANG
		$datahutang = array(
			'tipe'       	 => 'JV',
			'nomor'       	 => $Nomor_JV,
			'tanggal'        => $tanggal,
			'no_perkiraan'   => $coaap,
			'keterangan'     => $keterangan,
			'no_reff'     	 => $kode_trans,
			'debet'          => 0,
			'kredit'      	 => round($totalap), // sama dengan kredit jurnal hutang (dibulatkan)
			'id_supplier'    => $kode_supplier,
			'nama_supplier'  => $nama,
			'no_request'     => $post['nomor_invoice'],
		);
		$insert_kartu_hutang = $this->db->insert('tr_kartu_hutang', $datahutang);
		if (!$insert_kartu_hutang) {
			print_r($this->db->error($insert_kartu_hutang));
			exit;
		}
		//end auto jurnal

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
			$valid = 0;
		} else {
			$this->db->trans_commit();
			$valid = 1;
		}

		echo json_encode([
			'status' => $valid
		]);
	}

	public function search_inc()
	{
		$kode_supplier = $this->input->post('kode_supplier');

		$get_supplier = $this->db->get_where('new_supplier', ['kode_supplier' => $kode_supplier])->row();

		$this->db->select('a.*');
		$this->db->from('tr_invoice_po a');
		$this->db->like('a.no_po', 'TR');
		$get_list_inc = $this->db->get()->result_array();

		$hasil = '
			<table class="table table-bordered table_req_pay_inc">
            <thead class="bg-blue">
                <tr>
                    <th class="text-center">No.</th>
                    <th class="text-center">No. Invoice</th>
                    <th class="text-center">Tanggal Invoice</th>
                    <th class="text-center">Supplier</th>
                    <th class="text-center">Nilai Retur</th>
                    <th class="text-center">Status</th>
					<th class="text-center">Action</th>
                </tr>
            </thead>
            <tbody>
			';

		$no_po = [];
		foreach ($get_list_inc as $item) {
			$get_no_po = $this->db->query("SELECT a.no_surat FROM tr_purchase_order a WHERE a.no_po IN ('" . str_replace(",", "','", $item['no_ipp']) . "')")->result();
			if (!empty($get_no_po)) {
				$list_no_po = [];
				foreach ($get_no_po as $item_no_po) {
					$list_no_po[] = $item_no_po->no_surat;
				}

				if (!empty($list_no_po)) {
					$list_no_po = implode(', ', $list_no_po);

					$no_po[$item['kode_trans']] = $list_no_po;
				} else {
					$no_po[$item['kode_trans']] = '';
				}
			} else {
				$no_po[$item['kode_trans']] = '';
			}
		}

		$total_invoice = [];
		foreach ($get_list_inc as $item) {
			$get_total_invoice = $this->db->select('total_invoice')->get_where('tr_invoice_po', ['no_po' => $item['kode_trans']])->row();
			if (!empty($get_total_invoice)) {
				$total_invoice[$item['kode_trans']] = $get_total_invoice->total_invoice;
			} else {
				$total_invoice[$item['kode_trans']] = 0;
			}
		}

		$no = 1;
		foreach ($get_list_inc as $item) {

			$exp_no_po = explode(',', $item['no_po']);

			$nm_supplier = [];

			$no_ipp = [];
			$this->db->select('a.no_ipp');
			$this->db->from('tr_incoming_check a');
			$this->db->where_in('a.kode_trans', $exp_no_po);
			$get_no_ipp = $this->db->get()->result();
			foreach ($get_no_ipp as $item_ipp) {
				$no_ipp[] = $item_ipp->no_ipp;
			}

			$this->db->select('a.no_ipp');
			$this->db->from('warehouse_adjustment a');
			$this->db->where_in('a.kode_trans', $exp_no_po);
			$get_no_ipp_ware = $this->db->get()->result();
			foreach ($get_no_ipp_ware as $item_ipp_ware) {
				$no_ipp[] = $item_ipp_ware->no_ipp;
			}
			if (count($no_ipp) > 0) {
				$no_ipp = implode(',', $no_ipp);
			} else {
				$no_ipp = '';
			}

			$this->db->select('b.nama as nm_supplier');
			$this->db->from('tr_purchase_order a');
			$this->db->join('new_supplier b', 'b.kode_supplier = a.id_suplier', 'left');
			$this->db->where_in('a.no_po', explode(',', $no_ipp));
			$this->db->group_by('b.nama');
			$get_nm_supplier = $this->db->get()->result();
			foreach ($get_nm_supplier as $item_nm_supplier) {
				$nm_supplier[] = $item_nm_supplier->nm_supplier;
			}

			// Fallback: supplier dari PO Non Product
			if (count($nm_supplier) < 1 && $no_ipp !== '') {
				$this->db->select('b.nama as nm_supplier');
				$this->db->from('tr_purchase_order_non_product a');
				$this->db->join('new_supplier b', 'b.kode_supplier = a.id_suplier', 'left');
				$this->db->where_in('a.no_po', explode(',', str_replace(' ', '', $no_ipp)));
				$this->db->group_by('b.nama');
				foreach ($this->db->get()->result() as $item_nm_supplier_np) {
					$nm_supplier[] = $item_nm_supplier_np->nm_supplier;
				}
			}

			if (count($nm_supplier) > 0) {
				$nm_supplier = implode(', ', $nm_supplier);
			} else {
				$nm_supplier = '';
			}

			$status = '<div class="badge bg-yellow">Waiting</div>';
			// if($id_rec_invoice !== ''){
			$get_invoice_payment = $this->db->get_where('payment_approve', ['no_doc' => $item['id'], 'status' => 2])->result();
			if (count($get_invoice_payment) > 0) {
				$complete = 1;
				$status = '<div class="badge bg-green">Complete</div>';
			}
			// }

			$view = '<button type="button" class="btn btn-sm btn-info view_inc" data-id="' . $item['id'] . '"><i class="fa fa-eye"></i></button>';
			if ($kode_supplier !== '') {
				if (strpos($nm_supplier, $get_supplier->nama) !== false) {
					$hasil .= '<tr>';
					$hasil .= '<td style="text-align: center;">' . $no . '</td>';
					$hasil .= '<td style="text-align: center;">' . $item['id'] . '</td>';
					$hasil .= '<td style="text-align: center;">' . date('d F Y', strtotime($item['invoice_date'])) . '</td>';
					$hasil .= '<td>' . $nm_supplier . '</td>';
					$hasil .= '<td style="text-align: right;">' . number_format((isset($item['nilai_retur']) ? $item['nilai_retur'] : 0), 2) . '</td>';
					$hasil .= '<td style="text-align: center;">' . $status . '</td>';
					$hasil .= '<td style="text-align: center;">' . $view . '</td>';
					$hasil .= '</tr>';
					$no++;
				}
			} else {
				$hasil .= '<tr>';
				$hasil .= '<td style="text-align: center;">' . $no . '</td>';
				$hasil .= '<td style="text-align: center;">' . $item['id'] . '</td>';
				$hasil .= '<td style="text-align: center;">' . date('d F Y', strtotime($item['invoice_date'])) . '</td>';
				$hasil .= '<td>' . $nm_supplier . '</td>';
				$hasil .= '<td style="text-align: right;">' . number_format((isset($item['nilai_retur']) ? $item['nilai_retur'] : 0), 2) . '</td>';
				$hasil .= '<td style="text-align: center;">' . $status . '</td>';
				$hasil .= '<td style="text-align: center;">' . $view . '</td>';
				$hasil .= '</tr>';
				$no++;
			}
		}
		$hasil .= '
            </tbody>
        </table>
		';

		echo $hasil;
	}

	public function search_dp()
	{
		$kode_supplier = $this->input->post('kode_supplier');

		$get_list_po = $this->get_list_top_po(76, $kode_supplier);

		$hasil = '
			<table class="table table-bordered table_req_pay_dp">
            <thead class="bg-green">
                <tr>
					<th class="text-center">No</th>
					<th class="text-center">No. PO</th>
					<th class="text-center">No. Purchase Invoice</th>
					<th class="text-center">No. Invoice</th>
					<th class="text-center">Nama Supplier</th>
					<th class="text-center">Tanggal PO</th>
					<th class="text-center">Keterangan</th>
					<th class="text-center">Created By</th>
					<th class="text-center">Status</th>
					<th class="text-center">Action</th>
				</tr>
            </thead>
            <tbody>
			';

		// $no_po = [];
		// foreach ($get_list_po as $item) {
		// 	$get_no_po = $this->db->query("SELECT a.no_surat FROM tr_purchase_order a WHERE a.no_po IN ('" . str_replace(",", "','", $item['no_ipp']) . "')")->result();
		// 	if (!empty($get_no_po)) {
		// 		$list_no_po = [];
		// 		foreach ($get_no_po as $item_no_po) {
		// 			$list_no_po[] = $item_no_po->no_surat;
		// 		}

		// 		if (!empty($list_no_po)) {
		// 			$list_no_po = implode(', ', $list_no_po);

		// 			$no_po[$item['kode_trans']] = $list_no_po;
		// 		} else {
		// 			$no_po[$item['kode_trans']] = '';
		// 		}
		// 	} else {
		// 		$no_po[$item['kode_trans']] = '';
		// 	}
		// }

		// $total_invoice = [];
		// foreach ($get_list_po as $item) {
		// 	$get_total_invoice = $this->db->select('total_invoice')->get_where('tr_invoice_po', ['no_po' => $item['kode_trans']])->row();
		// 	if (!empty($get_total_invoice)) {
		// 		$total_invoice[$item['kode_trans']] = $get_total_invoice->total_invoice;
		// 	} else {
		// 		$total_invoice[$item['kode_trans']] = 0;
		// 	}
		// }

		$no = 1;
		foreach ($get_list_po as $item) {

			$sts = '<div class="badge bg-blue">Waiting</div>';
			$close = 0;
			if ($item['ttl_persen_dp'] == $item['progress']) {
				$sts = '<div class="badge bg-green">Complete</div>';
				$close = 1;
			} else {
				if ($item['ttl_persen_dp'] > 0 && $item['ttl_persen_dp'] < 100) {
					$sts = '<div class="badge bg-yellow">Partial</div>';
				}
			}

			$get_incoming = $this->db->get_where('tr_incoming_check', ['no_ipp' => $item['no_po']])->result();
			$arr_id_incoming = [];

			foreach ($get_incoming as $item_incoming) {
				$arr_id_incoming[] = $item_incoming->kode_trans;
			}

			if (!empty($arr_id_incoming)) {
				$this->db->select('count(a.no_po) as num_po');
				$this->db->from('tr_invoice_po a');
				$this->db->where_in('a.no_po', $arr_id_incoming);
				$num_invoice = $this->db->get()->row();

				if ($num_invoice->num_po > 0) {
					$sts = '<div class="badge bg-green">Complete</div>';
					$close = 1;
				}
			}



			$view_btn = '';
			$req_pay_btn = '<button type="button" class="btn btn-sm btn-primary req_app" style="margin-left: 0.5rem" title="Request Payment" data-no_po="' . $item['inv_key'] . '" data-id_top="' . $item['id_top'] . '" data-tipe="dp"><i class="fa fa-arrow-up"></i></button>';
			if ($close == 1) {
				$get_invoice = $this->db->select('id')->get_where('tr_invoice_po', ['no_po' => $item['inv_key'], 'id_top' => $item['id_top']])->row_array();

				$view_btn = '<button type="button" class="btn btn-sm btn-info view" data-id="' . $get_invoice['id'] . '" data-id_top="' . $get_invoice['id_top'] . '" data-tipe="dp" title="view"><i class="fa fa-eye"></i></button>';
				$req_pay_btn = '';
			}

			$list_dp_btn = '';
			// if($item['ttl_persen_dp'] > 0) {
			//     $list_dp_btn = '<button type="button" class="btn btn-sm btn-warning list_dp" data-no_po="'.$item['no_po'].'" style="margin-left: 0.5rem"><i class="fa fa-list"></i></button>';
			// }

			$no_purchase_invoice = [];
			$no_invoice = [];

			$get_invoice = $this->db->select('a.*')
				->from('tr_invoice_po a')
				->where('a.id_top', $item['id_top'])
				->like('a.no_po', $item['inv_key'])
				->get()
				->result();

			foreach ($get_invoice as $item_invoice) {
				$no_purchase_invoice[] = str_replace(',', '', $item_invoice->id);
				$no_invoice[] = str_replace(',', '', $item_invoice->invoice_no);
			}

			if (!empty($no_purchase_invoice)) {
				$no_purchase_invoice = implode(', ', $no_purchase_invoice);
			} else {
				$no_purchase_invoice = '';
			}

			if (!empty($no_invoice)) {
				$no_invoice = implode(', ', $no_invoice);
			} else {
				$no_invoice = '';
			}

			$hasil .= '<tr>';
			$hasil .= '<td class="text-center">' . $no . '</td>';
			$hasil .= '<td class="text-center">' . $item['no_surat'] . '</td>';
			$hasil .= '<td class="text-center">' . $no_purchase_invoice . '</td>';
			$hasil .= '<td class="text-center">' . $no_invoice . '</td>';
			$hasil .= '<td class="text-center">' . $item['nm_supplier'] . '</td>';
			$hasil .= '<td class="text-center">' . date('d F Y', strtotime($item['tanggal'])) . '</td>';
			$hasil .= '<td class="text-center">' . $item['keterangan_top'] . '</td>';
			$hasil .= '<td class="text-center">' . $item['nm_lengkap'] . '</td>';
			$hasil .= '<td class="text-center">' . $sts . '</td>';
			$hasil .= '<td style="text-align: center;">' . $view_btn . $req_pay_btn . $list_dp_btn . '</td>';
			$hasil .= '</tr>';

			$no++;
		}
		$hasil .= '
            </tbody>
        </table>
		';

		echo $hasil;
	}

	public function search_pro()
	{
		$kode_supplier = $this->input->post('kode_supplier');

		$get_list_po = $this->get_list_top_po(77, $kode_supplier);

		$hasil = '
			<table class="table table-bordered table_req_pay_pro">
            <thead class="bg-yellow">
                <tr>
					<th class="text-center">No</th>
					<th class="text-center">No. PO</th>
					<th class="text-center">No. Purchase Invoice</th>
					<th class="text-center">No. Invoice</th>
					<th class="text-center">Nama Supplier</th>
					<th class="text-center">Tanggal PO</th>
					<th class="text-center">Keterangan</th>
					<th class="text-center">Created By</th>
					<th class="text-center">Status</th>
					<th class="text-center">Action</th>
				</tr>
            </thead>
            <tbody>
			';

		// $no_po = [];
		// foreach ($get_list_po as $item) {
		// 	$get_no_po = $this->db->query("SELECT a.no_surat FROM tr_purchase_order a WHERE a.no_po IN ('" . str_replace(",", "','", $item['no_ipp']) . "')")->result();
		// 	if (!empty($get_no_po)) {
		// 		$list_no_po = [];
		// 		foreach ($get_no_po as $item_no_po) {
		// 			$list_no_po[] = $item_no_po->no_surat;
		// 		}

		// 		if (!empty($list_no_po)) {
		// 			$list_no_po = implode(', ', $list_no_po);

		// 			$no_po[$item['kode_trans']] = $list_no_po;
		// 		} else {
		// 			$no_po[$item['kode_trans']] = '';
		// 		}
		// 	} else {
		// 		$no_po[$item['kode_trans']] = '';
		// 	}
		// }

		// $total_invoice = [];
		// foreach ($get_list_po as $item) {
		// 	$get_total_invoice = $this->db->select('total_invoice')->get_where('tr_invoice_po', ['no_po' => $item['kode_trans']])->row();
		// 	if (!empty($get_total_invoice)) {
		// 		$total_invoice[$item['kode_trans']] = $get_total_invoice->total_invoice;
		// 	} else {
		// 		$total_invoice[$item['kode_trans']] = 0;
		// 	}
		// }

		$no = 1;
		foreach ($get_list_po as $item) {

			$sts = '<div class="badge bg-blue">Waiting</div>';
			$close = 0;
			if ($item['ttl_persen_dp'] == $item['progress']) {
				$sts = '<div class="badge bg-green">Complete</div>';
				$close = 1;
			} else {
				if ($item['ttl_persen_dp'] > 0 && $item['ttl_persen_dp'] < 100) {
					$sts = '<div class="badge bg-yellow">Partial</div>';
				}
			}

			$get_incoming = $this->db->get_where('tr_incoming_check', ['no_ipp' => $item['no_po']])->result();
			$arr_id_incoming = [];

			foreach ($get_incoming as $item_incoming) {
				$arr_id_incoming[] = $item_incoming->kode_trans;
			}

			if (!empty($arr_id_incoming)) {
				$this->db->select('count(a.no_po) as num_po');
				$this->db->from('tr_invoice_po a');
				$this->db->where_in('a.no_po', $arr_id_incoming);
				$num_invoice = $this->db->get()->row();

				if ($num_invoice->num_po > 0) {
					$sts = '<div class="badge bg-green">Complete</div>';
					$close = 1;
				}
			}



			$view_btn = '';
			$req_pay_btn = '<button type="button" class="btn btn-sm btn-primary req_app" style="margin-left: 0.5rem" title="Request Payment" data-no_po="' . $item['inv_key'] . '" data-id_top="' . $item['id_top'] . '" data-tipe="dp"><i class="fa fa-arrow-up"></i></button>';
			if ($close == 1) {
				$get_invoice = $this->db->select('id')->get_where('tr_invoice_po', ['no_po' => $item['inv_key'], 'id_top' => $item['id_top']])->row_array();

				$view_btn = '<button type="button" class="btn btn-sm btn-info view" data-id="' . $get_invoice['id'] . '" data-id_top="' . $get_invoice['id_top'] . '" data-tipe="dp" title="view"><i class="fa fa-eye"></i></button>';
				$req_pay_btn = '';
			}

			$list_dp_btn = '';
			// if($item['ttl_persen_dp'] > 0) {
			//     $list_dp_btn = '<button type="button" class="btn btn-sm btn-warning list_dp" data-no_po="'.$item['no_po'].'" style="margin-left: 0.5rem"><i class="fa fa-list"></i></button>';
			// }
			$no_purchase_invoice = [];
			$no_invoice = [];

			$get_invoice = $this->db->select('a.*')
				->from('tr_invoice_po a')
				->where('a.id_top', $item['id_top'])
				->like('a.no_po', $item['inv_key'])
				->get()
				->result();

			foreach ($get_invoice as $item_invoice) {
				$no_purchase_invoice[] = str_replace(',', '', $item_invoice->id);
				$no_invoice[] = str_replace(',', '', $item_invoice->invoice_no);
			}

			if (!empty($no_purchase_invoice)) {
				$no_purchase_invoice = implode(', ', $no_purchase_invoice);
			} else {
				$no_purchase_invoice = '';
			}

			if (!empty($no_invoice)) {
				$no_invoice = implode(', ', $no_invoice);
			} else {
				$no_invoice = '';
			}

			$hasil .= '<tr>';
			$hasil .= '<td class="text-center">' . $no . '</td>';
			$hasil .= '<td class="text-center">' . $item['no_surat'] . '</td>';
			$hasil .= '<td class="text-center">' . $no_purchase_invoice . '</td>';
			$hasil .= '<td class="text-center">' . $no_invoice . '</td>';
			$hasil .= '<td class="text-center">' . $item['nm_supplier'] . '</td>';
			$hasil .= '<td class="text-center">' . date('d F Y', strtotime($item['tanggal'])) . '</td>';
			$hasil .= '<td class="text-center">' . $item['keterangan_top'] . '</td>';
			$hasil .= '<td class="text-center">' . $item['nm_lengkap'] . '</td>';
			$hasil .= '<td class="text-center">' . $sts . '</td>';
			$hasil .= '<td style="text-align: center;">' . $view_btn . $req_pay_btn . $list_dp_btn . '</td>';
			$hasil .= '</tr>';

			$no++;
		}
		$hasil .= '
            </tbody>
        </table>
		';

		echo $hasil;
	}

	public function search_ret()
	{
		$kode_supplier = $this->input->post('kode_supplier');

		$get_list_po = $this->get_list_top_po(78, $kode_supplier);

		$hasil = '
			<table class="table table-bordered table_req_pay_ret">
            <thead class="bg-red">
                <tr>
					<th class="text-center">No</th>
					<th class="text-center">No. PO</th>
					<th class="text-center">No. Purchase Invoice</th>
					<th class="text-center">No. Invoice</th>
					<th class="text-center">Nama Supplier</th>
					<th class="text-center">Tanggal PO</th>
					<th class="text-center">Keterangan</th>
					<th class="text-center">Created By</th>
					<th class="text-center">Status</th>
					<th class="text-center">Action</th>
				</tr>
            </thead>
            <tbody>
			';

		// $no_po = [];
		// foreach ($get_list_po as $item) {
		// 	$get_no_po = $this->db->query("SELECT a.no_surat FROM tr_purchase_order a WHERE a.no_po IN ('" . str_replace(",", "','", $item['no_ipp']) . "')")->result();
		// 	if (!empty($get_no_po)) {
		// 		$list_no_po = [];
		// 		foreach ($get_no_po as $item_no_po) {
		// 			$list_no_po[] = $item_no_po->no_surat;
		// 		}

		// 		if (!empty($list_no_po)) {
		// 			$list_no_po = implode(', ', $list_no_po);

		// 			$no_po[$item['kode_trans']] = $list_no_po;
		// 		} else {
		// 			$no_po[$item['kode_trans']] = '';
		// 		}
		// 	} else {
		// 		$no_po[$item['kode_trans']] = '';
		// 	}
		// }

		// $total_invoice = [];
		// foreach ($get_list_po as $item) {
		// 	$get_total_invoice = $this->db->select('total_invoice')->get_where('tr_invoice_po', ['no_po' => $item['kode_trans']])->row();
		// 	if (!empty($get_total_invoice)) {
		// 		$total_invoice[$item['kode_trans']] = $get_total_invoice->total_invoice;
		// 	} else {
		// 		$total_invoice[$item['kode_trans']] = 0;
		// 	}
		// }

		$no = 1;
		foreach ($get_list_po as $item) {

			$sts = '<div class="badge bg-blue">Waiting</div>';
			$close = 0;
			if ($item['ttl_persen_dp'] == $item['progress']) {
				$sts = '<div class="badge bg-green">Complete</div>';
				$close = 1;
			} else {
				if ($item['ttl_persen_dp'] > 0 && $item['ttl_persen_dp'] < 100) {
					$sts = '<div class="badge bg-yellow">Partial</div>';
				}
			}

			$get_incoming = $this->db->get_where('tr_incoming_check', ['no_ipp' => $item['no_po']])->result();
			$arr_id_incoming = [];

			foreach ($get_incoming as $item_incoming) {
				$arr_id_incoming[] = $item_incoming->kode_trans;
			}

			if (!empty($arr_id_incoming)) {
				$this->db->select('count(a.no_po) as num_po');
				$this->db->from('tr_invoice_po a');
				$this->db->where_in('a.no_po', $arr_id_incoming);
				$num_invoice = $this->db->get()->row();

				if ($num_invoice->num_po > 0) {
					$sts = '<div class="badge bg-green">Complete</div>';
					$close = 1;
				}
			}



			$view_btn = '';
			$req_pay_btn = '<button type="button" class="btn btn-sm btn-primary req_app" style="margin-left: 0.5rem" title="Request Payment" data-no_po="' . $item['inv_key'] . '" data-id_top="' . $item['id_top'] . '" data-tipe="dp"><i class="fa fa-arrow-up"></i></button>';
			if ($close == 1) {
				$get_invoice = $this->db->select('id')->get_where('tr_invoice_po', ['no_po' => $item['inv_key'], 'id_top' => $item['id_top']])->row_array();

				$view_btn = '<button type="button" class="btn btn-sm btn-info view" data-id="' . $get_invoice['id'] . '" data-id_top="' . $get_invoice['id_top'] . '" data-tipe="dp" title="view"><i class="fa fa-eye"></i></button>';
				$req_pay_btn = '';
			}

			$list_dp_btn = '';
			// if($item['ttl_persen_dp'] > 0) {
			//     $list_dp_btn = '<button type="button" class="btn btn-sm btn-warning list_dp" data-no_po="'.$item['no_po'].'" style="margin-left: 0.5rem"><i class="fa fa-list"></i></button>';
			// }
			$no_purchase_invoice = [];
			$no_invoice = [];

			$get_invoice = $this->db->select('a.*')
				->from('tr_invoice_po a')
				->where('a.id_top', $item['id_top'])
				->like('a.no_po', $item['inv_key'])
				->get()
				->result();

			foreach ($get_invoice as $item_invoice) {
				$no_purchase_invoice[] = str_replace(',', '', $item_invoice->id);
				$no_invoice[] = str_replace(',', '', $item_invoice->invoice_no);
			}

			if (!empty($no_purchase_invoice)) {
				$no_purchase_invoice = implode(', ', $no_purchase_invoice);
			} else {
				$no_purchase_invoice = '';
			}

			if (!empty($no_invoice)) {
				$no_invoice = implode(', ', $no_invoice);
			} else {
				$no_invoice = '';
			}

			$hasil .= '<tr>';
			$hasil .= '<td class="text-center">' . $no . '</td>';
			$hasil .= '<td class="text-center">' . $item['no_surat'] . '</td>';
			$hasil .= '<td class="text-center">' . $no_purchase_invoice . '</td>';
			$hasil .= '<td class="text-center">' . $no_invoice . '</td>';
			$hasil .= '<td class="text-center">' . $item['nm_supplier'] . '</td>';
			$hasil .= '<td class="text-center">' . date('d F Y', strtotime($item['tanggal'])) . '</td>';
			$hasil .= '<td class="text-center">' . $item['keterangan_top'] . '</td>';
			$hasil .= '<td class="text-center">' . $item['nm_lengkap'] . '</td>';
			$hasil .= '<td class="text-center">' . $sts . '</td>';
			$hasil .= '<td style="text-align: center;">' . $view_btn . $req_pay_btn . $list_dp_btn . '</td>';
			$hasil .= '</tr>';

			$no++;
		}
		$hasil .= '
            </tbody>
        </table>
		';

		echo $hasil;
	}

	public function check_list_inc()
	{
		$get_list_inc = $this->db->query('
				SELECT
					a.kode_trans as kode_trans,
					a.no_ipp as no_ipp,
					a.inc_inv_create as inc_inv_create,
					a.tanggal as tanggal,
					"incoming product" as tipe_incoming
				FROM
					tr_incoming_check a
				WHERE
					a.checked = "Y"
					AND a.inc_inv_create IS NULL

				UNION ALL

				SELECT 
					a.kode_trans as kode_trans,
					a.no_ipp as no_ipp,
					a.inc_inv_create as inc_inv_create,
					a.tanggal as tanggal,
					a.category as tipe_incoming
				FROM
					warehouse_adjustment a
				WHERE
					a.category = "incoming stok" OR a.category = "incoming non rutin" OR a.category = "incoming asset"

				ORDER BY tanggal DESC
			')->result_array();

		$no_po = [];
		foreach ($get_list_inc as $item) {
			$get_no_po = $this->db->query("SELECT a.no_surat FROM tr_purchase_order a WHERE a.no_po IN ('" . str_replace(",", "','", $item['no_ipp']) . "') OR a.no_surat IN ('" . str_replace(",", "','", $item['no_ipp']) . "')")->result();
			if (!empty($get_no_po)) {
				$list_no_po = [];
				foreach ($get_no_po as $item_no_po) {
					$list_no_po[] = $item_no_po->no_surat;
				}

				if (!empty($list_no_po)) {
					$list_no_po = implode(', ', $list_no_po);

					$no_po[$item['kode_trans']] = $list_no_po;
				} else {
					$no_po[$item['kode_trans']] = '';
				}
			} else {
				$no_po[$item['kode_trans']] = '';
			}
		}

		$total_invoice = [];
		foreach ($get_list_inc as $item) {
			$get_total_invoice = $this->db->select('total_invoice')->get_where('tr_invoice_po', ['no_po' => $item['kode_trans']])->row();
			if (!empty($get_total_invoice)) {
				$total_invoice[$item['kode_trans']] = $get_total_invoice->total_invoice;
			} else {
				if ($item['tipe_incoming'] == 'incoming non rutin') {
					$this->db->select('SUM(a.total_harga) as ttl_harga');
					$this->db->from('tr_pr_detail_kasbon a');
					$this->db->where('a.id_kasbon', $item['no_ipp']);
					$get_total = $this->db->get()->row();

					$total_invoice[$item['kode_trans']] = $get_total->ttl_harga;
				} else if ($item['tipe_incoming'] == 'incoming asset') {
					$this->db->select('SUM(a.harga_total) as ttl_harga');
					$this->db->from('dt_trans_po a');
					$this->db->join('tr_purchase_order b', 'b.no_po = a.no_po');
					$this->db->where('b.no_surat', $item['no_ipp']);
					$get_total = $this->db->get()->row();

					$total_invoice[$item['kode_trans']] = $get_total->ttl_harga;
				} else {
					$total_invoice[$item['kode_trans']] = 0;
				}
			}
		}

		// Incoming dari PO Non Product: nomor PO, total, dan supplier diambil dari tabel PO non product
		$np_total = [];
		$np_supplier = [];
		foreach ($get_list_inc as $item) {
			if ($item['tipe_incoming'] !== 'incoming stok' && $item['tipe_incoming'] !== 'incoming non rutin') {
				continue;
			}

			$get_np = $this->db->query("
				SELECT b.no_surat, s.nama as nm_supplier, SUM(m.qty_oke * d.hargasatuan) as ttl_harga
				FROM (" . $this->np_incoming_map_sql($this->db->escape($item['kode_trans'])) . ") m
				JOIN dt_trans_po_non_product d ON d.id = m.dt_id
				JOIN tr_purchase_order_non_product b ON b.no_po = d.no_po
				LEFT JOIN new_supplier s ON s.kode_supplier = b.id_suplier
				GROUP BY b.no_surat, s.nama
			")->result();

			if (!empty($get_np)) {
				$list_no_po_np = [];
				$list_supplier_np = [];
				$ttl_np = 0;
				foreach ($get_np as $row_np) {
					$list_no_po_np[] = $row_np->no_surat;
					if (!empty($row_np->nm_supplier)) {
						$list_supplier_np[] = $row_np->nm_supplier;
					}
					$ttl_np += $row_np->ttl_harga;
				}
				$no_po[$item['kode_trans']] = implode(', ', array_unique($list_no_po_np));
				$total_invoice[$item['kode_trans']] = $ttl_np;
				$np_total[$item['kode_trans']] = $ttl_np;
				$np_supplier[$item['kode_trans']] = implode(', ', array_unique($list_supplier_np));
			}
		}

		$get_supplier = $this->db->get('new_supplier')->result();

		$this->template->set('np_total', $np_total);
		$this->template->set('np_supplier', $np_supplier);
		$this->template->set('list_inc', $get_list_inc);
		$this->template->set('no_po', $no_po);
		$this->template->set('total_invoice', $total_invoice);
		$this->template->set('list_supplier', $get_supplier);
		$this->template->render('check_list_inc');
	}

	public function check_invoice()
	{
		$kode_trans = $this->input->post('kode_trans');
		$tipe_incoming = $this->input->post('tipe_incoming');
		$tipe = $this->input->post('tipe');

		$this->db->trans_start();
		if ($tipe == 1) {
			$checked_invoice = $this->db->get_where('tr_check_invoice', ['kode_trans' => $kode_trans, 'id_user' => $this->auth->user_id()])->result();
			if (count($checked_invoice) < 1) {
				$insert_check_invoice = $this->db->insert('tr_check_invoice', [
					'kode_trans' => $kode_trans,
					'id_user' => $this->auth->user_id()
				]);
				if (!$insert_check_invoice) {
					print_r($this->db->error($insert_check_invoice));
					exit;
				}
			}
		} else {
			$this->db->delete('tr_check_invoice', ['kode_trans' => $kode_trans, 'id_user' => $this->auth->user_id()]);
		}

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
			$valid = 0;
		} else {
			$this->db->trans_commit();
			$valid = 1;
		}

		echo json_encode([
			'status' => $valid
		]);
	}

	public function clear_checked_invoice()
	{
		$this->db->trans_start();

		$this->db->delete('tr_check_invoice', ['id_user' => $this->auth->user_id()]);
		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
			$valid = 0;
		} else {
			$this->db->trans_commit();
			$valid = 1;
		}

		echo json_encode([
			'status' => $valid
		]);
	}

	public function checkCheckedInv()
	{
		$get_checked_invoice = $this->db->get_where('tr_check_invoice', ['id_user' => $this->auth->user_id()])->result();

		echo count($get_checked_invoice);
	}

	/**
	 * Subquery pemetaan detail incoming -> baris dt_trans_po_non_product.
	 * Kolom hasil: kode_trans, qty_oke, dt_id (id dt_trans_po_non_product).
	 *
	 * - incoming stok     : warehouse_adjustment_detail.no_ipp = dt_trans_po_non_product.id
	 *                       dan no_po baris tersebut ada di warehouse_adjustment.no_ipp
	 * - incoming non rutin: warehouse_adjustment_detail.id_po_detail = dt_trans_po_non_product.id
	 *                       dan warehouse_adjustment_detail.no_ipp = no_surat PO non product
	 *
	 * @param string $in_list daftar kode_trans yang sudah di-escape, contoh: 'TRS1','TRS2'
	 */
	private function np_incoming_map_sql($in_list)
	{
		return "
			SELECT a.kode_trans, a.qty_oke, d.id AS dt_id
			FROM warehouse_adjustment_detail a
			JOIN warehouse_adjustment c ON c.kode_trans = a.kode_trans
			JOIN dt_trans_po_non_product d ON (
				(c.category = 'incoming stok' AND d.id = a.no_ipp AND FIND_IN_SET(d.no_po, REPLACE(c.no_ipp, ' ', '')))
				OR
				(c.category = 'incoming non rutin' AND d.id = a.id_po_detail
					AND d.no_po IN (SELECT p.no_po FROM tr_purchase_order_non_product p WHERE p.no_surat = a.no_ipp))
			)
			WHERE a.kode_trans IN ($in_list)
		";
	}

	public function rec_invoice_btn()
	{
		$userId = $this->auth->user_id();

		// 1. Ambil invoice yang dicek
		$get_checked_invoice = $this->db->select('kode_trans')
			->get_where('tr_check_invoice', ['id_user' => $userId])
			->result();

		$no_incoming = array_column($get_checked_invoice, 'kode_trans');
		$incoming_no = !empty($no_incoming) ? implode(', ', $no_incoming) : '';

		if (empty($no_incoming)) {
			// Handle jika data kosong agar query tidak error
			echo "No data selected";
			die();
		}

		// Helper untuk string IN clause (untuk query manual)
		$in_clause = "'" . implode("','", array_map([$this->db, 'escape_str'], $no_incoming)) . "'";

		// Pisahkan incoming yang berasal dari PO Non Product.
		// Ciri: category 'incoming stok', warehouse_adjustment_detail.no_ipp = id dt_trans_po_non_product,
		// dan no_po detail tersebut ada di header warehouse_adjustment.no_ipp.
		$np_kode = [];
		$res_np = $this->db->query("SELECT DISTINCT m.kode_trans FROM (" . $this->np_incoming_map_sql($in_clause) . ") m")->result();
		foreach ($res_np as $item_np) {
			$np_kode[] = $item_np->kode_trans;
		}
		$mat_kode = array_values(array_diff($no_incoming, $np_kode));

		// $in_np  : incoming PO non product
		// $in_clause : incoming selain PO non product (logika lama tidak berubah)
		$in_np = !empty($np_kode) ? "'" . implode("','", array_map([$this->db, 'escape_str'], $np_kode)) . "'" : "''";
		$in_clause = !empty($mat_kode) ? "'" . implode("','", array_map([$this->db, 'escape_str'], $mat_kode)) . "'" : "''";

		// Incoming PO Non Product yang SUDAH dijurnal saat Incoming Departemen (Dr biaya / Cr Uang Muka / Cr Unbill):
		// tagihan = Unbill (sudah bersih diskon & DP) + PPN atas Unbill, tanpa potong DP lagi.
		// Incoming lama tanpa jurnal incoming ($in_np_legacy) tetap memakai perhitungan lama.
		$this->load->library('Np_incoming_jurnal');
		$unbill_np = $this->np_incoming_jurnal->get_unbill($np_kode);
		$np_kode_legacy = array_values(array_diff($np_kode, $unbill_np['kode']));
		$in_np_legacy = !empty($np_kode_legacy) ? "'" . implode("','", array_map([$this->db, 'escape_str'], $np_kode_legacy)) . "'" : "''";

		$unbill_np_total = 0;
		$ppn_np = 0;
		foreach ($unbill_np['per_po'] as $item_unbill) {
			$unbill_np_total += $item_unbill['unbill'];
			$ppn_np += round($item_unbill['unbill'] * $item_unbill['ppn_persen'] / 100, 2);
		}

		// 2. Ambil data PO, PPN, dan Kurs
		$arr_no_po = [];
		$ppn_asli = 0;
		$uang_muka_idr = 0;
		$kurs_terima_barang = 1;

		$query_po = "
        SELECT b.no_surat, b.total_ppn, b.uang_muka, b.uang_muka_idr, b.kurs_terima_barang, b.matauang
        FROM dt_trans_po a
        JOIN tr_purchase_order b ON b.no_po = a.no_po
        WHERE a.id IN (SELECT aa.id_po_detail FROM tr_incoming_check_detail aa WHERE aa.kode_trans IN ($in_clause))
        GROUP BY b.no_surat
        UNION ALL
        SELECT b.no_surat, b.total_ppn, b.uang_muka, b.uang_muka_idr, b.kurs_terima_barang, b.matauang
        FROM dt_trans_po a
        JOIN tr_purchase_order b ON b.no_po = a.no_po
        WHERE a.id IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ($in_clause))
        GROUP BY b.no_surat
        UNION ALL
        SELECT a.no_pr as no_surat, 0 as total_ppn, b.uang_muka, b.uang_muka_idr, b.kurs_terima_barang, 'IDR' as matauang
        FROM rutin_non_planning_detail a
        JOIN rutin_non_planning_header b ON b.no_pengajuan = a.no_pengajuan
        WHERE a.id IN (SELECT aa.id_po_detail FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ($in_clause))
        GROUP BY a.no_pr
        UNION ALL
        SELECT b.no_surat, b.total_ppn, b.uang_muka, b.uang_muka_idr, b.kurs_terima_barang, b.matauang
        FROM dt_trans_po a
        JOIN tr_purchase_order b ON b.no_po = a.no_po
        WHERE b.no_surat IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ($in_clause)) AND b.tipe = 'pr asset'
        GROUP BY b.no_surat
    ";

		$get_no_po = $this->db->query($query_po)->result();

		foreach ($get_no_po as $item) {
			$arr_no_po[] = $item->no_surat;
			$ppn_asli += $item->total_ppn;
			$uang_muka_idr = $item->uang_muka_idr;
			$kurs_terima_barang = ($item->matauang == 'IDR') ? 1 : $item->kurs_terima_barang;
		}

		// 2b. Data PO Non Product (tidak punya uang muka / kurs terima barang, kurs mengikuti default 1)
		if ($in_np !== "''") {
			$get_no_po_np = $this->db->query("
				SELECT b.no_surat, b.total_ppn, b.uang_muka_idr
				FROM (" . $this->np_incoming_map_sql($in_np) . ") m
				JOIN dt_trans_po_non_product a ON a.id = m.dt_id
				JOIN tr_purchase_order_non_product b ON b.no_po = a.no_po
				GROUP BY b.no_po
			")->result();
			foreach ($get_no_po_np as $item) {
				$arr_no_po[] = $item->no_surat;
				$ppn_asli += $item->total_ppn;
			}
		}

		// DP (uang muka) PO Non Product hanya dipotong untuk incoming lama tanpa jurnal incoming.
		// Incoming yang sudah dijurnal sudah mengkredit Uang Muka, jadi tidak dipotong lagi.
		if ($in_np_legacy !== "''") {
			$get_um_np = $this->db->query("
				SELECT b.no_po, b.uang_muka_idr
				FROM (" . $this->np_incoming_map_sql($in_np_legacy) . ") m
				JOIN dt_trans_po_non_product a ON a.id = m.dt_id
				JOIN tr_purchase_order_non_product b ON b.no_po = a.no_po
				GROUP BY b.no_po
			")->result();
			foreach ($get_um_np as $item) {
				$uang_muka_idr += (float) $item->uang_muka_idr;
			}
		}

		// 3. Ambil Data Supplier
		$query_supplier = "
        SELECT c.nama, c.kode_supplier FROM dt_trans_po a 
        JOIN tr_purchase_order b ON b.no_po = a.no_po 
        LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
        WHERE a.id IN (SELECT aa.id_po_detail FROM tr_incoming_check_detail aa WHERE aa.kode_trans IN ($in_clause))
        GROUP BY c.nama
        UNION ALL
        SELECT c.nama, c.kode_supplier FROM dt_trans_po a 
        JOIN tr_purchase_order b ON b.no_po = a.no_po 
        LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
        WHERE a.id IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ($in_clause))
        GROUP BY c.nama
        UNION ALL
        SELECT c.nama, c.kode_supplier FROM dt_trans_po a 
        JOIN tr_purchase_order b ON b.no_po = a.no_po 
        LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
        WHERE b.no_surat IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ($in_clause))
        GROUP BY c.nama
    ";
		$res_supplier = $this->db->query($query_supplier)->result();
		if ($in_np !== "''") {
			$res_supplier_np = $this->db->query("
				SELECT c.nama, c.kode_supplier
				FROM (" . $this->np_incoming_map_sql($in_np) . ") m
				JOIN dt_trans_po_non_product a ON a.id = m.dt_id
				JOIN tr_purchase_order_non_product b ON b.no_po = a.no_po
				LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
				GROUP BY c.kode_supplier
			")->result();
			$res_supplier = array_merge($res_supplier, $res_supplier_np);
		}
		$nm_supplier = implode(', ', array_unique(array_column($res_supplier, 'nama')));
		$kode_supplier = implode(',', array_unique(array_column($res_supplier, 'kode_supplier')));

		// 4. Ambil Currency
		$query_curr = "
        SELECT b.matauang FROM dt_trans_po a JOIN tr_purchase_order b ON b.no_po = a.no_po 
        WHERE a.id IN (SELECT aa.id_po_detail FROM tr_incoming_check_detail aa WHERE aa.kode_trans IN ($in_clause))
        GROUP BY b.matauang
        UNION ALL
        SELECT b.matauang FROM dt_trans_po a JOIN tr_purchase_order b ON b.no_po = a.no_po 
        WHERE a.id IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ($in_clause))
        GROUP BY b.matauang
        UNION ALL
        SELECT b.matauang FROM dt_trans_po a JOIN tr_purchase_order b ON b.no_po = a.no_po 
        WHERE b.no_surat IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ($in_clause))
        GROUP BY b.matauang
    ";
		$res_curr = $this->db->query($query_curr)->result();
		if ($in_np !== "''") {
			$res_curr_np = $this->db->query("
				SELECT b.matauang
				FROM (" . $this->np_incoming_map_sql($in_np) . ") m
				JOIN dt_trans_po_non_product a ON a.id = m.dt_id
				JOIN tr_purchase_order_non_product b ON b.no_po = a.no_po
				GROUP BY b.matauang
			")->result();
			$res_curr = array_merge($res_curr, $res_curr_np);
		}
		$currency = implode(', ', array_filter(array_unique(array_column($res_curr, 'matauang'))));

		// 5. Hitung DP (Ditambahkan filter ID = 76 pada tr_top_po)
		$value_dp = 0;
		$query_dp = "
        SELECT c.nilai as nilai_dp 
        FROM dt_trans_po a 
        JOIN tr_purchase_order b ON b.no_po = a.no_po 
        LEFT JOIN tr_top_po c ON c.no_po = b.no_po
        WHERE a.id IN (SELECT aa.id_po_detail FROM tr_incoming_check_detail aa WHERE aa.kode_trans IN ($in_clause)) 
          AND c.id = 76 
        GROUP BY c.id

        UNION ALL

        SELECT c.nilai as nilai_dp 
        FROM dt_trans_po a 
        JOIN tr_purchase_order b ON b.no_po = a.no_po 
        LEFT JOIN tr_top_po c ON c.no_po = b.no_po
        WHERE a.id IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ($in_clause)) 
          AND c.id = 76 
        GROUP BY c.id

        UNION ALL

        SELECT c.nilai as nilai_dp 
        FROM dt_trans_po a 
        JOIN tr_purchase_order b ON b.no_po = a.no_po 
        LEFT JOIN tr_top_po c ON c.no_po = b.no_po
        WHERE b.no_surat IN (SELECT aa.no_ipp FROM warehouse_adjustment_detail aa WHERE aa.kode_trans IN ($in_clause)) 
          AND c.id = 76 
        GROUP BY c.id
    ";

		$res_dp = $this->db->query($query_dp)->result();
		foreach ($res_dp as $dp) {
			$value_dp += $dp->nilai_dp;
		}

		// 6. Hitung Total Invoice
		// Dihitung dari qty_oke * hargasatuan agar konsisten dengan Grand Total di detail view
		$total_invoice = 0;
		$query_ttl = "
        SELECT SUM(b.qty_oke * c.hargasatuan) as subtotal
        FROM tr_incoming_check_detail a
        JOIN tr_checked_incoming_detail b ON b.id_detail = a.id
        JOIN dt_trans_po c ON c.id = a.id_po_detail
        WHERE a.kode_trans IN ($in_clause)
        UNION ALL

        SELECT (a.qty_oke * b.hargasatuan) FROM warehouse_adjustment_detail a 
        JOIN dt_trans_po b ON b.id = a.no_ipp 
        LEFT JOIN warehouse_adjustment c ON c.kode_trans = a.kode_trans
        WHERE a.kode_trans IN ($in_clause) AND c.category = 'incoming stok'
        UNION ALL

        SELECT (a.qty_oke * b.harga) FROM warehouse_adjustment_detail a 
        JOIN tr_pr_detail_kasbon b ON b.id_detail = a.id_po_detail AND b.id_kasbon = a.no_ipp 
        LEFT JOIN warehouse_adjustment c ON c.kode_trans = a.kode_trans
        WHERE a.kode_trans IN ($in_clause) AND c.category = 'incoming non rutin'
        UNION ALL

        SELECT (a.qty_oke * d.hargasatuan) FROM warehouse_adjustment_detail a 
        JOIN tr_purchase_order b ON b.no_surat = a.no_ipp 
        JOIN dt_trans_po d ON d.no_po = b.no_po AND a.nm_material = d.namamaterial 
        LEFT JOIN warehouse_adjustment c ON c.kode_trans = a.kode_trans
        WHERE a.kode_trans IN ($in_clause) AND c.category = 'incoming asset'
    ";
		$res_ttl = $this->db->query($query_ttl)->result();
		foreach ($res_ttl as $row) $total_invoice += $row->subtotal;

		// Total incoming PO Non Product lama tanpa jurnal incoming (qty_oke * hargasatuan di dt_trans_po_non_product)
		if ($in_np_legacy !== "''") {
			$res_ttl_np = $this->db->query("
				SELECT SUM(m.qty_oke * b.hargasatuan) as subtotal
				FROM (" . $this->np_incoming_map_sql($in_np_legacy) . ") m
				JOIN dt_trans_po_non_product b ON b.id = m.dt_id
			")->row();
			if (!empty($res_ttl_np)) {
				$total_invoice += $res_ttl_np->subtotal;
			}
		}

		// 7. Hitung Diskon
		$nilai_disc = 0;
		// Diskon Material & Stok (Disederhanakan logikanya)
		$query_disc = "
        SELECT d.qty_oke, b.qty, b.hargasatuan, b.hargasatuan_disc, b.harga_total, b.persen_disc as p_item, c.persen_disc as p_po
        FROM tr_incoming_check_detail a
        JOIN dt_trans_po b ON b.id = a.id_po_detail
        JOIN tr_purchase_order c ON c.no_po = b.no_po
        JOIN tr_checked_incoming_detail d ON d.kode_trans = a.kode_trans AND d.id_detail = a.id
        WHERE a.kode_trans IN ($in_clause)
        UNION ALL
		
        SELECT a.qty_oke, b.qty, b.hargasatuan, b.hargasatuan_disc, b.harga_total, b.persen_disc, c.persen_disc
        FROM warehouse_adjustment_detail a
        JOIN dt_trans_po b ON b.id = a.no_ipp
        JOIN tr_purchase_order c ON c.no_po = b.no_po
        JOIN tr_checked_incoming_detail d ON d.kode_trans = a.kode_trans AND d.id_material = a.id_material
        WHERE a.kode_trans IN ($in_clause)
    ";
		$res_disc = $this->db->query($query_disc)->result();
		foreach ($res_disc as $row) {
			$p = ($row->p_item > 0) ? $row->p_item : $row->p_po;
			$nilai_disc += ($row->hargasatuan * $row->qty_oke * $p / 100);
		}

		// Diskon PO Non Product lama (persen_disc item, jika kosong pakai persen_disc header PO).
		// Incoming yang sudah dijurnal: diskon sudah termasuk di nilai Unbill.
		if ($in_np_legacy !== "''") {
			$res_disc_np = $this->db->query("
				SELECT m.qty_oke, b.hargasatuan, b.persen_disc as p_item, c.persen_disc as p_po
				FROM (" . $this->np_incoming_map_sql($in_np_legacy) . ") m
				JOIN dt_trans_po_non_product b ON b.id = m.dt_id
				JOIN tr_purchase_order_non_product c ON c.no_po = b.no_po
			")->result();
			foreach ($res_disc_np as $row) {
				$p = ($row->p_item > 0) ? $row->p_item : $row->p_po;
				$nilai_disc += ($row->hargasatuan * $row->qty_oke * $p / 100);
			}
		}

		// Jika diskon masih 0, cek diskon Asset
		if ($nilai_disc <= 0 && !empty($mat_kode)) {
			$res_disc_asset = $this->db->select('a.qty_oke, c.hargasatuan, c.persen_disc as p_item, b.persen_disc as p_po')
				->from('warehouse_adjustment_detail a')
				->join('tr_purchase_order b', 'b.no_surat = a.no_ipp')
				->join('dt_trans_po c', 'c.no_po = b.no_po AND c.namamaterial = a.nm_material', 'left')
				->where_in('a.kode_trans', $mat_kode)
				->get()->result();

			foreach ($res_disc_asset as $row) {
				$p = ($row->p_item > 0) ? $row->p_item : $row->p_po;
				$nilai_disc += ($row->hargasatuan * $row->qty_oke * $p / 100);
			}
		}

		// 8. Final Calculation
		$total_invoice_final = $total_invoice * $kurs_terima_barang;
		// PPN dihitung 11% dari total invoice final
		$nilai_ppn = $total_invoice_final * 11 / 100;

		// PO Non Product yang sudah dijurnal incoming: Unbill (IDR) + PPN sesuai persen PPN PO
		$total_invoice_final += $unbill_np_total;
		$nilai_ppn += $ppn_np;
		$total_invoice += $unbill_np_total;

		// Biaya kirim PO Non Product, proporsional qty yang diterima (tanpa PPN)
		$kirim_inc = $this->get_biaya_kirim_incoming($in_np);
		$biaya_kirim = $kirim_inc['total'] * $kurs_terima_barang;

		$nilai_req_payment = (($total_invoice_final + $nilai_ppn + $biaya_kirim) - $uang_muka_idr);

		// 9. Ambil total sisa retur berdasarkan supplier
		$arr_supplier = array_map('trim', explode(',', $kode_supplier));

		// Cari id supplier dari tabel new_supplier berdasarkan kode_supplier
		$this->db->select('id');
		$this->db->from('new_supplier');
		$this->db->where_in('kode_supplier', $arr_supplier);
		$res_id_supplier = $this->db->get()->result();
		$arr_id_supplier = array_column($res_id_supplier, 'id');

		$total_sisa_retur = 0;
		$ids_retur = [];
		if (!empty($arr_id_supplier)) {
			$this->db->select('id, no_retur, sisa_retur');
			$this->db->from('tr_retur_pembelian');
			$this->db->where('sisa_retur >', 0);
			$this->db->where('status', 2);
			$this->db->where_in('id_supplier', $arr_id_supplier);
			$res_retur = $this->db->get()->result();

			foreach ($res_retur as $r) {
				$total_sisa_retur += $r->sisa_retur;
				$ids_retur[] = $r->id;
			}
		}

		// Total Tagihan = Total Invoice (nilai_req_payment) - Total Sisa Retur
		$total_tagihan = $nilai_req_payment - $total_sisa_retur;
		if ($total_tagihan < 0) $total_tagihan = 0;

		$data = [
			'no_incoming'       => $no_incoming,
			'incoming_no'       => $incoming_no,
			'nm_supplier'       => $nm_supplier,
			'kode_supplier'     => $kode_supplier,
			'currency'          => $currency,
			'value_dp'          => $uang_muka_idr,
			'biaya_kirim'       => $biaya_kirim,
			'total_incoming'    => $total_invoice,
			'total_invoice'     => $total_invoice_final,
			'nilai_disc'        => $nilai_disc,
			'nilai_ppn'         => $nilai_ppn,
			'nilai_req_payment' => $nilai_req_payment,
			'total_sisa_retur'  => $total_sisa_retur,
			'total_tagihan'     => $total_tagihan,
			'ids_retur_pembelian' => implode(',', $ids_retur),
			'no_po'             => array_unique($arr_no_po)
		];

		// Debugging (Hapus baris ini jika sudah OK)
		// echo '<pre>';
		// print_r($data);
		// echo '</pre>';
		// die();

		$this->template->set('results', $data);
		$this->template->render('add_inc');
	}
}
