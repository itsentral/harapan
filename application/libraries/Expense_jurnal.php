<?php defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Jurnal Expense Report berdasarkan Kasbon (pertanggungjawaban kasbon).
 *
 * Mode (konstanta EXPENSE_KASBON_MODE di application/config/constants.php):
 *  - 'verifikasi' (Alternatif 1): sisa lebih kasbon lewat Pengembalian Expense (diverifikasi),
 *                                 lebih expense lewat Hutang Expense -> Request Payment -> Pembayaran.
 *  - 'langsung'   (Alternatif 2): sisa langsung dijurnal ke Bank saat approve, tanpa verifikasi/request payment.
 *
 * Bentuk data dokumen (tr_expense_detail):
 *  - baris kasbon   : id_kasbon terisi, kasbon = nilai kasbon, expense = 0
 *  - baris realisasi: id_kasbon kosong, expense = nilai realisasi
 *  - kedua baris ditandai id_pr_detail (dibuat oleh form Expense Report kasbon)
 */
class Expense_jurnal
{
	const MODE_VERIFIKASI = 'verifikasi';
	const MODE_LANGSUNG = 'langsung';

	const COA_HUTANG_EXPENSE = '2104-01-04';
	const NM_HUTANG_EXPENSE = 'Hutang Expense';

	const COA_PIUTANG_LEBIH_KASBON = '1102-01-06';
	const NM_PIUTANG_LEBIH_KASBON = 'Piutang Kelebihan Kasbon';

	protected $CI;

	public function __construct()
	{
		$this->CI = &get_instance();
	}

	public function mode()
	{
		$mode = defined('EXPENSE_KASBON_MODE') ? EXPENSE_KASBON_MODE : self::MODE_VERIFIKASI;

		return ($mode === self::MODE_LANGSUNG) ? self::MODE_LANGSUNG : self::MODE_VERIFIKASI;
	}

	// daftar rekening bank (sama dengan form pembayaran)
	public function bank_options()
	{
		$this->CI->db->select('a.no_perkiraan, a.nama');
		$this->CI->db->from(DBACC . '.coa_master a');
		$this->CI->db->like('a.no_perkiraan', '1101-02', 'both');
		$this->CI->db->where('a.level', 5);
		$this->CI->db->order_by('a.no_perkiraan', 'asc');

		$options = [];
		foreach ($this->CI->db->get()->result() as $row) {
			$options[$row->no_perkiraan] = $row->no_perkiraan . ' - ' . $row->nama;
		}

		return $options;
	}

	// dokumen hasil form Expense Report kasbon?
	public function is_report_expense($expense)
	{
		if (empty($expense) || empty($expense->id_kasbon) || !empty($expense->pettycash)) {
			return false;
		}
		if (!$this->CI->db->field_exists('id_pr_detail', 'tr_expense_detail')) {
			return false;
		}

		$count = $this->CI->db->where('no_doc', $expense->no_doc)->where('id_pr_detail IS NOT NULL', null, false)->count_all_results('tr_expense_detail');

		return $count > 0;
	}

