<?php
class Pembayaran_material_model extends BF_Model
{

	protected $consultant;
	protected $accounting;
	protected $hris;

	public function __construct()
	{
		parent::__construct();

		// $this->consultant = $this->load->database('consultant', true);
		$this->accounting = $this->load->database('accounting', true);
		// $this->hris = $this->load->database('hris', true);
	}
	public function get_data_json_request_payment_header($sqlwhere = '')
	{
		$sql = "SELECT a.*, b.nm_supplier FROM purchase_order_request_payment_header a left join supplier b on a.id_supplier =b.id_supplier WHERE 1=1 " . ($sqlwhere == '' ? '' : " and " . $sqlwhere) . " order by a.id desc ";
		$query = $this->db->query($sql);
		return $query->result();
	}
	public function get_data_json_request_payment($sqlwhere = '')
	{

		$sql = "SELECT a.*, b.nm_supplier FROM purchase_order_request_payment a left join supplier b on a.id_supplier =b.id_supplier WHERE 1=1 " . ($sqlwhere == '' ? '' : " and " . $sqlwhere) . " order by a.id desc ";
		$query = $this->db->query($sql);
		return $query->result();
	}
	public function get_data_json_request_payment_nm($sqlwhere = '')
	{

		$sql = "SELECT a.*, b.nm_supplier FROM purchase_order_request_payment_nm a left join supplier b on a.id_supplier =b.id_supplier WHERE 1=1 " . ($sqlwhere == '' ? '' : " and " . $sqlwhere) . " order by a.no_po desc ";
		$query = $this->db->query($sql);
		return $query->result();
	}
	public function get_data_json_jurnal($sqlwhere = '')
	{

		$sql = "SELECT nomor,tanggal,no_reff,stspos FROM jurnaltras a WHERE 1=1 " . ($sqlwhere == '' ? '' : " and " . $sqlwhere) . " group by nomor,tanggal,no_reff,stspos order by no_reff desc ";
		$query = $this->db->query($sql);
		return $query->result();
	}

	public function generate_id_payment_paid($tanggal)
	{
		$prefix = "PY-";

		$tahun_bulan = date('my-', strtotime($tanggal));

		$format_awal = $prefix . $tahun_bulan;

		$sql = "
        SELECT MAX(id) AS max_id 
        FROM tr_payment_paid 
        WHERE id LIKE ?
    	";
		$row = $this->db->query($sql, [$format_awal . '%'])->row();

		$kode_terakhir = $row ? $row->max_id : null;

		if ($kode_terakhir) {
			$urutan = (int) substr($kode_terakhir, strlen($format_awal), 4);
		} else {
			$urutan = 0;
		}
		$urutan++;

		$kode_baru = $format_awal . sprintf("%04s", $urutan);
		return $kode_baru;
	}


	public function get_list_req_payment()
	{
		$post = $this->input->post();

		$draw = $post['draw'];
		$length = $post['length'];
		$start = $post['start'];
		$search = $post['search'];
		$jenis_payment = $post['jenis_payment'];

		$hasil = [];

		if ($jenis_payment == 1) {
			$this->db->select('a.id, a.tanggal, a.no_doc, a.currency, a.jumlah, a.keperluan, b.created_by as requestor');
			$this->db->from('payment_approve a');
			$this->db->join('tr_expense b', 'b.no_doc = a.no_doc');
			$this->db->where('a.status <>', 2);
			$this->db->where('b.exp_inv_po', 1);
			if (!empty($search['value'])) {
				$this->db->group_start();
				$this->db->like('a.no_doc', $search['value'], 'both');
				$this->db->or_like('b.created_by', $search['value'], 'both');
				$this->db->or_like('a.keperluan', $search['value'], 'both');
				$this->db->or_like('a.currency', $search['value'], 'both');
				$this->db->or_like('a.jumlah', $search['value'], 'both');
				$this->db->group_end();
			}
			$this->db->order_by('a.tanggal', 'desc');
			$this->db->group_by('a.id');

			$db_clone = clone $this->db;
			$count_all = $db_clone->count_all_results();

			$this->db->limit($length, $start);
			$get_data = $this->db->get()->result();

			$hasil = [];

			$no = (0 + $start);
			foreach ($get_data as $item) {
				$no++;
				$no_incoming = [];
				$no_po = [];
				$nm_supplier = [];

				if (!empty($get_rec_invoice)) {
					if (strpos($get_rec_invoice->no_po, 'TRS1') !== false) {
						$arr_no_incoming = str_replace(', ', ',', $get_rec_invoice->no_po);
						$get_no_po = $this->db
							->select('a.no_ipp')
							->from('tr_incoming_check a')
							->where_in('a.kode_trans', explode(',', $arr_no_incoming))
							->get()
							->result();

						$arr_no_po = [];
						foreach ($get_no_po as $item_no_po) {
							$arr_no_po[] = $item_no_po->no_ipp;
						}

						$arr_no_po = implode(',', $arr_no_po);
						$arr_no_po = str_replace(', ', ',', $arr_no_po);

						$get_no_surat = $this->db->query("SELECT a.no_surat FROM tr_purchase_order a WHERE a.no_po IN ('" . str_replace(",", "','", $arr_no_po) . "')")->result();
						foreach ($get_no_surat as $item_no_surat) {
							$no_po[] = $item_no_surat->no_surat;
						}
					} else {
						$no_po[] = $get_rec_invoice->no_po;
					}
				}

				if (!empty($no_po)) {
					$get_nm_supplier = $this->db
						->select('b.nama as nm_supplier')
						->from('tr_purchase_order a')
						->join('new_supplier b', 'b.kode_supplier = a.id_suplier', 'left')
						->where_in('a.no_surat', $no_po)
						->group_by('b.nama')
						->get()
						->result();
					foreach ($get_nm_supplier as $item_supplier) {
						$nm_supplier[] = $item_supplier->nm_supplier;
					}
				}

				$nm_supplier = implode(', ', $nm_supplier);

				$get_choosed_payment = $this->db->get_where('tr_choosed_payment', ['id_user' => $this->auth->user_id(), 'id_payment' => $item->id])->result();
				$checked = (count($get_choosed_payment) > 0) ? 'checked' : null;

				$option = '<input type="checkbox" class="check_payment" value="' . $item->id . '" ' . $checked . '>';

				$hasil[] = [
					'no' => $no,
					'no_dokumen' => $item->no_doc,
					'tgl' => date('d F Y', strtotime($item->tanggal)),
					'keperluan' => $item->keperluan,
					'currency' => $item->currency,
					'total_invoice' => number_format($item->jumlah),
					'requestor' => $item->requestor,
					'option' => $option
				];
			}
		} else {
			$this->db->select('a.id, a.tanggal, a.no_doc, a.currency, a.jumlah, a.keperluan, a.tipe');
			$this->db->from('payment_approve a');
			$this->db->join('tr_expense b', 'b.no_doc = a.no_doc', 'left');
			$this->db->join('tr_kasbon c', 'c.no_doc = a.no_doc', 'left');
			$this->db->join('tr_transport_req d', 'd.no_doc = a.no_doc', 'left');
			$this->db->where('a.status <>', 2);
			$this->db->group_start();
			$this->db->where('b.exp_inv_po <>', 1);
			$this->db->or_where('b.exp_inv_po', null);
			$this->db->group_end();
			if (!empty($search['value'])) {
				$this->db->group_start();
				$this->db->like('a.no_doc', $search['value'], 'both');
				$this->db->or_like('a.tanggal', $search['value'], 'both');
				$this->db->or_like('a.keperluan', $search['value'], 'both');
				$this->db->or_like('a.currency', $search['value'], 'both');
				$this->db->or_like('a.jumlah', $search['value'], 'both');
				$this->db->or_like('b.created_by', $search['value'], 'both');
				$this->db->or_like('c.created_by', $search['value'], 'both');
				$this->db->or_like('d.created_by', $search['value'], 'both');
				$this->db->group_end();
			}
			$this->db->order_by('a.tanggal', 'desc');
			$this->db->group_by('a.id');

			$db_clone = clone $this->db;
			$count_all = $db_clone->count_all_results();

			$this->db->limit($length, $start);
			$get_data = $this->db->get()->result();

			$hasil = [];

			$no = (0 + $start);
			foreach ($get_data as $item) {
				$no++;

				$get_choosed_payment = $this->db->get_where('tr_choosed_payment', ['id_user' => $this->auth->user_id(), 'id_payment' => $item->id])->result();

				$checked = (count($get_choosed_payment) > 0) ? 'checked' : null;

				$option = '<input type="checkbox" class="check_payment" value="' . $item->id . '" ' . $checked . '>';

				$requestor = '';
				if ($item->tipe == 'kasbon') {
					$get_kasbon = $this->db->get_where('tr_kasbon', array('no_doc' => $item->no_doc))->row();

					$requestor = (!empty($get_kasbon)) ? $get_kasbon->nama : '';
				}
				if ($item->tipe == 'expense') {
					$get_expense = $this->db->get_where('tr_expense', array('no_doc' => $item->no_doc))->row();

					$requestor = (!empty($get_expense)) ? $get_expense->nama : '';
				}
				if ($item->tipe == 'transport' || $item->tipe == 'transportasi') {
					$get_transport_req = $this->db->get_where('tr_transport_req', array('no_doc' => $item->no_doc))->row();

					$requestor = (!empty($get_transport_req)) ? $get_transport_req->nama : '';
				}
				if ($item->tipe == 'cash') {
					// Cash: requestor = pembuat PR asal (sama dengan list Request Payment)
					$this->load->model('Request_payment/Request_payment_model');
					$get_cash_info = $this->Request_payment_model->get_cash_info($item->no_doc);

					$requestor = (!empty($get_cash_info->request_by)) ? $get_cash_info->request_by : '';
				}
				if ($item->tipe == 'direct_payment') {
					$get_direct_payment = $this->db->select('b.nm_lengkap')
						->from('tr_direct_payment a')
						->join('users b', 'b.id_user = a.created_by', 'left')
						->where('a.no_doc', $item->no_doc)
						->get()
						->row();

					$requestor = (!empty($get_direct_payment->nm_lengkap)) ? $get_direct_payment->nm_lengkap : '';
				}

				$hasil[] = [
					'no' => $no,
					'no_dokumen' => $item->no_doc,
					'tgl' => date('d F Y', strtotime($item->tanggal)),
					'keperluan' => $item->keperluan,
					'currency' => $item->currency,
					'total_invoice' => number_format($item->jumlah),
					'requestor' => $requestor,
					'option' => $option
				];
			}
		}

		$response = [
			'draw' => intval($draw),
			'recordsTotal' => $count_all,
			'recordsFiltered' => $count_all,
			'data' => $hasil
		];

		echo json_encode($response);
	}

