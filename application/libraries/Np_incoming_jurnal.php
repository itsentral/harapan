<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Jurnal Incoming Departemen untuk PO Non Product (tr_purchase_order_non_product).
 *
 * Saat barang diterima (Incoming Departemen, kategori 'incoming non rutin'):
 *   Dr COA item PR (fallback COA header PR)   nilai bersih diterima (setelah diskon)
 *      Cr Uang Muka Pembelian                 porsi DP/Progress/Retensi yang sudah di-invoice
 *      Cr Unbill                              sisanya
 *
 * Saat Receive Invoice Incoming, Unbill yang dikredit di sini didebet kembali
 * (lihat get_unbill()) sehingga saldo Unbill menjadi nol.
 *
 * Penanda baris jurnal di jurnaltras: jenis_jurnal = JENIS_JURNAL,
 * no_reff = no_po PO Non Product, no_request = kode_trans incoming.
 */
class Np_incoming_jurnal
{
	const JENIS_JURNAL = 'JVINCNP';

	const COA_UANG_MUKA = '1103-01-01'; // Uang Muka Pembelian
	const COA_UNBILL    = '2101-01-02'; // Unbill

	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();
	}

	/**
	 * Hitung jurnal incoming dari item yang diterima.
	 *
	 * @param array $items [id dt_trans_po_non_product => qty diterima]
	 * @return array ['error' => string|null, 'po' => [no_po => ringkasan], 'lines' => [baris jurnal]]
	 */
	public function hitung(array $items)
	{
		$hasil = ['error' => null, 'po' => [], 'lines' => []];

		$items = array_filter($items, function ($qty) {
			return (float) $qty > 0;
		});
		if (empty($items)) {
			return $hasil;
		}

		$rows = $this->CI->db
			->select('d.id, d.no_po, d.namamaterial, d.hargasatuan, r.coa AS coa_item, h.coa AS coa_header, h.no_pr')
			->from('dt_trans_po_non_product d')
			->join('rutin_non_planning_detail r', 'r.id = d.idpr', 'left')
			->join('rutin_non_planning_header h', 'h.no_pengajuan = r.no_pengajuan', 'left')
			->where_in('d.id', array_keys($items))
			->get()
			->result();

		$per_po = [];
		foreach ($rows as $row) {
			$coa = trim((string) $row->coa_item);
			if ($coa === '') {
				$coa = trim((string) $row->coa_header);
			}
			if ($coa === '') {
				$hasil['error'] = 'COA belum diisi di PR ' . $row->no_pr . ' untuk item "' . $row->namamaterial . '" (COA item maupun COA header kosong).';
				return $hasil;
			}

			$per_po[$row->no_po][] = [
				'coa'   => $coa,
				'nama'  => $row->namamaterial,
				'gross' => (float) $items[$row->id] * (float) $row->hargasatuan,
			];
		}

		foreach ($per_po as $no_po => $lines_item) {
			$po = $this->CI->db
				->select('p.no_po, p.no_surat, p.id_suplier, p.matauang, p.nominal_kurs, p.hargatotal, p.nilai_disc, p.total_ppn, p.total_ppn_persen, s.nama AS nm_supplier')
				->from('tr_purchase_order_non_product p')
				->join('new_supplier s', 's.kode_supplier = p.id_suplier', 'left')
				->where('p.no_po', $no_po)
				->get()
				->row();
			if (empty($po)) {
				continue;
			}

			$kurs = (empty($po->matauang) || strtoupper($po->matauang) == 'IDR') ? 1 : (((float) $po->nominal_kurs > 0) ? (float) $po->nominal_kurs : 1);

			// Diskon header PO dibagi proporsional ke nilai item
			$hargatotal = (float) $po->hargatotal;
			$rasio_disc = ($hargatotal > 0) ? min(1, (float) $po->nilai_disc / $hargatotal) : 0;
			$po_net_idr = ($hargatotal - (float) $po->nilai_disc) * $kurs;

			// Nilai bersih per COA (dibulatkan ke rupiah agar debet = kredit di kolom bigint)
			$per_coa = [];
			foreach ($lines_item as $li) {
				$net = round($li['gross'] * (1 - $rasio_disc) * $kurs);
				if (!isset($per_coa[$li['coa']])) {
					$per_coa[$li['coa']] = ['nilai' => 0, 'nama' => []];
				}
				$per_coa[$li['coa']]['nilai'] += $net;
				$per_coa[$li['coa']]['nama'][] = $li['nama'];
			}
			$received_net = array_sum(array_column($per_coa, 'nilai'));

			// DP / Progress / Retensi yang sudah di-invoice (DPP, IDR) dikurangi yang sudah dikredit di incoming sebelumnya
			$prepaid = (float) $this->CI->db->query("
				SELECT IFNULL(SUM(total_pembelian * IF(curr = 'IDR' OR IFNULL(kurs, 0) <= 0, 1, kurs)), 0) AS nilai
				FROM tr_invoice_po
				WHERE no_po = ? AND id_top IS NOT NULL AND id_top <> ''
			", [$no_po])->row()->nilai;

			$cleared = (float) $this->CI->db->query("
				SELECT IFNULL(SUM(kredit), 0) AS nilai
				FROM jurnaltras
				WHERE jenis_jurnal = ? AND no_perkiraan = ? AND no_reff = ?
			", [self::JENIS_JURNAL, self::COA_UANG_MUKA, $no_po])->row()->nilai;

			$porsi_dp = 0;
			if ($prepaid > 0 && $po_net_idr > 0) {
				$porsi_dp = $prepaid * $received_net / $po_net_idr;
				$porsi_dp = round(max(0, min($porsi_dp, $prepaid - $cleared, $received_net)));
			}

			$unbill = $received_net - $porsi_dp;

			$ppn_persen = (float) $po->total_ppn_persen;
			if ($ppn_persen <= 0 && ($hargatotal - (float) $po->nilai_disc) > 0) {
				$ppn_persen = (float) $po->total_ppn / ($hargatotal - (float) $po->nilai_disc) * 100;
			}

			$hasil['po'][$no_po] = [
				'no_po'       => $no_po,
				'no_surat'    => $po->no_surat,
				'id_supplier' => $po->id_suplier,
				'nm_supplier' => $po->nm_supplier,
				'received'    => $received_net,
				'porsi_dp'    => $porsi_dp,
				'unbill'      => $unbill,
				'ppn_persen'  => $ppn_persen,
			];

			foreach ($per_coa as $coa => $val) {
				$hasil['lines'][] = [
					'no_po'  => $no_po,
					'coa'    => $coa,
					'ket'    => 'Incoming PO ' . $po->no_surat . ' : ' . implode(', ', array_unique($val['nama'])),
					'debet'  => $val['nilai'],
					'kredit' => 0,
				];
			}
			if ($porsi_dp > 0) {
				$hasil['lines'][] = [
					'no_po'  => $no_po,
					'coa'    => self::COA_UANG_MUKA,
					'ket'    => 'Uang Muka PO ' . $po->no_surat,
					'debet'  => 0,
					'kredit' => $porsi_dp,
				];
			}
			if ($unbill > 0) {
				$hasil['lines'][] = [
					'no_po'  => $no_po,
					'coa'    => self::COA_UNBILL,
					'ket'    => 'Unbill PO ' . $po->no_surat,
					'debet'  => 0,
					'kredit' => $unbill,
				];
			}
		}

		return $hasil;
	}

	/**
	 * Posting hasil hitung() ke jurnaltras, jurnal GL, javh, dan kartu hutang (Unbill).
	 * Dipanggil di dalam transaksi database pemanggil.
	 *
	 * @return bool
	 */
	public function post(array $hitung, $kode_trans, $tanggal)
	{
		if (empty($hitung['lines'])) {
			return true;
		}

		$this->CI->load->model('purchase_order_payment/Jurnal_model');

		$tanggal  = date('Y-m-d', strtotime($tanggal));
		$user_id  = $this->CI->auth->user_id();
		$now      = date('Y-m-d H:i:s');
		$Nomor_JV = $this->CI->Jurnal_model->get_Nomor_Jurnal_Sales('101', $tanggal);
		$ket_head = 'Incoming Departemen ' . $kode_trans;

		$total = 0;
		foreach ($hitung['lines'] as $line) {
			$po = $hitung['po'][$line['no_po']];

			$ok = $this->CI->db->insert('jurnaltras', [
				'nomor'        => $Nomor_JV,
				'tanggal'      => $tanggal,
				'tipe'         => 'JV',
				'no_perkiraan' => $line['coa'],
				'keterangan'   => substr($line['ket'] . ' atas ' . $kode_trans, 0, 250),
				'no_reff'      => $line['no_po'],
				'debet'        => $line['debet'],
				'kredit'       => $line['kredit'],
				'no_request'   => $kode_trans,
				'jenis_jurnal' => self::JENIS_JURNAL,
				'nocust'       => $po['id_supplier'],
				'stspos'       => '1',
			]);
			if (!$ok) {
				return false;
			}

			$ok = $this->CI->db->insert(DBACC . '.jurnal', [
				'tipe'         => 'JV',
				'nomor'        => $Nomor_JV,
				'tanggal'      => $tanggal,
				'no_perkiraan' => $line['coa'],
				'keterangan'   => substr($line['ket'] . ' atas ' . $kode_trans, 0, 250),
				'no_reff'      => $po['no_surat'],
				'debet'        => $line['debet'],
				'kredit'       => $line['kredit'],
				'created_by'   => $user_id,
				'created_on'   => $now,
			]);
			if (!$ok) {
				return false;
			}

			$total += $line['debet'];
		}

		$ok = $this->CI->db->insert(DBACC . '.javh', [
			'nomor'      => $Nomor_JV,
			'tgl'        => $tanggal,
			'jml'        => $total,
			'bulan'      => substr($tanggal, 5, 2),
			'tahun'      => substr($tanggal, 0, 4),
			'kdcab'      => '101',
			'jenis'      => 'JV',
			'keterangan' => $ket_head,
			'user_id'    => $user_id,
			'ho_valid'   => '',
		]);
		if (!$ok) {
			return false;
		}

		// Kartu hutang: Unbill per PO (kredit), sama seperti incoming material PO biasa
		foreach ($hitung['po'] as $po) {
			if ($po['unbill'] <= 0) {
				continue;
			}
			$ok = $this->CI->db->insert('tr_kartu_hutang', [
				'tipe'          => 'JV',
				'nomor'         => $Nomor_JV,
				'tanggal'       => $tanggal,
				'no_perkiraan'  => self::COA_UNBILL,
				'keterangan'    => 'Unbill PO ' . $po['no_surat'] . ' atas Incoming ' . $kode_trans,
				'no_reff'       => $po['no_surat'],
				'debet'         => 0,
				'kredit'        => $po['unbill'],
				'id_supplier'   => (string) $po['id_supplier'],
				'nama_supplier' => (string) $po['nm_supplier'],
				'no_request'    => $kode_trans,
			]);
			if (!$ok) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Unbill yang sudah dikredit saat Incoming Departemen, untuk didebet di Receive Invoice.
	 *
	 * @param array $kode_trans daftar kode incoming
	 * @return array ['kode' => [kode_trans yang punya jurnal incoming], 'per_po' => [no_po => ['unbill', 'no_surat', 'ppn_persen']]]
	 */
	public function get_unbill(array $kode_trans)
	{
		$hasil = ['kode' => [], 'per_po' => []];
		$kode_trans = array_values(array_filter(array_map('trim', $kode_trans)));
		if (empty($kode_trans)) {
			return $hasil;
		}

		$rows = $this->CI->db
			->select('j.no_request, j.no_reff AS no_po, j.no_perkiraan, SUM(j.kredit) AS kredit')
			->from('jurnaltras j')
			->where('j.jenis_jurnal', self::JENIS_JURNAL)
			->where_in('j.no_request', $kode_trans)
			->group_by(['j.no_request', 'j.no_reff', 'j.no_perkiraan'])
			->get()
			->result();

		foreach ($rows as $row) {
			$hasil['kode'][$row->no_request] = $row->no_request;
			if ($row->no_perkiraan != self::COA_UNBILL) {
				continue;
			}
			if (!isset($hasil['per_po'][$row->no_po])) {
				$hasil['per_po'][$row->no_po] = ['unbill' => 0, 'no_surat' => '', 'ppn_persen' => 0];
			}
			$hasil['per_po'][$row->no_po]['unbill'] += (float) $row->kredit;
		}

		foreach ($hasil['per_po'] as $no_po => $val) {
			$po = $this->CI->db->select('no_surat, hargatotal, nilai_disc, total_ppn, total_ppn_persen')->get_where('tr_purchase_order_non_product', ['no_po' => $no_po])->row();
			if (empty($po)) {
				continue;
			}
			$ppn_persen = (float) $po->total_ppn_persen;
			$dpp_po = (float) $po->hargatotal - (float) $po->nilai_disc;
			if ($ppn_persen <= 0 && $dpp_po > 0) {
				$ppn_persen = (float) $po->total_ppn / $dpp_po * 100;
			}
			$hasil['per_po'][$no_po]['no_surat'] = $po->no_surat;
			$hasil['per_po'][$no_po]['ppn_persen'] = $ppn_persen;
		}

		$hasil['kode'] = array_values($hasil['kode']);
		return $hasil;
	}
}