	public function coa_name($coa, $default = '')
	{
		$row = $this->CI->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $coa])->row();

		return !empty($row) ? $row->nama : $default;
	}

	/**
	 * Susun baris jurnal saat approve Expense Report kasbon (fungsi murni, tanpa akses database).
	 *
	 * @param array  $details     baris tr_expense_detail (array asosiatif)
	 * @param string $kasbon_coa  COA Piutang Kasbon milik kasbon
	 * @param string $mode        verifikasi | langsung
	 * @param string $bank_coa    rekening bank (wajib pada mode langsung bila ada selisih)
	 * @param string $no_doc      nomor dokumen expense
	 * @param string $no_kasbon   nomor kasbon
	 * @return array ['lines' => [...], 'total_kasbon' => x, 'total_expense' => y]
	 */
	public function build_approval_lines(array $details, $kasbon_coa, $mode, $bank_coa, $no_doc, $no_kasbon)
	{
		$total_kasbon = 0;
		$total_expense = 0;
		$expense_rows = [];
		foreach ($details as $detail) {
			if (!empty($detail['id_kasbon'])) {
				$total_kasbon += (float) $detail['kasbon'];
			} elseif ((float) $detail['expense'] > 0) {
				$total_expense += (float) $detail['expense'];
				$expense_rows[] = $detail;
			}
		}
		$total_kasbon = round($total_kasbon, 2);
		$total_expense = round($total_expense, 2);
		$selisih = round($total_kasbon - $total_expense, 2);

		$lines = [];

		// Debit: realisasi per item (COA expense item)
		foreach ($expense_rows as $row) {
			if (empty($row['coa'])) {
				throw new Exception('COA expense belum diisi pada item: ' . (isset($row['deskripsi']) ? $row['deskripsi'] : '-'));
			}
			$lines[] = [
				'coa' => $row['coa'],
				'debit' => (float) $row['expense'],
				'kredit' => 0,
				'keterangan' => 'Realisasi Kasbon ' . $no_kasbon . ' - ' . $no_doc . (!empty($row['deskripsi']) ? ' - ' . $row['deskripsi'] : '')
			];
		}

		// Lebih kasbon (mode verifikasi): sisa dipindahkan dari Piutang Kasbon ke Piutang Kelebihan Kasbon sampai dikembalikan
		if ($selisih > 0 && $mode !== self::MODE_LANGSUNG) {
			$lines[] = [
				'coa' => self::COA_PIUTANG_LEBIH_KASBON,
				'debit' => $selisih,
				'kredit' => 0,
				'keterangan' => 'Piutang Kelebihan Kasbon (Menunggu Pengembalian ke Rekening Perusahaan) ' . $no_kasbon . ' - ' . $no_doc
			];
		}

		// Kredit: Piutang Kasbon sebesar kasbon penuh
		$kredit_piutang = $total_kasbon;
		if ($kredit_piutang > 0) {
			if (empty($kasbon_coa)) {
				throw new Exception('COA Piutang Kasbon pada kasbon ' . $no_kasbon . ' belum diisi.');
			}
			$lines[] = [
				'coa' => $kasbon_coa,
				'debit' => 0,
				'kredit' => $kredit_piutang,
				'keterangan' => 'Pertanggungjawaban Kasbon ' . $no_kasbon . ' - ' . $no_doc
			];
		}

		if ($selisih < 0) {
			// Lebih expense: perusahaan harus mengganti ke karyawan
			$lebih = abs($selisih);
			if ($mode === self::MODE_LANGSUNG) {
				if (empty($bank_coa)) {
					throw new Exception('Rekening bank pembayaran reimburse belum dipilih.');
				}
				$lines[] = [
					'coa' => $bank_coa,
					'debit' => 0,
					'kredit' => $lebih,
					'keterangan' => 'Pembayaran Reimburse Lebih Expense ' . $no_doc
				];
			} else {
				$lines[] = [
					'coa' => self::COA_HUTANG_EXPENSE,
					'debit' => 0,
					'kredit' => $lebih,
					'keterangan' => 'Lebih Expense (Reimburse Kantor ke Karyawan) - ' . $no_doc
				];
			}
		} elseif ($selisih > 0 && $mode === self::MODE_LANGSUNG) {
			// Lebih kasbon: uang sisa langsung masuk bank
			if (empty($bank_coa)) {
				throw new Exception('Rekening bank penerima pengembalian belum dipilih.');
			}
			$lines[] = [
				'coa' => $bank_coa,
				'debit' => $selisih,
				'kredit' => 0,
				'keterangan' => 'Penerimaan Pengembalian Kelebihan Kasbon ' . $no_kasbon . ' - ' . $no_doc
			];
		}

		return [
			'lines' => $lines,
			'total_kasbon' => $total_kasbon,
			'total_expense' => $total_expense,
			'selisih' => $selisih
		];
	}

	// Jurnal saat approve Expense Report kasbon
	public function post_approval($expense, $kasbon)
	{
		if ($this->exists($expense->no_doc, 'Expense Report')) {
			throw new Exception('Jurnal Expense Report ' . $expense->no_doc . ' sudah ada.');
		}

		$details = $this->CI->db->get_where('tr_expense_detail', ['no_doc' => $expense->no_doc])->result_array();
		$bank_coa = !empty($expense->transfer_coa_bank) ? $expense->transfer_coa_bank : '';

		$built = $this->build_approval_lines($details, !empty($kasbon->coa) ? $kasbon->coa : '', $this->mode(), $bank_coa, $expense->no_doc, $expense->id_kasbon);
		$tgl = !empty($expense->tgl_doc) ? $expense->tgl_doc : date('Y-m-d');

		$this->post($expense->no_doc, 'Expense Report', 'JV', 'AJV', $tgl, $built['lines'], 'Expense Report ' . $expense->no_doc, $expense->departement);

		return $built;
	}

	// Baris jurnal pengembalian lebih kasbon: Dr Bank / Cr Piutang Kelebihan Kasbon (dipakai posting dan tampilan informasi jurnal)
	public function build_return_lines($expense, $return)
	{
		$bank_coa = $return->transfer_coa_bank;
		$amount = round((float) $return->transfer_jumlah, 2);
		if (empty($bank_coa)) {
			throw new Exception('Rekening bank pengembalian belum diisi.');
		}
		if ($amount <= 0) {
			throw new Exception('Nominal pengembalian tidak valid.');
		}

		return [
			[
				'coa' => $bank_coa,
				'debit' => $amount,
				'kredit' => 0,
				'keterangan' => 'Penerimaan Pengembalian Kelebihan Kasbon ' . $expense->id_kasbon . ' - ' . $expense->no_doc
			],
			[
				'coa' => self::COA_PIUTANG_LEBIH_KASBON,
				'debit' => 0,
				'kredit' => $amount,
				'keterangan' => 'Pengembalian Kelebihan Kasbon ' . $expense->id_kasbon . ' - ' . $expense->no_doc
			]
		];
	}

	// Jurnal saat pengembalian lebih kasbon disetujui: Dr Bank / Cr Piutang Kelebihan Kasbon
	public function post_return($expense, $kasbon, $return)
	{
		$lines = $this->build_return_lines($expense, $return);
		$tgl = !empty($return->transfer_tanggal) ? $return->transfer_tanggal : date('Y-m-d');

		return $this->post($expense->no_doc, 'Pengembalian Kasbon', 'BUM', 'BUM', $tgl, $lines, 'Pengembalian Kasbon ' . $expense->no_doc, $expense->departement);
	}

	protected function default_coa_name($coa)
	{
		if ($coa === self::COA_HUTANG_EXPENSE) {
			return self::NM_HUTANG_EXPENSE;
		}
		if ($coa === self::COA_PIUTANG_LEBIH_KASBON) {
			return self::NM_PIUTANG_LEBIH_KASBON;
		}

		return '';
	}

	protected function exists($no_transaksi, $jenis)
	{
		return $this->CI->db->where('no_transaksi', $no_transaksi)->where('jenis_transaksi', $jenis)->count_all_results('tr_jurnal') > 0;
	}

	protected function roman($month)
	{
		$map = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];

		return $map[(int) $month];
	}

	/**
	 * Simpan jurnal ke tr_jurnal + GL (jurnal & japh). Harus dipanggil di dalam transaksi database caller.
	 * Lempar Exception bila gagal / tidak balance.
	 */
	protected function post($no_transaksi, $jenis_transaksi, $tipe, $kode, $tgl, array $lines, $note, $departement)
	{
		// validasi balance (dalam rupiah)
		$debit = 0;
		$kredit = 0;
		foreach ($lines as $line) {
			$d = (int) round((float) $line['debit']);
			$k = (int) round((float) $line['kredit']);
			if ($d < 0 || $k < 0) {
				throw new Exception('Nominal jurnal tidak valid.');
			}
			$debit += $d;
			$kredit += $k;
		}
		if ($debit <= 0 || $debit !== $kredit) {
			throw new Exception('Jurnal tidak balance (debit ' . number_format($debit) . ' / kredit ' . number_format($kredit) . ').');
		}

		$db = $this->CI->db;
		$lock = $db->query('SELECT GET_LOCK(?, 10) AS ok', ['expense_jurnal_number']);
		$lock = $lock ? $lock->row() : null;
		if (empty($lock) || (int) $lock->ok !== 1) {
			throw new Exception('Pembuatan nomor jurnal sedang digunakan proses lain. Coba lagi.');
		}

		$nomor_gl = '';
		$counter_taken = false; // JV: nomorJC sudah dinaikkan saat nomor diambil (sama seperti Jurnal_model::get_Nomor_Jurnal_Sales)
		try {
			$yy = date('y', strtotime($tgl));
			$mm = $this->roman(date('n', strtotime($tgl)));

			// nomor tr_jurnal: NNNNN-AJV-{bulan romawi}-{yy}
			$suffix = '-' . $kode . '-' . $mm . '-' . $yy;
			$max = $db->query('SELECT MAX(no_jurnal) AS maxp FROM tr_jurnal WHERE no_jurnal LIKE ?', ['%' . $suffix])->row();
			$urut = (!empty($max) && !empty($max->maxp)) ? ((int) substr($max->maxp, 0, 5)) + 1 : 1;
			$no_jurnal = sprintf('%05d', $urut) . $suffix;

			// nomor GL mengikuti modul surat jalan / invoice: counter di pastibisa_tb_cabang (nocab 101)
			$cab = $db->query('SELECT subcab, nomorJC, nobum FROM ' . DBACC . ".pastibisa_tb_cabang WHERE nocab = '101'")->row();
			if (empty($cab)) {
				throw new Exception('Data cabang 101 pada pastibisa_tb_cabang tidak ditemukan.');
			}
			if ($tipe === 'BUM') {
				// get_Nomor_Jurnal_BUM: 101BM{yy}{nobum+1}
				$nomor_gl = '101BM' . $yy . str_pad((int) $cab->nobum + 1, 5, '0', STR_PAD_LEFT);
			} else {
				// get_Nomor_Jurnal_Sales: 101-{subcab}JV{yy}{nomorJC+1}; counter naik saat nomor diambil
				$nomor_gl = '101-' . $cab->subcab . 'JV' . $yy . str_pad((int) $cab->nomorJC + 1, 5, '0', STR_PAD_LEFT);
				$db->query('UPDATE ' . DBACC . ".pastibisa_tb_cabang SET nomorJC=(nomorJC + 1), lastupdate=? WHERE nocab='101'", [date('Y-m-d')]);
				$counter_taken = true;
			}

			$user_id = $this->CI->auth->user_id();
			$now = date('Y-m-d H:i:s');

			$rows_tr = [];
			$rows_gl = [];
			foreach ($lines as $line) {
				$nm_coa = $this->coa_name($line['coa'], $this->default_coa_name($line['coa']));
				$d = (int) round((float) $line['debit']);
				$k = (int) round((float) $line['kredit']);

				$rows_tr[] = [
					'no_jurnal' => $no_jurnal,
					'tgl_jurnal' => $tgl,
					'tipe' => $tipe,
					'coa' => $line['coa'],
					'nm_coa' => $nm_coa,
					'debit' => $d,
					'kredit' => $k,
					'keterangan' => $line['keterangan'],
					'sts' => '1',
					'no_transaksi' => $no_transaksi,
					'jenis_transaksi' => $jenis_transaksi,
					'id_divisi' => $departement,
					'nm_divisi' => $departement,
					'created_by' => $user_id,
					'created_date' => $now
				];

				$rows_gl[] = [
					'tipe' => $tipe,
					'nomor' => $nomor_gl,
					'tanggal' => $tgl,
					'no_perkiraan' => $line['coa'],
					'keterangan' => substr($line['keterangan'], 0, 350),
					'no_reff' => $no_transaksi,
					'debet' => $d,
					'kredit' => $k,
					'created_by' => $user_id,
					'created_on' => $now
				];
			}

			// tr_jurnal (InnoDB) lebih dulu: ikut rollback transaksi caller bila gagal
			if (!$db->insert_batch('tr_jurnal', $rows_tr)) {
				throw new Exception('Gagal menyimpan jurnal.');
			}

			// Tabel GL (jurnal, javh, jarh) bertipe MyISAM sehingga tidak bisa di-rollback.
			// Karena itu diposting paling akhir, dan dihapus kembali bila ada langkah GL yang gagal.
			try {
				foreach ($rows_gl as $row_gl) {
					if (!$db->insert(DBACC . '.jurnal', $row_gl)) {
						throw new Exception('Gagal menyimpan jurnal GL.');
					}
				}

				if ($tipe === 'BUM') {
					// header Bank Masuk: jarh (seperti Jurnal_fn)
					$ok = $db->insert(DBACC . '.jarh', [
						'nomor' => $nomor_gl,
						'kd_pembayaran' => $no_transaksi,
						'tgl' => $tgl,
						'jml' => $debit,
						'kdcab' => '101',
						'jenis_reff' => $no_transaksi,
						'no_reff' => $no_transaksi,
						'customer' => '-',
						'terima_dari' => '-',
						'jenis_ar' => 'V',
						'note' => substr($note, 0, 350),
						'valid' => $user_id,
						'tgl_valid' => $tgl,
						'user_id' => $user_id,
						'tgl_invoice' => $tgl,
						'ho_valid' => '',
						'batal' => '0'
					]);
				} else {
					// header JV: javh (seperti surat jalan / invoice)
					$ok = $db->insert(DBACC . '.javh', [
						'nomor' => $nomor_gl,
						'tgl' => $tgl,
						'jml' => $debit,
						'koreksi_no' => '-',
						'kdcab' => '101',
						'jenis' => 'JV',
						'keterangan' => substr($note, 0, 350),
						'bulan' => date('m', strtotime($tgl)),
						'tahun' => date('Y', strtotime($tgl)),
						'user_id' => $user_id,
						'memo' => $no_transaksi,
						'tgl_jvkoreksi' => $tgl,
						'ho_valid' => ''
					]);
				}
				if (!$ok) {
					throw new Exception('Gagal menyimpan header jurnal GL.');
				}

				// naikkan counter (seperti surat jalan / invoice: UPDATE manual setelah jurnal tersimpan)
				if ($tipe === 'BUM') {
					$ok = $db->query('UPDATE ' . DBACC . ".pastibisa_tb_cabang SET nobum=nobum + 1 WHERE nocab='101'");
				} else {
					$ok = $db->query('UPDATE ' . DBACC . ".pastibisa_tb_cabang SET nomorJC=nomorJC + 1 WHERE nocab='101'");
				}
				if (!$ok) {
					throw new Exception('Gagal memperbarui nomor urut jurnal.');
				}
			} catch (Exception $e) {
				$db->delete(DBACC . '.jurnal', ['nomor' => $nomor_gl, 'tipe' => $tipe]);
				$db->delete(DBACC . ($tipe === 'BUM' ? '.jarh' : '.javh'), ['nomor' => $nomor_gl]);
				throw $e;
			}
		} catch (Exception $e) {
			if ($counter_taken) {
				// kembalikan nomor yang sudah diambil agar tidak ada lompatan akibat kegagalan
				$db->query('UPDATE ' . DBACC . ".pastibisa_tb_cabang SET nomorJC=nomorJC - 1 WHERE nocab='101'");
			}
			throw $e;
		} finally {
			$db->query('SELECT RELEASE_LOCK(?)', ['expense_jurnal_number']);
		}

		return ['no_jurnal' => $no_jurnal, 'nomor_gl' => $nomor_gl];
	}
}