	/**
	 * Ambil master petty cash dari nilai tr_expense.pettycash.
	 * Nilai yang disimpan adalah ms_petty_cash.id; fallback ke nama untuk data lama.
	 */
	public function get_master_pettycash($ref)
	{
		if ($ref === null || $ref === '') {
			return null;
		}
		$row = $this->db->get_where('ms_petty_cash', ['id' => $ref])->row();
		if (empty($row)) {
			$row = $this->db->get_where('ms_petty_cash', ['nama' => $ref])->row();
		}
		return $row;
	}

	/**
	 * Tentukan jalur payment dari dokumen yang dipilih (payment_approve.id).
	 * - 'po'       : semua dokumen jalur PO / Pembayaran PR (tr_expense.exp_inv_po = 1).
	 *                Request Payment sudah termasuk PPN dan PPN sudah terjurnal saat receive invoice.
	 * - 'non_po'   : semua dokumen jalur Non PR (form baru: PPN ditambahkan dan dijurnal saat payment).
	 * - 'campuran' : gabungan keduanya (tidak diizinkan).
	 * - ''         : tidak ada dokumen.
	 * Kriteria sama dengan filter daftar request payment (jenis 1 = PR / jenis 2 = Non PR).
	 */
	public function get_jalur_payment($ids)
	{
		if (!is_array($ids)) {
			$ids = explode(',', (string) $ids);
		}
		$ids = array_values(array_filter(array_map('trim', $ids), 'strlen'));
		if (empty($ids)) {
			return '';
		}

		$this->db->select('a.id, b.exp_inv_po');
		$this->db->from('payment_approve a');
		$this->db->join('tr_expense b', 'b.no_doc = a.no_doc', 'left');
		$this->db->where_in('a.id', $ids);
		$get_rows = $this->db->get()->result();

		$count_po     = 0;
		$count_non_po = 0;
		foreach ($get_rows as $row) {
			if (isset($row->exp_inv_po) && (int) $row->exp_inv_po === 1) {
				$count_po++;
			} else {
				$count_non_po++;
			}
		}

		if ($count_po > 0 && $count_non_po > 0) {
			return 'campuran';
		}
		if ($count_po > 0) {
			return 'po';
		}
		if ($count_non_po > 0) {
			return 'non_po';
		}
		return '';
	}

	public function set_jurnal()
	{
		$post = $this->input->post();

		$id_payment          = $post['id_payment'];
		$bank                = $post['bank']; // bisa string / array
		// Normalisasi bank ke array untuk where_in
		if (!is_array($bank)) {
			$bank = [$bank];
		}

		$hasil_jurnal = '';
		$ttl_debit    = 0;
		$ttl_kredit   = 0;

		// GLOBAL index jurnal (JANGAN reset di dalam loop)
		$no_jurnal = 1;

		$bank_main_credit = (float) str_replace(',', '', ($post['payment_bank'] ?? '0'));
		$admin_credit     = (float) str_replace(',', '', ($post['payment_bank_charge'] ?? '0'));

		// Admin bank:
		// - penerima   : biaya admin ditanggung penerima -> hanya Kredit bank (admin_credit), tanpa Debit biaya admin
		// - perusahaan : biaya admin ditanggung perusahaan -> Debit biaya admin + Kredit bank, nilainya sama (admin_credit)
		$admin_ditanggung = ($post['admin_ditanggung'] ?? 'perusahaan');
		$admin_debit      = ($admin_ditanggung === 'penerima') ? 0 : $admin_credit;

		// Jalur PO (Pembayaran PR) memakai form lama: debit biaya admin dari field Bank Charge,
		// PPN tidak dijurnal di sini (sudah terjurnal saat receive invoice), PPh dikelompokkan per jenis.
		$is_jalur_po = ($this->get_jalur_payment($id_payment) === 'po');
		if ($is_jalur_po) {
			$admin_debit = (float) str_replace(',', '', ($post['bank_charge'] ?? '0'));
		}

		// BANK (ambil sekali)
		$this->accounting->select('a.no_perkiraan as no_coa, a.nama as nm_coa');
		$this->accounting->from('coa_master a');
		$this->accounting->where_in('a.no_perkiraan', $bank);
		$coa_bank = $this->accounting->get()->row();

		// Ambil payment list
		$this->db->select('a.*');
		$this->db->from('payment_approve a');
		$this->db->where_in('a.id', explode(',', $id_payment));
		$get_payment = $this->db->get()->result();

		// Accumulator untuk 1x baris bank utama
		$total_bank_main = 0;
		$ket_bank        = []; // biar keterangannya gabung (optional)

		foreach ($get_payment as $row) {
			$tgl_bayar = $row->tanggal; // Akses per baris
		}

		// Pajak per baris payment (dikirim dari form: dt[n][id_payment|tipe_pph|nilai_pph|nilai_ppn])
		$map_pajak = [];
		if (!empty($post['dt']) && is_array($post['dt'])) {
			foreach ($post['dt'] as $dt) {
				if (empty($dt['id_payment'])) {
					continue;
				}
				$map_pajak[$dt['id_payment']] = [
					'tipe_pph'  => $dt['tipe_pph'] ?? null,
					'nilai_pph' => (float) str_replace(',', '', ($dt['nilai_pph'] ?? '0') ?: '0'),
					'nilai_ppn' => (float) str_replace(',', '', ($dt['nilai_ppn'] ?? '0') ?: '0'),
				];
			}
		}

		$error_pc    = [];  // dokumen petty cash yang COA petty cash-nya belum diisi
		$ppn_pending = 0;   // PPN item berjalan (debit biaya/hutang TIDAK dikurangi PPN)
		$acc_debit   = 0;
		$acc_kredit  = 0;

		// Helper untuk append baris (7 kolom konsisten)
		$addRow = function ($coa, $nm_coa, $keterangan, $debit, $kredit) use (&$hasil_jurnal, &$no_jurnal, $tgl_bayar, &$acc_debit, &$acc_kredit) {
			$debit  = (float) $debit;
			$kredit = (float) $kredit;

			$acc_debit  += $debit;
			$acc_kredit += $kredit;

			$hasil_jurnal .= '<tr>';

			$hasil_jurnal .= '<td class="text-center">';
			$hasil_jurnal .= date('d F Y', strtotime($tgl_bayar));
			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . $tgl_bayar . '">';
			$hasil_jurnal .= '</td>';

			$hasil_jurnal .= '<td class="text-center">';
			$hasil_jurnal .= 'BUK';
			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
			$hasil_jurnal .= '</td>';

			$hasil_jurnal .= '<td class="text-center">';
			$hasil_jurnal .= $coa;
			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa . '">';
			$hasil_jurnal .= '</td>';

			$hasil_jurnal .= '<td>';
			$hasil_jurnal .= $nm_coa;
			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $nm_coa . '">';
			$hasil_jurnal .= '</td>';

			$hasil_jurnal .= '<td>';
			$hasil_jurnal .= $keterangan;
			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="' . htmlspecialchars($keterangan, ENT_QUOTES) . '">';
			$hasil_jurnal .= '</td>';

			$hasil_jurnal .= '<td class="text-right">';
			$hasil_jurnal .= number_format($debit, 0, ',', '.');
			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="' . $debit . '">';
			$hasil_jurnal .= '</td>';

			$hasil_jurnal .= '<td class="text-right">';
			$hasil_jurnal .= number_format($kredit, 0, ',', '.');
			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="' . $kredit . '">';
			$hasil_jurnal .= '</td>';

			$hasil_jurnal .= '</tr>';

			$no_jurnal++;
		};

		$total_ppn_jurnal = 0;
		$ppn_rows         = []; // per item: [no_doc, nilai]
		$pph_rows         = []; // per item: [no_doc, tipe_pph, nilai]

		foreach ($get_payment as $item_payment) :

			// Pajak item ini (kasbon tidak memakai pajak)
			$ppn_pending = 0;
			if ($item_payment->tipe != 'kasbon' && isset($map_pajak[$item_payment->id])) {
				$pj          = $map_pajak[$item_payment->id];
				$ppn_pending = max(0, $pj['nilai_ppn']);
				$total_ppn_jurnal += $ppn_pending;
				if ($ppn_pending > 0 && !$is_jalur_po) {
					$ppn_rows[] = ['no_doc' => $item_payment->no_doc, 'nilai' => $ppn_pending];
				}
				if ($pj['nilai_pph'] > 0 && !empty($pj['tipe_pph'])) {
					$pph_rows[] = ['no_doc' => $item_payment->no_doc, 'tipe_pph' => $pj['tipe_pph'], 'nilai' => $pj['nilai_pph']];
				}
			}

			// =========================
			// KASBON (DETAIL ONLY)
			// =========================
			if ($item_payment->tipe == 'kasbon') :

				$get_kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $item_payment->no_doc])->row();

				$this->accounting->select('a.no_perkiraan as no_coa, a.nama as nm_coa');
				$this->accounting->from('coa_master a');
				$this->accounting->where_in('a.no_perkiraan', [$get_kasbon->coa]);
				$coa_kasbon = $this->accounting->get()->row();

				$amount = (float) $item_payment->jumlah;

				// Dr Kasbon (detail)
				$addRow(
					$coa_kasbon->no_coa,
					$coa_kasbon->nm_coa,
					'Kasbon : ' . $item_payment->no_doc,
					$amount,
					0
				);

				$ttl_debit       += $amount;
				$total_bank_main += $amount;
				$ket_bank[]       = 'Kasbon ' . $item_payment->no_doc;

			endif;

			// =========================
			// TRANSPORT (DETAIL ONLY)
			// =========================
			if ($item_payment->tipe == 'transport') :

				$get_transport = $this->db->get_where('tr_transport', ['no_req' => $item_payment->no_doc])->row();

				$arr_coa_jurnal = ['6103-01-01', '6103-01-02', '6103-01-03'];
				$arr_coa_nm     = ['Biaya BBM Pengiriman', 'Biaya Tol', 'Biaya Parkir'];

				$bbm    = (float) $get_transport->bensin;
				$tol    = (float) $get_transport->tol;
				$parkir = (float) $get_transport->parkir;

				$arr_nilai = [$bbm, $tol, $parkir];

				$sum_transport = 0;

				foreach ($arr_coa_jurnal as $i => $no_coa) {
					$nm_coa = $arr_coa_nm[$i];
					$nilai  = (float) $arr_nilai[$i];
					if ($nilai <= 0) continue;

					$addRow(
						$no_coa,
						$nm_coa,
						'Transport ' . $item_payment->no_doc,
						$nilai,
						0
					);

					$sum_transport += $nilai;
					$ttl_debit     += $nilai;
				}

				if ($sum_transport > 0) {
					$total_bank_main += $sum_transport;
					$ket_bank[]       = 'Transport ' . $item_payment->no_doc;
				}

			endif;

			// =========================
			// EXPENSE (DETAIL ONLY)
			// =========================
			if ($item_payment->tipe == 'expense') :

				$get_expense = $this->db->get_where('tr_expense', ['no_doc' => $item_payment->no_doc])->row();
				$informasi   = $get_expense->informasi ?? ('Expense ' . $item_payment->no_doc);

				// Ambil detail expense
				$this->db->select('coa, keterangan, total_harga');
				$this->db->from('tr_expense_detail');
				$this->db->where('no_doc', $item_payment->no_doc);
				$detail = $this->db->get()->result_array();

				// Map nama COA
				$coa_list = array_unique(array_column($detail, 'coa'));
				$coa_map  = [];

				if (!empty($coa_list)) {
					$this->accounting->select('a.no_perkiraan, a.nama');
					$this->accounting->from('coa_master a');
					$this->accounting->where_in('a.no_perkiraan', $coa_list);
					$coa_rows = $this->accounting->get()->result_array();

					foreach ($coa_rows as $row) {
						$coa_map[$row['no_perkiraan']] = $row['nama'];
					}
				}

				// CASE 0: Expense Report kasbon (lebih expense). Biaya sudah dijurnal saat approve
				// (Cr Hutang Expense), jadi pembayaran hanya melunasi Hutang Expense.
				$this->load->library('expense_jurnal');
				if ($this->expense_jurnal->is_report_expense($get_expense)) {

					$amount_hutang = (float) $item_payment->jumlah;
					if ($amount_hutang > 0) {
						$addRow(
							Expense_jurnal::COA_HUTANG_EXPENSE,
							Expense_jurnal::NM_HUTANG_EXPENSE,
							'Pelunasan Hutang Expense ' . $item_payment->no_doc . ' - ' . $informasi,
							$amount_hutang,
							0
						);

						$ttl_debit       += $amount_hutang;
						$total_bank_main += $amount_hutang;
						$ket_bank[]       = 'Expense ' . $item_payment->no_doc;
					}
				}
				// CASE 1: pettycash -> tetap detail debit sesuai COA
				else if (!empty($get_expense->pettycash)) {

					$sum_expense = 0;
					foreach ($detail as $row) {
						$coa        = $row['coa'];
						$nama_coa   = $coa_map[$coa] ?? $coa;
						$ket        = $row['keterangan'] ?: $informasi;
						$nilai      = (float) $row['total_harga'];

						if ($nilai <= 0) continue;

						$addRow($coa, $nama_coa, $ket, $nilai, 0);

						$sum_expense += $nilai;
						$ttl_debit   += $nilai;
					}

					if ($sum_expense > 0) {
						// Jalur petty cash:
						//   Biaya D / Petty Cash K
						//   Petty Cash D / Bank K (baris bank ditambahkan di bagian global)
						$get_pc = $this->get_master_pettycash($get_expense->pettycash);
						$coa_pc = (!empty($get_pc->coa_pettycash)) ? $get_pc->coa_pettycash : null;
						$nama_pc = (!empty($get_pc->nama)) ? $get_pc->nama : $get_expense->pettycash;

						if ($coa_pc) {
							$row_coa_pc = $this->accounting->select('a.nama')->get_where('coa_master a', ['a.no_perkiraan' => $coa_pc])->row();
							$nm_coa_pc  = (!empty($row_coa_pc)) ? $row_coa_pc->nama : $coa_pc;

							$addRow($coa_pc, $nm_coa_pc, 'Pemakaian Petty Cash ' . $nama_pc . ' - ' . $item_payment->no_doc, 0, $sum_expense);
							$addRow($coa_pc, $nm_coa_pc, 'Pengisian Petty Cash ' . $nama_pc . ' - ' . $item_payment->no_doc, $sum_expense, 0);

							$ttl_kredit += $sum_expense;
							$ttl_debit  += $sum_expense;
						} else {
							$error_pc[] = 'COA Petty Cash untuk "' . $nama_pc . '" belum diisi di master Petty Cash (dokumen ' . $item_payment->no_doc . ').';
						}

						$total_bank_main += $sum_expense;
						$ket_bank[]       = 'Expense ' . $item_payment->no_doc;
					}
				}
				// CASE 2: expense berisi pembayaran PO (exp_inv_po)
				else if (!empty($get_expense->exp_inv_po)) {

					// Di code kamu, yang dipakai untuk jurnal hutang adalah 2104-01-01.
					// Jadi kita emit 1 baris debit hutang per dokumen payment_approve.
					$amount_po = (float) $item_payment->jumlah;

					if ($amount_po > 0) {
						$addRow(
							'2101-01-01',
							'Hutang Dagang',
							$informasi,
							$amount_po,
							0
						);

						$ttl_debit       += $amount_po;
						$total_bank_main += $amount_po;
						$ket_bank[]       = 'PO/Inv ' . $item_payment->no_doc;
					}

					// NOTE: Bagian "pr depart" di code kamu panjang dan belum ada emit jurnal.
					// Kalau nanti di situ ada debit account lain, polanya sama:
					// - emit debit detailnya
					// - tambah $total_bank_main sesuai nominal yang dibayar
				}
				// CASE 3: expense normal (detail debit sesuai COA)
				else {

					$sum_expense = 0;
					foreach ($detail as $row) {
						$coa       = $row['coa'];
						$nama_coa  = $coa_map[$coa] ?? $coa;
						$nilai     = (float) $row['total_harga'];

						if ($nilai <= 0) continue;

						$addRow(
							$coa,
							$nama_coa,
							$informasi,
							$nilai,
							0
						);

						$sum_expense += $nilai;
						$ttl_debit   += $nilai;
					}

					if ($sum_expense > 0) {
						$total_bank_main += $sum_expense;
						$ket_bank[]       = 'Expense ' . $item_payment->no_doc;
					}
				}

			endif;

			// =========================
			// CASH (PR Cash / tr_pr_non_po)
			// Debit memakai COA yang diinput di PR:
			// - pr departemen : rutin_non_planning_detail.coa per item (PR lama: rutin_non_planning_header.coa)
			// - pr asset      : tran_pr_detail.id_coa
			// - lainnya / kosong : 1103-01-04 (Uang Muka Pembelian), sama dengan sendigs_finance
			// =========================
			if ($item_payment->tipe == 'cash') :

				$get_cash = $this->db->get_where('tr_pr_non_po', ['no_non_po' => $item_payment->no_doc])->row();

				// Bagian debit: [no_coa => nilai]. PR Departemen bisa punya COA berbeda per item,
				// nilainya dibagi proporsional terhadap jumlah dokumen yang dibayar.
				$amount      = (float) $item_payment->jumlah;
				$default_coa = '1103-01-04';
				$ket_cash    = (!empty($item_payment->keperluan)) ? $item_payment->keperluan : 'Cash : ' . $item_payment->no_doc;

				// Baris debit: satu baris per item PR (item dengan COA sama tidak digabung)
				// [ ['coa' => ..., 'ket' => ..., 'nilai' => ...], ... ]
				$debit_rows = [];

				if (!empty($get_cash) && $get_cash->jenis_pr == 'pr departemen') {
					$get_pr_header = $this->db->select('no_pengajuan, coa')->get_where('rutin_non_planning_header', ['no_pr' => $get_cash->no_pr])->row();

					$sum_all = 0;
					if (!empty($get_pr_header)) {
						$get_items = $this->db->select('nm_barang, coa, qty, harga')->order_by('id', 'asc')->get_where('rutin_non_planning_detail', ['no_pengajuan' => $get_pr_header->no_pengajuan])->result();
						foreach ($get_items as $item_pr) {
							// PR lama: COA item kosong -> pakai COA header PR
							$coa_item   = (!empty($item_pr->coa)) ? $item_pr->coa : ((!empty($get_pr_header->coa)) ? $get_pr_header->coa : $default_coa);
							$nilai_item = ((float) $item_pr->qty * (float) $item_pr->harga);

							$debit_rows[] = [
								'coa'   => $coa_item,
								'ket'   => trim(strtoupper((string) $item_pr->nm_barang)) . ' - ' . $get_cash->no_pr,
								'nilai' => $nilai_item
							];
							$sum_all += $nilai_item;
						}
					}

					if ($sum_all > 0) {
						// Skala ke jumlah dokumen yang dibayar; sisa pembulatan di baris terakhir
						$allocated  = 0;
						$last_index = count($debit_rows) - 1;
						foreach ($debit_rows as $i => $row_debit) {
							if ($i === $last_index) {
								$debit_rows[$i]['nilai'] = round($amount - $allocated, 2);
							} else {
								$debit_rows[$i]['nilai'] = round($amount * $row_debit['nilai'] / $sum_all, 2);
								$allocated += $debit_rows[$i]['nilai'];
							}
						}
					} else {
						$debit_rows = [];
					}
				} elseif (!empty($get_cash) && $get_cash->jenis_pr == 'pr asset') {
					$get_pr_cash = $this->db->select('id_coa')->get_where('tran_pr_detail', ['no_pr' => $get_cash->no_pr])->row();
					$debit_rows[] = [
						'coa'   => (!empty($get_pr_cash->id_coa)) ? $get_pr_cash->id_coa : $default_coa,
						'ket'   => $ket_cash,
						'nilai' => $amount
					];
				}

				if (empty($debit_rows)) {
					$debit_rows[] = [
						'coa'   => $default_coa,
						'ket'   => $ket_cash,
						'nilai' => $amount
					];
				}

				// Nama COA (sekali query untuk semua baris)
				$list_coa_cash = array_values(array_unique(array_column($debit_rows, 'coa')));
				$map_nm_coa    = [];
				$this->accounting->select('a.no_perkiraan, a.nama');
				$this->accounting->from('coa_master a');
				$this->accounting->where_in('a.no_perkiraan', $list_coa_cash);
				foreach ($this->accounting->get()->result() as $row_coa) {
					$map_nm_coa[$row_coa->no_perkiraan] = $row_coa->nama;
				}

				foreach ($debit_rows as $row_debit) {
					if ($row_debit['nilai'] <= 0) {
						continue;
					}

					$addRow(
						$row_debit['coa'],
						(isset($map_nm_coa[$row_debit['coa']])) ? $map_nm_coa[$row_debit['coa']] : $row_debit['coa'],
						$row_debit['ket'],
						$row_debit['nilai'],
						0
					);

					$ttl_debit       += $row_debit['nilai'];
					$total_bank_main += $row_debit['nilai'];
				}

				if ($amount > 0) {
					$ket_bank[] = 'Cash ' . $item_payment->no_doc;
				}

			endif;

			// Pembayaran Periodik. Perlakuannya mengikuti jurnal periodik yang sudah ada di
			// Request_payment::save_payment(): Dr COA item (tr_pengajuan_rutin_detail.coa), Cr bank.
			//
			// Detail diambil dari payment_approve_details lewat payment_id, BUKAN lewat no_doc:
			// payment_approve.no_doc berisi nomor batch (BP-...), sedangkan satu batch bisa berisi
			// beberapa item yang masing-masing punya pembayaran sendiri.
			if ($item_payment->tipe == 'periodik') :

				$this->db->select('coa, keterangan, total');
				$this->db->from('payment_approve_details');
				$this->db->where('payment_id', $item_payment->id);
				$detail_periodik = $this->db->get()->result_array();

				$coa_list_periodik = array_unique(array_filter(array_column($detail_periodik, 'coa')));
				$coa_map_periodik  = [];

				if (!empty($coa_list_periodik)) {
					$this->accounting->select('a.no_perkiraan, a.nama');
					$this->accounting->from('coa_master a');
					$this->accounting->where_in('a.no_perkiraan', $coa_list_periodik);

					foreach ($this->accounting->get()->result_array() as $row) {
						$coa_map_periodik[$row['no_perkiraan']] = $row['nama'];
					}
				}

				$sum_periodik = 0;
				foreach ($detail_periodik as $row) {
					$nilai = (float) $row['total'];
					if ($nilai <= 0 || empty($row['coa'])) {
						continue;
					}

					$addRow(
						$row['coa'],
						$coa_map_periodik[$row['coa']] ?? $row['coa'],
						$row['keterangan'] ?: ('Periodik ' . $item_payment->no_doc),
						$nilai,
						0
					);

					$sum_periodik += $nilai;
				}

				if ($sum_periodik > 0) {
					$ttl_debit       += $sum_periodik;
					$total_bank_main += $sum_periodik;
					$ket_bank[]       = 'Periodik ' . $item_payment->no_doc;
				}

			endif;

		endforeach;

		$ppn_pending = 0;

		// =========================
		// PAJAK: PPN (debit) & PPh (kredit)
		// =========================
		$coa_ppn = '1107-01-06';
		$coa_pph_map = [
			'3' => '2103-01-02', // PPh 21
			'1' => '2103-01-03', // PPh 23
			'2' => '2103-01-04', // PPh 4(2)
		];
		$ket_pph_map = [
			'3' => 'PPh 21',
			'1' => 'PPh 23',
			'2' => 'PPh 4(2)',
		];

		$list_coa_pajak = array_merge([$coa_ppn], array_values($coa_pph_map));
		$this->accounting->select('a.no_perkiraan, a.nama');
		$this->accounting->from('coa_master a');
		$this->accounting->where_in('a.no_perkiraan', $list_coa_pajak);
		$map_nm_pajak = [];
		$q_pajak = $this->accounting->get();
		if ($q_pajak) {
			foreach ($q_pajak->result() as $r_pajak) {
				$map_nm_pajak[$r_pajak->no_perkiraan] = $r_pajak->nama;
			}
		}

		// Jurnal PPN dan PPh dibuat per item (per dokumen), tidak dijumlahkan
		foreach ($ppn_rows as $row_ppn) {
			$addRow($coa_ppn, $map_nm_pajak[$coa_ppn] ?? 'PPN', 'PPN : ' . $row_ppn['no_doc'], $row_ppn['nilai'], 0);
		}

		// Jalur PO: PPh dikelompokkan per jenis (tanpa nomor dokumen), seperti sebelumnya
		if ($is_jalur_po) {
			$pph_group = [];
			foreach ($pph_rows as $row_pph) {
				$pph_group[$row_pph['tipe_pph']] = ($pph_group[$row_pph['tipe_pph']] ?? 0) + $row_pph['nilai'];
			}
			$pph_rows = [];
			foreach ($pph_group as $tipe_pph_group => $nilai_pph_group) {
				$pph_rows[] = ['no_doc' => '', 'tipe_pph' => $tipe_pph_group, 'nilai' => $nilai_pph_group];
			}
		}

		foreach ($pph_rows as $row_pph) {
			if (!isset($coa_pph_map[$row_pph['tipe_pph']])) {
				continue;
			}
			$coa_p = $coa_pph_map[$row_pph['tipe_pph']];
			$addRow($coa_p, $map_nm_pajak[$coa_p] ?? $ket_pph_map[$row_pph['tipe_pph']], $ket_pph_map[$row_pph['tipe_pph']] . ($row_pph['no_doc'] !== '' ? ' : ' . $row_pph['no_doc'] : ''), 0, $row_pph['nilai']);
		}

		// =========================
		// BARIS GLOBAL (CUMA SEKALI)
		// =========================

		// 1) Dr biaya admin bank (1x)
		if ($admin_debit > 0) {
			$addRow(
				'7201-01-02',
				'Biaya Adm Bank & Buku Cek/Giro',
				'Biaya Admin Bank',
				$admin_debit,
				0
			);
			$ttl_debit += $admin_debit;
		}

		// 2) Cr bank pembayaran utama (1x)
		if ($total_bank_main > 0) {
			$ket = 'Pembayaran: ' . implode(' | ', array_unique($ket_bank));
			$addRow(
				$coa_bank->no_coa,
				$coa_bank->nm_coa,
				$ket,
				0,
				$bank_main_credit
			);
			$ttl_kredit += $bank_main_credit;
		}

		// 3) Cr bank pembayaran admin (1x)
		if ($admin_credit > 0) {
			$addRow(
				$coa_bank->no_coa,
				$coa_bank->nm_coa,
				'Pembayaran Biaya Admin Bank',
				0,
				$admin_credit
			);
			$ttl_kredit += $admin_credit;
		}

		// Total dihitung dari baris yang benar-benar ditampilkan
		$response = [
			'hasil_jurnal' => $hasil_jurnal,
			'ttl_debit'    => $acc_debit,
			'ttl_kredit'   => $acc_kredit,
			'error'        => implode("\n", $error_pc)
		];

		echo json_encode($response);
	}


	// public function set_jurnal()
	// {
	// 	$post = $this->input->post();

	// 	$id_payment = $post['id_payment'];
	// 	$bank = $post['bank'];
	// 	$payment_bank = $post['payment_bank'];
	// 	$payment_bank_charge = $post['payment_bank_charge'];
	// 	$bank_charge = $post['bank_charge'];

	// 	$hasil_jurnal = '';
	// 	$ttl_debit = 0;
	// 	$ttl_kredit = 0;
	// 	$ttl_nilai = 0;

	// 	$this->db->select('a.*');
	// 	$this->db->from('payment_approve a');
	// 	$this->db->where_in('a.id', explode(',', $id_payment));
	// 	$get_payment = $this->db->get()->result();

	// 	foreach ($get_payment as $item_payment) :
	// 		if ($item_payment->tipe == 'kasbon') :
	// 			$get_kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $item_payment->no_doc])->row();
	// 			$this->accounting->select('a.no_perkiraan as no_coa, a.nama as nm_coa');
	// 			$this->accounting->from('coa_master a');
	// 			$this->accounting->where_in('a.no_perkiraan', $get_kasbon->coa);
	// 			$coa_kasbon = $this->accounting->get()->row();

	// 			$this->accounting->select('a.no_perkiraan as no_coa, a.nama as nm_coa');
	// 			$this->accounting->from('coa_master a');
	// 			$this->accounting->where_in('a.no_perkiraan', $bank);
	// 			$coa_bank = $this->accounting->get()->row();

	// 			$debit = $item_payment->jumlah;
	// 			$kredit = str_replace(',', '', $payment_bank);
	// 			$charge = str_replace(',', '', $bank_charge);

	// 			// baris 1
	// 			$no_jurnal = 1;
	// 			$hasil_jurnal .= '<tr>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= date('d/m/Y');
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= 'BUK';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= $coa_kasbon->no_coa;
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa_bank->no_coa . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= $coa_kasbon->nm_coa;
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $coa_kasbon->nm_coa . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= number_format($debit);
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="' . $debit . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= '0';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="0">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '</tr>';
	// 			$no_jurnal++;

	// 			// baris 2
	// 			$hasil_jurnal .= '<tr>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= date('d/m/Y');
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= 'BUK';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= '7201-01-02';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="7201-01-02">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= 'Biaya Adm Bank & Buku Cek/Giro';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="Biaya Adm Bank & Buku Cek/Giro">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= number_format($charge);
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="' . $charge . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= '0';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="0">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '</tr>';
	// 			$no_jurnal++;

	// 			//baris 3
	// 			$hasil_jurnal .= '<tr>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= date('d/m/Y');
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= 'BUK';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= $coa_bank->no_coa;
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa_bank->no_coa . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= $coa_bank->nm_coa;
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $coa_bank->nm_coa . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= '0';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="0">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= number_format($kredit);
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="' . $kredit . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '</tr>';

	// 			//baris 3
	// 			$hasil_jurnal .= '<tr>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= date('d/m/Y');
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= 'BUK';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= $coa_bank->no_coa;
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa_bank->no_coa . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= $coa_bank->nm_coa;
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $coa_bank->nm_coa . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= number_format($charge);
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="' . $charge . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= '0';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="0">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '</tr>';

	// 			$ttl_debit += $debit + $charge;
	// 			$ttl_kredit += $kredit + $charge;
	// 			$no_jurnal++;
	// 		endif;

	// 		if ($item_payment->tipe == 'transport') {
	// 			// ambil detail transport untuk biaya bensin,tol, parkir
	// 			$get_transport = $this->db->get_where('tr_transport', ['no_req' => $item_payment->no_doc])->row();

	// 			// ambil coa bank
	// 			$this->accounting->select('a.no_perkiraan as no_coa, a.nama as nm_coa');
	// 			$this->accounting->from('coa_master a');
	// 			$this->accounting->where_in('a.no_perkiraan', $bank);
	// 			$coa_bank = $this->accounting->get()->row();

	// 			$debit = $item_payment->jumlah;
	// 			$kredit = str_replace(',', '', $payment_bank);
	// 			$payment_charge = str_replace(',', '', $payment_bank_charge);
	// 			$charge = str_replace(',', '', $bank_charge);

	// 			$arr_coa_jurnal = [
	// 				'6103-01-01',
	// 				'6103-01-02',
	// 				'6103-01-03',
	// 			];

	// 			$arr_coa_nm = [
	// 				'Biaya BBM Pengiriman',
	// 				'Biaya Tol',
	// 				'Biaya Parkir',
	// 			];

	// 			$bbm    = $get_transport->bensin;
	// 			$tol    = $get_transport->tol;
	// 			$parkir = $get_transport->parkir;

	// 			// array nilai sesuai urutan COA
	// 			$arr_nilai = [
	// 				$bbm,
	// 				$tol,
	// 				$parkir,
	// 			];

	// 			$no_jurnal = 1;
	// 			foreach ($arr_coa_jurnal as $i => $no_coa) {

	// 				$nm_coa = $arr_coa_nm[$i];
	// 				$nilai  = $arr_nilai[$i];

	// 				$hasil_jurnal .= '<tr>';

	// 				$hasil_jurnal .= '<td class="text-center">';
	// 				$hasil_jurnal .= date('d/m/Y');
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-center">';
	// 				$hasil_jurnal .= 'BUK';
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-center">';
	// 				$hasil_jurnal .= $no_coa;
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $no_coa . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-center">';
	// 				$hasil_jurnal .= $nm_coa;
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $nm_coa . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-right">';
	// 				$hasil_jurnal .= number_format($nilai, 0, ',', '.');
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="' . $nilai . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-right">';
	// 				$hasil_jurnal .= '0';
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="0">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '</tr>';

	// 				$ttl_nilai += $nilai;
	// 				$no_jurnal++;
	// 			}

	// 			// Jurnal Adm Bank
	// 			$hasil_jurnal .= '<tr>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= date('d/m/Y');
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= 'BUK';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= '7201-01-02';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="7201-01-02">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= 'Biaya Adm Bank & Buku Cek/Giro';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="Biaya Adm Bank & Buku Cek/Giro">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= number_format($charge);
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="' . $charge . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= '0';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="0">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '</tr>';
	// 			$no_jurnal++;

	// 			// Jurnal Bank Pembayaran
	// 			$hasil_jurnal .= '<tr>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= date('d/m/Y');
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= 'BUK';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= $coa_bank->no_coa;
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa_bank->no_coa . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= $coa_bank->nm_coa;
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $coa_bank->nm_coa . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= '0';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="0">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= number_format($kredit);
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="' . $kredit . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '</tr>';

	// 			$no_jurnal++;

	// 			// Jurnal Bank Pembayaran admin
	// 			$hasil_jurnal .= '<tr>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= date('d/m/Y');
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= 'BUK';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= $coa_bank->no_coa;
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa_bank->no_coa . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-center">';
	// 			$hasil_jurnal .= $coa_bank->nm_coa;
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $coa_bank->nm_coa . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= '0';
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="0">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '<td class="text-right">';
	// 			$hasil_jurnal .= number_format($payment_charge);
	// 			$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="' . $payment_charge . '">';
	// 			$hasil_jurnal .= '</td>';

	// 			$hasil_jurnal .= '</tr>';

	// 			$ttl_debit += $ttl_nilai + $charge;
	// 			$ttl_kredit += $kredit + $payment_charge;
	// 		}

	// 		if ($item_payment->tipe == 'expense') {
	// 			// Ambil header expense
	// 			$get_expense = $this->db->get_where('tr_expense', ['no_doc' => $item_payment->no_doc])->row();

	// 			// Ambil detail expense
	// 			$this->db->select('coa, keterangan, total_harga');
	// 			$this->db->from('tr_expense_detail');
	// 			$this->db->where('no_doc', $item_payment->no_doc);
	// 			$detail = $this->db->get()->result_array();

	// 			// list coa dari detail
	// 			$coa_list = array_unique(array_column($detail, 'coa'));

	// 			// Ambil coa berdasrakan detail expense
	// 			$this->accounting->select('a.no_perkiraan, a.nama');
	// 			$this->accounting->from('coa_master a');
	// 			$this->accounting->where_in('a.no_perkiraan', $coa_list);
	// 			$coa_rows = $this->accounting->get()->result_array();

	// 			// field dari coa master digabung buat detail
	// 			$coa_map = [];
	// 			foreach ($coa_rows as $row) {
	// 				$coa_map[$row['no_perkiraan']] = $row['nama'];
	// 			}

	// 			// ambil coa bank
	// 			$this->accounting->select('a.no_perkiraan as no_coa, a.nama as nm_coa');
	// 			$this->accounting->from('coa_master a');
	// 			$this->accounting->where_in('a.no_perkiraan', $bank);
	// 			$coa_bank = $this->accounting->get()->row();

	// 			$debit = $item_payment->jumlah;
	// 			$kredit = str_replace(',', '', $payment_bank);
	// 			$charge = str_replace(',', '', $bank_charge);
	// 			$payment_charge = str_replace(',', '', $payment_bank_charge);
	// 			$informasi = $get_expense->informasi;

	// 			if (!empty($get_expense->pettycash)) {
	// 				$no_jurnal = 1;
	// 				foreach ($detail as $row) {
	// 					$coa       = $row['coa'];
	// 					$nama_coa  = isset($coa_map[$coa]) ? $coa_map[$coa] : null;
	// 					$keterangan = $row['keterangan'];

	// 					$hasil_jurnal .= '<tr>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= date('d/m/Y');
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= 'BUK';
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= $coa;
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td>';
	// 					$hasil_jurnal .= $nama_coa;
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $nama_coa . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td>';
	// 					$hasil_jurnal .= $keterangan;
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="' . $keterangan . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-right">';
	// 					$hasil_jurnal .= number_format($row['total_harga']);
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="' . $row['total_harga'] . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-right">';
	// 					$hasil_jurnal .= '0';
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="0">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '</tr>';

	// 					$no_jurnal++;
	// 				}

	// 				$hasil_jurnal .= '<tr>';

	// 				$hasil_jurnal .= '<td class="text-center">';
	// 				$hasil_jurnal .= date('d/m/Y');
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-center">';
	// 				$hasil_jurnal .= 'BUK';
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-center">';
	// 				$hasil_jurnal .= '7201-01-02';
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="7201-01-02">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td>';
	// 				$hasil_jurnal .= 'Biaya Adm Bank & Buku Cek/Giro';
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="Biaya Adm Bank & Buku Cek/Giro">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td>';
	// 				$hasil_jurnal .= 'Admin Bank';
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="Admin Bank">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-right">';
	// 				$hasil_jurnal .= number_format($charge);
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="' . $charge . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-right">';
	// 				$hasil_jurnal .= '0';
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="0">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '</tr>';
	// 				$no_jurnal++;

	// 				$hasil_jurnal .= '<tr>';

	// 				$hasil_jurnal .= '<td class="text-center">';
	// 				$hasil_jurnal .= date('d/m/Y');
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-center">';
	// 				$hasil_jurnal .= 'BUK';
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-center">';
	// 				$hasil_jurnal .= $coa_bank->no_coa;
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa_bank->no_coa . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td>';
	// 				$hasil_jurnal .= $coa_bank->nm_coa;
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $coa_bank->nm_coa . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td>';
	// 				$hasil_jurnal .= 'Biaya Expense : ' . $item_payment->no_doc;
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="Biaya Expense : ' . $item_payment->no_doc . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-right">';
	// 				$hasil_jurnal .= '0';
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="0">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-right">';
	// 				$hasil_jurnal .= number_format($kredit);
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="' . $kredit . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '</tr>';
	// 				$no_jurnal++;

	// 				$hasil_jurnal .= '<tr>';

	// 				$hasil_jurnal .= '<td class="text-center">';
	// 				$hasil_jurnal .= date('d/m/Y');
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-center">';
	// 				$hasil_jurnal .= 'BUK';
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-center">';
	// 				$hasil_jurnal .= $coa_bank->no_coa;
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa_bank->no_coa . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td>';
	// 				$hasil_jurnal .= $coa_bank->nm_coa;
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $coa_bank->nm_coa . '">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td>';
	// 				$hasil_jurnal .= 'Pembayaran Admin Bank';
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="Pembayaran Admin Bank">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-right">';
	// 				$hasil_jurnal .= '0';
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="0">';
	// 				$hasil_jurnal .= '</td>';

	// 				$hasil_jurnal .= '<td class="text-right">';
	// 				$hasil_jurnal .= number_format($payment_charge);
	// 				$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="' . $payment_charge . '">';
	// 				$hasil_jurnal .= '</td>';


	// 				$hasil_jurnal .= '</tr>';

	// 				$ttl_debit += $debit + $charge;
	// 				$ttl_kredit += $kredit + $payment_charge;
	// 			} else {
	// 				if (!empty($get_expense->exp_inv_po)) {
	// 					$get_inv_po = $this->db->get_where('tr_invoice_po', ['id' => $get_expense->no_doc])->row();
	// 					$get_po = $this->db->get_where('tr_purchase_order', ['no_surat' => $get_inv_po->no_po])->row();
	// 					// $get_top_po = $this->db->get_where('tr_top_po', ['id' => $get_inv_po->id_top])->row();

	// 					if ($get_po->tipe == 'pr depart') {
	// 						$get_detail_po = $this->db->get_where('dt_trans_po', ['no_po' => $get_po->no_po])->row();

	// 						$this->db->select('a.*');
	// 						$this->db->from('rutin_non_planning_header a');
	// 						$this->db->join('rutin_non_planning_detail b', 'b.no_pengajuan = a.no_pengajuan');
	// 						$this->db->where('b.id', $get_detail_po->idpr);
	// 						$get_pr_header = $this->db->get()->row();

	// 						$this->hris->select('a.id as id_comp, a.name as nm_comp');
	// 						$this->hris->from('companies a');
	// 						$this->hris->join('departments b', 'b.company_id = a.id');
	// 						$this->hris->where('b.id', $get_pr_header->id_dept);
	// 						$get_comp = $this->hris->get()->row();

	// 						$this->hris->select('a.id as id_div, a.name as nm_div');
	// 						$this->hris->from('divisions a');
	// 						$this->hris->join('departments b', 'b.division_id = a.id');
	// 						$this->hris->where('b.id', $get_pr_header->id_dept);
	// 						$get_div = $this->hris->get()->row();

	// 						$id_div = (!empty($get_div)) ? $get_div->id_div : '';
	// 						$nm_div = (!empty($get_div)) ? $get_div->nm_div : '';

	// 						if ($get_comp->id_comp == 'COM003' || $get_comp->id_comp == 'COM012') {
	// 							$get_company = $this->consultant->get_where('kons_tr_company', ['id' => '4'])->row();

	// 							$id_company = (!empty($get_company)) ? $get_company->id : '';
	// 							$nm_company = (!empty($get_company)) ? $get_company->nm_company : '';
	// 						}
	// 						if ($get_comp->id_comp == 'COM006') {
	// 							$get_company = $this->consultant->get_where('kons_tr_company', ['id' => '4'])->row();

	// 							$id_company = (!empty($get_company)) ? $get_company->id : '';
	// 							$nm_company = (!empty($get_company)) ? $get_company->nm_company : '';
	// 						}
	// 					} else {
	// 						// ini untuk jurnal pembayaran PO yang masuk ke expense
	// 						$this->accounting->select('a.no_perkiraan as no_coa, a.nama as nm_coa');
	// 						$this->accounting->from('coa_master a');
	// 						$this->accounting->where_in('a.no_perkiraan', $bank);
	// 						$coa_bank = $this->accounting->get()->row();

	// 						$informasi = $get_expense->informasi;

	// 						$no_jurnal = 1;
	// 						//baris ke 1
	// 						$hasil_jurnal .= '<tr>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= date('d/m/Y');
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= 'BUK';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= '2104-01-01';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="2104-01-01">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td>';
	// 						$hasil_jurnal .= 'Hutang Pembelian Belum Ditagih';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="Hutang Pembelian Belum Ditagih">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td>';
	// 						$hasil_jurnal .= $informasi;
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="' . $informasi . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-right">';
	// 						$hasil_jurnal .= number_format($debit);
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="' . $debit . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-right">';
	// 						$hasil_jurnal .= '0';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="0">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '</tr>';
	// 						$no_jurnal++;

	// 						//baris kedua
	// 						$hasil_jurnal .= '<tr>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= date('d/m/Y');
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= 'BUK';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= '7201-01-02';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="7201-01-02">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td>';
	// 						$hasil_jurnal .= 'Biaya Adm Bank & Buku Cek/Giro';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="Biaya Adm Bank & Buku Cek/Giro">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td>';
	// 						$hasil_jurnal .= 'Biaya Admin';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="Biaya Admin">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-right">';
	// 						$hasil_jurnal .= number_format($charge);
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="' . $charge . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-right">';
	// 						$hasil_jurnal .= '0';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="0">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '</tr>';
	// 						$no_jurnal++;

	// 						//baris ketiga
	// 						$hasil_jurnal .= '<tr>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= date('d/m/Y');
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= 'BUK';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= $coa_bank->no_coa;
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa_bank->no_coa . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td>';
	// 						$hasil_jurnal .= $coa_bank->nm_coa;
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $coa_bank->nm_coa . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td>';
	// 						$hasil_jurnal .= $informasi;
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="' . $informasi . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-right">';
	// 						$hasil_jurnal .= '0';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="0">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-right">';
	// 						$hasil_jurnal .= number_format($kredit);
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="' . $kredit . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '</tr>';
	// 						$no_jurnal++;

	// 						//baris keempat
	// 						$hasil_jurnal .= '<tr>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= date('d/m/Y');
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= 'BUK';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= $coa_bank->no_coa;
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa_bank->no_coa . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td>';
	// 						$hasil_jurnal .= $coa_bank->nm_coa;
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $coa_bank->nm_coa . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td>';
	// 						$hasil_jurnal .= 'Pembayaran Biaya Admin';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="Pembayaran Biaya Admin">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-right">';
	// 						$hasil_jurnal .= '0';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="0">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-right">';
	// 						$hasil_jurnal .= number_format($payment_charge);
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="' . $payment_charge . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '</tr>';

	// 						$ttl_debit += $debit + $charge;
	// 						$ttl_kredit += $kredit + $payment_charge;
	// 					}
	// 				} else {
	// 					$no_jurnal = 1;
	// 					foreach ($detail as $row) {
	// 						$coa       = $row['coa'];
	// 						$nama_coa  = isset($coa_map[$coa]) ? $coa_map[$coa] : null;
	// 						$debit_detail = $row['total_harga'];

	// 						$hasil_jurnal .= '<tr>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= date('d/m/Y');
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= 'BUK';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= $coa;
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-center">';
	// 						$hasil_jurnal .= $nama_coa;
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $nama_coa . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td>';
	// 						$hasil_jurnal .= $informasi;
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="' . $informasi . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-right">';
	// 						$hasil_jurnal .= number_format($debit_detail);
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="' . $debit_detail . '">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '<td class="text-right">';
	// 						$hasil_jurnal .= '0';
	// 						$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="0">';
	// 						$hasil_jurnal .= '</td>';

	// 						$hasil_jurnal .= '</tr>';

	// 						$no_jurnal++;
	// 					}

	// 					$hasil_jurnal .= '<tr>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= date('d/m/Y');
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= 'BUK';
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= '7201-01-02';
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="7201-01-02">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= 'Biaya Adm Bank & Buku Cek/Giro';
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="Biaya Adm Bank & Buku Cek/Giro">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td>';
	// 					$hasil_jurnal .= 'Biaya Admin';
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="Biaya Admin">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-right">';
	// 					$hasil_jurnal .= number_format($charge);
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="' . $charge . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-right">';
	// 					$hasil_jurnal .= '0';
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="0">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '</tr>';
	// 					$no_jurnal++;

	// 					// baris sebelum paling bawah
	// 					$hasil_jurnal .= '<tr>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= date('d/m/Y');
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= 'BUK';
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= $coa_bank->no_coa;
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa_bank->no_coa . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= $coa_bank->nm_coa;
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $coa_bank->nm_coa . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td>';
	// 					$hasil_jurnal .= 'Biaya Expense : ' . $item_payment->no_doc;
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="Biaya Expense : ' . $item_payment->no_doc . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-right">';
	// 					$hasil_jurnal .= '0';
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="0">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-right">';
	// 					$hasil_jurnal .= number_format($kredit);
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="' . $kredit . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '</tr>';

	// 					$no_jurnal++;

	// 					// baris sebelum paling bawah
	// 					$hasil_jurnal .= '<tr>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= date('d/m/Y');
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= 'BUK';
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][tipe]" value="BUK">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= $coa_bank->no_coa;
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][coa]" value="' . $coa_bank->no_coa . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-center">';
	// 					$hasil_jurnal .= $coa_bank->nm_coa;
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][nm_coa]" value="' . $coa_bank->nm_coa . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td>';
	// 					$hasil_jurnal .= 'Pembayaran Biaya Admin';
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][keterangan]" value="Pembayaran Biaya Admin">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-right">';
	// 					$hasil_jurnal .= '0';
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][debit]" value="0">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '<td class="text-right">';
	// 					$hasil_jurnal .= number_format($payment_charge);
	// 					$hasil_jurnal .= '<input type="hidden" name="jurnal_ls[' . $no_jurnal . '][kredit]" value="' . $payment_charge . '">';
	// 					$hasil_jurnal .= '</td>';

	// 					$hasil_jurnal .= '</tr>';

	// 					$ttl_debit += $debit + $charge;
	// 					$ttl_kredit += $kredit + $payment_charge;
	// 				}
	// 			}
	// 		}
	// 	endforeach;

	// 	$response = [
	// 		'hasil_jurnal' => $hasil_jurnal,
	// 		'ttl_debit' => $ttl_debit,
	// 		'ttl_kredit' => $ttl_kredit
	// 	];

	// 	echo json_encode($response);
	// }

	public function generate_id_invoice_jurnal($nomor)
	{
		$bulan_roman = int_to_roman(date('m'));
		$tahun2      = date('y');

		$sql = "
				SELECT MAX(no_jurnal) AS maxP
				FROM tr_jurnal
				WHERE no_jurnal LIKE ?
    			";
		$like = "%{$bulan_roman}-{$tahun2}%";

		$row = $this->db->query($sql, [$like])->row_array();

		$angkaUrut2 = $row['maxP'];

		if ($angkaUrut2) {
			$urutan2 = (int) substr($angkaUrut2, 0, 5);
		} else {
			$urutan2 = 0;
		}

		$urutan2 = $urutan2 + $nomor;

		$urut2     = sprintf('%05s', $urutan2);
		$kode_trans = $urut2 . '-AJV-' . $bulan_roman . '-' . $tahun2;

		return $kode_trans;
	}


	public function check_transport_payment($id_payment)
	{
		$this->db->select('a.*');
		$this->db->from('payment_approve a');
		$this->db->join('tr_transport_req b', 'b.no_doc = a.no_doc');
		$this->db->where_in('a.id', $id_payment);
		$get_transport = $this->db->get()->result();

		$result = (!empty($get_transport)) ? 1 : 0;

		return $result;
	}

	public function jurnal_refill_petty_cash($id_payment, $id_bank = null)
	{
		$this->db->select('a.*');
		$this->db->from('payment_approve a');
		$this->db->join('tr_transport_req b', 'b.no_doc = a.no_doc');
		$this->db->join('users c', 'c.nm_lengkap = a.created_by');
		$this->db->where_in('a.id', $id_payment);
		$this->db->group_by('a.id');
		$get_transport_val = $this->db->get()->result();

		return $get_transport_val;
	}

	public function set_jurnal_refill()
	{
		$post = $this->input->post();

		$id_payment = $post['id_payment'];
		$bank = $post['bank'];


		$hasil = '';

		$this->db->select('a.*');
		$this->db->from('payment_approve a');
		$this->db->where_in('a.id', explode(',', $id_payment));
		$get_payment = $this->db->get()->result();

		$ttl_debit = 0;
		$ttl_kredit = 0;

		foreach ($get_payment as $item_payment) {
			// if ($item_payment->tipe == 'transport') {
			// 	$this->db->select('b.title_id');
			// 	$this->db->from('tr_transport_req a');
			// 	$this->db->join('users b', 'b.nm_lengkap = a.created_by');
			// 	$this->db->where('a.no_doc', $item_payment->no_doc);
			// 	$get_check_transport_title_user = $this->db->get()->row();

			// 	$id_divisi = '';
			// 	$nm_divisi = '';

			// 	if ($get_check_transport_title_user->title_id == 'TIT009') {
			// 		$arr_coa_jurnal_refill = ['1010-10-2'];

			// 		$this->hris->select('a.id as id_title, a.name as nm_title');
			// 		$this->hris->from('titles a');
			// 		$this->hris->where('a.id', $get_check_transport_title_user->title_id);
			// 		$get_titles = $this->hris->get()->row();

			// 		$id_divisi = (!empty($get_titles)) ? $get_titles->id_title : '';
			// 		$nm_divisi = (!empty($get_titles)) ? $get_titles->nm_title : '';

			// 		$nm_bank = '';

			// 		if (!empty($bank)) {
			// 			$this->db->select('a.rekening, a.nama, a.coa_bank, b.nama_bank as nm_bank');
			// 			$this->db->from('ms_bank a');
			// 			$this->db->join('list_bank b', 'b.id = a.bank', 'left');
			// 			$this->db->where('a.id', $bank);
			// 			$get_bank = $this->db->get()->row();

			// 			$nm_bank = $get_bank->rekening . ' a/n ' . $get_bank->nm_bank;

			// 			$arr_coa_jurnal_refill[] = $get_bank->coa_bank;
			// 		}

			// 		$this->accounting->select('a.no_perkiraan as no_coa, a.nama as nm_coa');
			// 		$this->accounting->from('coa_master a');
			// 		$this->accounting->where_in('a.no_perkiraan', $arr_coa_jurnal_refill);
			// 		$get_coa_jurnal_refill = $this->accounting->get()->result();

			// 		$no_jurnal = 0;
			// 		foreach ($get_coa_jurnal_refill as $item_coa) {
			// 			$no_jurnal++;

			// 			$debit = 0;
			// 			$kredit = 0;

			// 			$keterangan = 'Refill Pettycash - ' . $item_payment->no_doc;
			// 			if ($item_coa->no_coa == '1010-10-2') {
			// 				$debit = $item_payment->jumlah;
			// 			} else {
			// 				$kredit = $item_payment->jumlah;
			// 				$keterangan = $nm_bank . ' - ' . $item_payment->no_doc;
			// 			}

			// 			$this->consultant->select('a.id, a.nm_company');
			// 			$this->consultant->from('kons_tr_company a');
			// 			$this->consultant->where('a.id', 4);
			// 			$get_company = $this->consultant->get()->row();

			// 			$id_company = (!empty($get_company)) ? $get_company->id : '';
			// 			$nm_company = (!empty($get_company)) ? $get_company->nm_company : '';

			// 			$hasil .= '<tr>';

			// 			$hasil .= '<td class="text-center">';
			// 			$hasil .= date('d F Y');
			// 			$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][tanggal_jurnal]" value="' . date('Y-m-d') . '">';
			// 			$hasil .= '</td>';

			// 			$hasil .= '<td class="text-center">';
			// 			$hasil .= $nm_company;
			// 			$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][id_company]" value="' . $id_company . '">';
			// 			$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][nm_company]" value="' . $nm_company . '">';
			// 			$hasil .= '</td>';

			// 			$hasil .= '<td class="text-center">';
			// 			$hasil .= $nm_divisi;
			// 			$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][id_divisi]" value="' . $id_divisi . '">';
			// 			$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][nm_divisi]" value="' . $nm_divisi . '">';
			// 			$hasil .= '</td>';

			// 			$hasil .= '<td class="text-center">';
			// 			$hasil .= $item_coa->no_coa;
			// 			$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][no_coa]" value="' . $item_coa->no_coa . '">';
			// 			$hasil .= '</td>';

			// 			$hasil .= '<td class="text-center">';
			// 			$hasil .= $item_coa->nm_coa;
			// 			$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][nm_coa]" value="' . $item_coa->nm_coa . '">';
			// 			$hasil .= '</td>';

			// 			$hasil .= '<td class="text-center">';
			// 			$hasil .= $keterangan;
			// 			$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][keterangan]" value="' . $keterangan . '">';
			// 			$hasil .= '</td>';

			// 			$hasil .= '<td class="text-right">';
			// 			$hasil .= number_format($debit);
			// 			$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][debit]" value="' . $debit . '">';
			// 			$hasil .= '</td>';

			// 			$hasil .= '<td class="text-right">';
			// 			$hasil .= number_format($kredit);
			// 			$hasil .= '<input type="hidden" name="jurnal_refill_pettycash[' . $no_jurnal . '][kredit]" value="' . $kredit . '">';
			// 			$hasil .= '</td>';

			// 			$hasil .= '</tr>';

			// 			$ttl_debit += $debit;
			// 			$ttl_kredit += $kredit;
			// 		}
			// 	}
			// }

			if ($item_payment->type == 'expense') {
				if (!empty($get_expense->pettycash)) {
					//isi code nya disini ntar kalo udah disuruh 
				}
			}
		}

		$response = [
			'hasil' => $hasil,
			'ttl_debit' => $ttl_debit,
			'ttl_kredit' => $ttl_kredit
		];

		echo json_encode($response);
	}
}
