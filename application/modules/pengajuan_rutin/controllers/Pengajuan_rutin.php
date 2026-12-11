<?php

if (!defined('BASEPATH')) {
	exit('No direct script access allowed');
}

/*
 * @author Harboens
 * @copyright Copyright (c) 2020
 *
 * This is controller for Pengajuan Rutin
 *
 * Pembayaran Periodik per item: 1 batch (tr_pengajuan_rutin, BP-YYMM-NNN) berisi
 * beberapa item (tr_pengajuan_rutin_detail, PI-YYYY-NNNNN) yang di-approve atau
 * reject sendiri-sendiri, sehingga satu batch bisa Partially Approved.
 *
 * Catatan kolom: approval per item memakai d.item_status. Kolom d.status yang sudah
 * ada adalah siklus pembayaran (dibaca request_payment dan expense) dan tidak
 * disentuh dari modul ini.
 */

class Pengajuan_rutin extends Admin_Controller
{
	//Permission
	protected $viewPermission 	= 'Pengajuan_Pembayaran_Rutin.View';
	protected $addPermission  	= 'Pengajuan_Pembayaran_Rutin.Add';
	protected $managePermission = 'Pengajuan_Pembayaran_Rutin.Manage';
	protected $deletePermission = 'Pengajuan_Pembayaran_Rutin.Delete';
	protected $approvalViewPermission   = 'Approval_Pengajuan_Pembayaran_Rutin.View';
	protected $approvalManagePermission = 'Approval_Pengajuan_Pembayaran_Rutin.Manage';

	protected $waktu;

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('All/All_model', 'Pengajuan_rutin/Pengajuan_rutin_model'));
		$this->load->helper('periodik');
		$this->template->title('Master Pembayaran Rutin');
		$this->template->page_icon('fa fa-cubes');
		date_default_timezone_set('Asia/Bangkok');
		$this->waktu = array("bulan" => "bulan", "tahun" => "tahun");
	}

	/* ----------------------------- Pencatatan ----------------------------- */

	/** false begitu ada satu query yang gagal, dipakai untuk membedakan "data kosong" dari "query error". */
	private $auditQueriesOk = true;

	/** Tandai hasil query; mengembalikan $result apa adanya supaya bisa dipakai inline. */
	private function auditObserve($result, $connection = null)
	{
		if ($result === false || $result === null) {
			$this->auditQueriesOk = false;
		}
		return $result;
	}

	private function logAktifitas($permission, $kode, $keterangan, $status, $jumlah = 1)
	{
		simpan_aktifitas($permission, $kode, $keterangan, $jumlah, $this->db->last_query(), $status ? 1 : 0);
	}

	/* ------------------------------- Konteks ------------------------------- */

	private function currentUserName()
	{
		return method_exists($this->auth, 'user_name') ? (string) $this->auth->user_name() : '';
	}

	/** Departemen user. harapan85 menyimpannya langsung di session, tidak perlu join ke HRIS. */
	public function get_user_department()
	{
		$dept = method_exists($this->auth, 'department_id') ? $this->auth->department_id() : '';
		return $dept !== '' ? $dept : null;
	}

	/** Menyimpan/mengubah batch: izin Add atau Manage. */
	private function requireWrite()
	{
		if (!has_permission($this->addPermission) && !has_permission($this->managePermission)) {
			$this->auth->restrict($this->addPermission);
		}
	}

	private function isAdmin()
	{
		return method_exists($this->auth, 'is_admin') ? (bool) $this->auth->is_admin() : false;
	}

	/** Departemen yang boleh dilihat user: admin semua, selain itu hanya departemennya sendiri. */
	private function allowedDept()
	{
		return $this->isAdmin() ? null : (string) $this->get_user_department();
	}

	private function deptNames()
	{
		$names = $this->All_model->GetDeptCombo();
		return is_array($names) ? $names : array();
	}

	/** Periode yang bisa dipilih di form: bulan ini dan dua bulan berikutnya. */
	private function periodOptions()
	{
		$out = array();
		for ($i = 0; $i < 3; $i++) {
			$t = strtotime(date('Y-m-01') . " +$i month");
			$out[date('Y-m', $t)] = $this->monthLabel(date('Y-m', $t));
		}
		return $out;
	}

	private function monthLabel($ym)
	{
		$bulan = array('Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
		return $bulan[(int) substr($ym, 5, 2) - 1] . ' ' . substr($ym, 0, 4);
	}

	private function validPeriode($p)
	{
		return is_string($p) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p) === 1;
	}

	/** Baris form per master budget untuk satu departemen dan periode. */
	private function buildFormRows($dept, $periode, $batch = null)
	{
		$masters = $this->Pengajuan_rutin_model->GetMasterWithItems($dept, $batch ? $batch['no'] : null);
		$this->auditObserve($masters);
		$masters = is_array($masters) ? $masters : array(); // pembacaan gagal: form kosong, galat tercatat di log
		$mine = array();
		if ($batch) {
			foreach ($batch['items'] as $it) {
				$mine[$it['id_budget']] = $it;
			}
		}
		$rows = array();
		$hidden = $locked = array();
		usort($masters, function ($a, $b) { return strcmp((string) $a['nama'], (string) $b['nama']); });
		foreach ($masters as $m) {
			$st = Periodik_logic::state($m, $m['items'], $periode);
			$m['nm'] = $m['nama'];
			$row = array('m' => $m, 'st' => $st, 'tag' => Periodik_logic::masa_tag($st), 'mine' => isset($mine[$m['id']]) ? $mine[$m['id']] : null);
			$lastBank = $row['mine'] ? null : $this->Pengajuan_rutin_model->GetLastBank($m['id']);
			$row['bank'] = $row['mine'] ? array('bank_id' => $row['mine']['bank_id'], 'accnumber' => $row['mine']['accnumber'], 'accname' => $row['mine']['accname'])
				: array('bank_id' => $lastBank ? $lastBank->bank_id : '', 'accnumber' => $lastBank ? $lastBank->accnumber : '', 'accname' => $lastBank ? $lastBank->accname : '');
			if (in_array($st['state'], array('off', 'done', 'closed'), true) && !$row['mine']) {
				$hidden[] = $row;
			} elseif ($st['state'] === 'lock' && !$row['mine']) {
				$locked[] = $row; // sudah diajukan di periode ini: ditaruh di bawah supaya item yang bisa diajukan tampil dulu
			} else {
				$rows[] = $row;
			}
		}
		return array(array_merge($rows, $locked), $hidden);
	}

	/* -------------------------------- Daftar -------------------------------- */

	public function index()
	{
		$user_dept = $this->get_user_department();
		$dept = $this->allowedDept();
		$counts = $this->Pengajuan_rutin_model->CountBatchViews($dept);
		$this->auditObserve($counts);
		$this->template->set('counts', is_array($counts) ? $counts : array('wait' => 0, 'rec' => 0));
		$this->template->set('dd_items', json_encode($this->departmentChoices($dept), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
		$this->template->set('can_add', has_permission($this->addPermission));
		$this->template->set('can_manage', has_permission($this->managePermission));
		$this->template->set('can_delete', has_permission($this->deletePermission));
		$this->template->set('is_admin', $this->isAdmin());
		$this->template->set('user_dept', $user_dept);
		$this->template->title('Pengajuan Pembayaran Periodik');
		$this->template->render('list');
	}

	/** Sumber data DataTables serverside halaman index: view wait|rec, mode batch|item. */
	public function data_list()
	{
		$in = $this->input->post();
		$view = ($in['view'] ?? '') === 'rec' ? 'rec' : 'wait';
		$mode = ($in['mode'] ?? '') === 'item' ? 'item' : 'batch';
		$filter = (string) ($in['filter'] ?? 'all');
		$search = trim((string) ($in['search']['value'] ?? ''));
		$start = (int) ($in['start'] ?? 0);
		$res = $this->Pengajuan_rutin_model->ListPage($this->allowedDept(), $view, $mode, $filter, $search, $start, (int) ($in['length'] ?? 10));
		$this->auditObserve($res);
		$out = array('draw' => (int) ($in['draw'] ?? 0), 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => array());
		if (is_array($res)) {
			$out['recordsTotal'] = $res[0];
			$out['recordsFiltered'] = $res[1];
			$out['data'] = $mode === 'item' ? $this->itemRows($res[2], $view) : $this->batchRows($res[2], $view, $start);
		} else {
			$out['error'] = 'Terjadi kesalahan. Silakan coba lagi.';
			$this->logAktifitas($this->viewPermission, 'ListData', 'GAGAL, memuat daftar pengajuan rutin', 0);
		}
		$this->jsonOut($out);
	}

	private function esc($v)
	{
		return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
	}

	private function batchRows(array $batches, $view, $start)
	{
		$names = $this->deptNames();
		$canEdit = has_permission($this->addPermission) || has_permission($this->managePermission);
		$canDelete = has_permission($this->deletePermission);
		$rows = array();
		foreach ($batches as $ix => $b) {
			$letters = array_column($b['items'], 'status');
			list($k, $t) = Periodik_logic::batch_status($letters);
			$status = '<span class="pill ' . $this->esc($k) . '">' . $this->esc($t) . '</span>';
			$actions = '<button type="button" class="btn c sm" data-view="' . (int) $b['id'] . '">Lihat</button>';
			if ($view === 'wait') {
				if ($canEdit) { $actions .= ' <a class="btn o sm" href="' . base_url('pengajuan_rutin/edit/' . (int) $b['id']) . '" style="text-decoration:none">Edit</a>'; }
				if ($canDelete) { $actions .= ' <button type="button" class="btn r sm" data-del="' . $this->esc($b['no']) . '" data-count="' . count($b['items']) . '">Hapus</button>'; }
			} elseif ($k === 'P' || $k === 'R') {
				$c = array_count_values($letters);
				$status .= '<span class="sub">' . (int) ($c['A'] ?? 0) . ' approved, ' . (int) ($c['R'] ?? 0) . ' rejected</span>';
			}
			$list = '<ol class="items">';
			foreach ($b['items'] as $i) { $list .= '<li>' . $this->esc($i['desc']) . '</li>'; }
			$rows[] = array(
				'DT_RowAttr' => array('data-batch' => $b['no']),
				$start + $ix + 1,
				$this->esc(isset($names[$b['dept']]) ? $names[$b['dept']] : $b['dept']),
				$this->esc($b['no']),
				$list . '</ol>',
				number_format((float) array_sum(array_column($b['items'], 'nominal')), 0, ',', '.'),
				'<span style="white-space:nowrap">' . $this->esc(Periodik_logic::fdate($b['date'])) . '</span>',
				$status,
				'<span style="white-space:nowrap">' . $actions . '</span>',
			);
		}
		return $rows;
	}

	private function itemRows(array $pairs, $view)
	{
		$names = $this->deptNames();
		$rp = $this->Pengajuan_rutin_model->GetRpStates(array_column(array_column($pairs, 'item'), 'no_item'));
		$rows = array();
		foreach ($pairs as $p) {
			$b = $p['batch'];
			$i = $p['item'];
			$no = $this->esc($i['no_item']) . ($i['ref'] !== '' ? '<span class="ref" style="display:block">Revisi dari ' . $this->esc($i['ref']) . '</span>' : '')
				. ($view === 'wait' && $i['resub'] !== '' ? '<span class="ref" style="display:block">Diajukan ulang di ' . $this->esc($i['resub']) . '</span>' : '');
			$row = array(
				'DT_RowAttr' => array('data-batch' => $b['no']),
				$no,
				'<span style="white-space:nowrap">' . $this->esc($b['no']) . '</span>',
				'<span style="white-space:nowrap">' . $this->esc(isset($names[$b['dept']]) ? $names[$b['dept']] : $b['dept']) . '</span>',
				$this->esc($i['desc']),
				number_format((float) $i['nominal'], 0, ',', '.'),
			);
			if ($view === 'wait') { $row[] = $this->esc($i['ket']); }
			$row[] = Periodik_logic::steps_html($i, isset($rp[$i['no_item']]) ? $rp[$i['no_item']] : null);
			$rows[] = $row;
		}
		return $rows;
	}

	/** Pilihan departemen pada tombol + New: hanya departemen yang punya budget yang bisa dipilih. */
	private function departmentChoices($onlyDept)
	{
		$names = $this->deptNames();
		$periode = date('Y-m');
		$label = $this->monthLabel($periode);
		$q = $this->db->distinct()->select('departement')->get('ms_budget_rutin');
		$this->auditObserve($q);
		$withBudget = array();
		foreach ($q ? $q->result() : array() as $r) {
			$withBudget[(string) $r->departement] = true;
		}
		$out = array();
		foreach ($names as $id => $name) {
			if ($id === '' || ($onlyDept !== null && (string) $id !== (string) $onlyDept)) {
				continue;
			}
			if (empty($withBudget[(string) $id])) {
				$out[] = array('id' => (string) $id, 'name' => $name, 'sub' => 'Belum ada budget aktif. Buat dulu di Budget Pembayaran Periodik', 'disabled' => true);
				continue;
			}
			list($rows) = $this->buildFormRows($id, $periode);
			$open = 0;
			foreach ($rows as $r) {
				$open += in_array($r['st']['state'], array('free', 'back'), true) ? 1 : 0;
			}
			$out[] = array('id' => (string) $id, 'name' => $name, 'disabled' => false,
				'sub' => $open > 0 ? $open . ' item bisa diajukan untuk ' . $label : 'Semua item sudah diajukan untuk ' . $label);
		}
		return $out;
	}

	/* --------------------------------- Form --------------------------------- */

	public function create($key = '')
	{
		$this->auth->restrict($this->addPermission);
		$user_dept = $this->get_user_department();

		if (!$this->isAdmin()) {
			if (empty($user_dept)) {
				$this->template->set_message("Departemen akun Anda belum disetting. Silakan hubungi Administrator.", 'error');
				$this->logAktifitas($this->addPermission, 'NewData', 'GAGAL, buka form pengajuan rutin: departemen akun belum disetting', 0);
				redirect('pengajuan_rutin');
				return;
			}
			$key = $user_dept;
		}
		$periode = $this->input->get('periode');
		$periodOptions = $this->periodOptions();
		$periode = isset($periodOptions[$periode]) ? $periode : key($periodOptions);

		list($rows, $hidden) = $this->buildFormRows($key, $periode);
		$names = $this->deptNames();
		$this->template->set('type', 'add');
		$this->template->set('dept', $key);
		$this->template->set('dept_name', isset($names[$key]) ? $names[$key] : $key);
		$this->template->set('periode', $periode);
		$this->template->set('period_options', $periodOptions);
		$this->template->set('rows', $rows);
		$this->template->set('hidden', $hidden);
		$this->template->set('batch', null);
		$this->template->set('next_item', null);
		$this->template->title('Input Pengajuan Pembayaran Periodik');
		$this->template->render('input_form');
	}

	public function edit($id)
	{
		$this->requireWrite();
		$data = $this->Pengajuan_rutin_model->GetDataPengajuanRutin($id);
		$this->auditObserve($data);
		if (!$data) {
			$this->template->set_message("Invalid Data", 'error');
			redirect('pengajuan_rutin');
			return;
		}
		if (!$this->isAdmin() && (string) $data->departement !== (string) $this->get_user_department()) {
			$this->template->set_message("Anda tidak memiliki akses ke data departemen ini.", 'error');
			$this->logAktifitas($this->managePermission, $data->no_doc, 'GAGAL, buka form edit pengajuan rutin: akses departemen lain', 0);
			redirect('pengajuan_rutin');
			return;
		}
		$all = $this->Pengajuan_rutin_model->GetBatchesWithItems(null, $data->no_doc);
		$this->auditObserve($all);
		$batch = is_array($all) && isset($all[$data->no_doc]) ? $all[$data->no_doc] : null;
		$letters = $batch ? array_column($batch['items'], 'status') : array();
		if (!$batch || array_unique($letters) !== array('W')) {
			$this->template->set_message("Batch sudah diputuskan dan tidak bisa diubah.", 'error');
			redirect('pengajuan_rutin');
			return;
		}

		list($rows, $hidden) = $this->buildFormRows($data->departement, $batch['periode'], $batch);
		$names = $this->deptNames();
		$this->template->set('type', 'edit');
		$this->template->set('dept', $data->departement);
		$this->template->set('dept_name', isset($names[$data->departement]) ? $names[$data->departement] : $data->departement);
		$this->template->set('periode', $batch['periode']);
		$this->template->set('period_options', array($batch['periode'] => $this->monthLabel($batch['periode'])));
		$this->template->set('rows', $rows);
		$this->template->set('hidden', $hidden);
		$this->template->set('batch', $batch);
		$this->template->title('Edit Pengajuan Pembayaran Periodik');
		$this->template->render('input_form');
	}

	/** Modal "Lihat" satu batch. $from = 'app' menampilkan tombol Proses approval bila masih ada item menunggu. */
	public function view($id, $from = '')
	{
		$data = $this->Pengajuan_rutin_model->GetDataPengajuanRutin($id);
		$this->auditObserve($data);
		if (!$data) {
			echo '<p class="hint">Data tidak ditemukan.</p>';
			return;
		}
		if ($from !== 'app' && !$this->isAdmin() && (string) $data->departement !== (string) $this->get_user_department()) {
			$this->logAktifitas($this->viewPermission, $data->no_doc, 'GAGAL, lihat detail pengajuan rutin: akses departemen lain', 0);
			echo '<p class="hint">Anda tidak memiliki akses ke data departemen ini.</p>';
			return;
		}
		$all = $this->Pengajuan_rutin_model->GetBatchesWithItems(null, $data->no_doc);
		$this->auditObserve($all);
		$batch = is_array($all) && isset($all[$data->no_doc]) ? $all[$data->no_doc] : null;
		$names = $this->deptNames();
		$chain = array();
		foreach ($batch ? $batch['items'] : array() as $it) {
			if ($it['ref'] !== '') {
				$chain[$it['no_item']] = $this->revisionChain($it['ref']);
			}
		}
		$this->load->view('batch_detail', array(
			'chain' => $chain,
			'batch' => $batch,
			'dept_name' => isset($names[$data->departement]) ? $names[$data->departement] : $data->departement,
			'rp' => $this->Pengajuan_rutin_model->GetRpStates($batch ? array_column($batch['items'], 'no_item') : array()),
			'from' => $from,
			'can_decide' => $from === 'app' && has_permission($this->approvalManagePermission),
		));
	}

	/* ------------------------------- Lampiran ------------------------------- */

	/** Permission yang boleh membuka lampiran: modul pengajuan/approval sendiri dan modul lain yang menampilkan lampiran yang sama. */
	protected $docPermissions = array(
		'Pengajuan_Pembayaran_Rutin.View', 'Approval_Pengajuan_Pembayaran_Rutin.View',
		'Request_Payment.View', 'Expense.View', 'Pembayaran_Periodik.View',
	);

	/**
	 * Kirim lampiran pengajuan periodik. Pengganti URL langsung assets/bayar_rutin/ supaya hanya user yang login
	 * dan punya akses terkait yang bisa membuka dokumen. Hanya file yang tercatat di tr_pengajuan_rutin_detail.doc_file.
	 * GET: ?dl=1 memaksa unduh, selain itu inline.
	 */
	public function download_doc($file = '')
	{
		$file = rawurldecode((string) $file);
		$allowed = false;
		foreach ($this->docPermissions as $perm) {
			if (has_permission($perm)) { $allowed = true; break; }
		}
		if (!$allowed) {
			$this->auth->restrict($this->viewPermission); // login dibutuhkan; tanpa akses, user diarahkan seperti halaman lain
			return show_404();
		}
		$types = array('pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png');
		$valid = (bool) preg_match('/^[a-f0-9]{32}\.(pdf|jpe?g|png)$/', $file);
		$row = null;
		if ($valid) {
			$q = $this->auditObserve($this->db->get_where('tr_pengajuan_rutin_detail', array('doc_file' => $file), 1));
			$row = $q ? $q->row() : null;
		}
		// folder baru dulu, lalu folder lama: lampiran yang diupload sebelum pindah folder tetap terbuka
		$path = $valid ? periodik_doc_file($file) : '';
		if (!$valid || !$row || $path === '') {
			return show_404();
		}
		$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
		$disposition = $this->input->get('dl') === '1' ? 'attachment' : 'inline';
		$this->sendDoc($path, array(
			'Content-Type: ' . $types[$ext],
			'Content-Disposition: ' . $disposition . '; filename="' . $file . '"',
			'Content-Length: ' . filesize($path),
			'X-Content-Type-Options: nosniff',
			'Cache-Control: private, max-age=0, must-revalidate',
		));
	}

	/** Kirim header + isi file lalu akhiri request. Dipisah supaya bisa diperiksa tanpa mengirimnya. */
	protected function sendDoc($path, array $headers)
	{
		while (ob_get_level() > 0) { ob_end_clean(); }
		foreach ($headers as $h) { header($h); }
		readfile($path);
		exit;
	}

	/* ------------------------------- Simpanan ------------------------------- */

	private function jsonOut($payload)
	{
		$this->output->set_content_type('application/json');
		echo json_encode($payload);
	}

	private function uploadDoc($field)
	{
		if (empty($_FILES[$field]['name'])) {
			return array(true, null);
		}
		$dir = periodik_doc_dir();
		if (!is_dir($dir)) {
			mkdir($dir, 0755, true);
		}
		$this->load->library('upload');
		$this->upload->initialize(array('upload_path' => $dir, 'allowed_types' => 'pdf|jpg|jpeg|png', 'remove_spaces' => true, 'encrypt_name' => true));
		if (!$this->upload->do_upload($field)) {
			return array(false, strip_tags($this->upload->display_errors('', '')));
		}
		$up = $this->upload->data();
		return array(true, $up['file_name']);
	}

	/**
	 * Simpan batch baru atau perubahan batch (hanya bila semua item masih menunggu).
	 * POST: departement, periode, id (batch, kosong untuk baru), biaya[id_budget], ket[id_budget], file doc_<id_budget>.
	 */
	public function save_data()
	{
		$this->requireWrite();
		$departement = (string) $this->input->post('departement');
		$periode     = (string) $this->input->post('periode');
		$id          = (string) $this->input->post('id');

		$fail = function ($msg, $outcome) use ($departement) {
			$this->logAktifitas($this->addPermission, 'NewData', 'GAGAL, simpan pengajuan rutin dept ' . $departement . ' (' . $outcome . ')', 0);
			$this->jsonOut(array('save' => 0, 'msg' => $msg));
		};

		if (!$this->isAdmin() && (string) $this->get_user_department() !== $departement) {
			return $fail('Anda tidak memiliki akses ke data departemen ini.', 'unauthorized');
		}
		if (!$this->validPeriode($periode)) {
			return $fail('Periode pembayaran tidak valid.', 'invalid_period');
		}

		$batch = null;
		if ($id !== '') {
			$header = $this->Pengajuan_rutin_model->GetDataPengajuanRutin($id);
			$all = $header ? $this->Pengajuan_rutin_model->GetBatchesWithItems(null, $header->no_doc) : false;
			$batch = is_array($all) && $header && isset($all[$header->no_doc]) ? $all[$header->no_doc] : null;
			if (!$batch || (string) $batch['dept'] !== $departement) {
				return $fail('Batch tidak ditemukan.', 'not_found');
			}
			if (array_unique(array_column($batch['items'], 'status')) !== array('W')) {
				return $fail('Batch sudah diputuskan dan tidak bisa diubah.', 'already_decided');
			}
			$periode = $batch['periode']; // periode batch tidak bisa diubah
		}

		list($rows) = $this->buildFormRows($departement, $periode, $batch);
		if (!$this->auditQueriesOk) {
			return $fail('Data budget tidak dapat dibaca. Silakan coba lagi.', 'query_error');
		}
		$biaya = (array) $this->input->post('biaya');
		$ket   = (array) $this->input->post('ket');
		$bankIn = array();
		foreach (array('bank_id', 'accnumber', 'accname') as $f) {
			$bankIn[$f] = (array) $this->input->post($f);
		}

		$plan = array();
		$errors = array();
		$overBudget = false;
		foreach ($rows as $r) {
			$mid = (string) $r['m']['id'];
			$val = isset($biaya[$mid]) && is_numeric($biaya[$mid]) ? (float) $biaya[$mid] : 0;
			if ($val <= 0) {
				continue;
			}
			$editable = $r['mine'] || in_array($r['st']['state'], array('free', 'back'), true);
			if (!$editable) {
				$errors[] = 'Item "' . $r['m']['nama'] . '" tidak bisa diajukan untuk periode ini.';
				continue;
			}
			if ($val > (float) $r['m']['nilai']) {
				$errors[] = 'Perkiraan biaya "' . $r['m']['nama'] . '" tidak boleh melebihi budget (' . number_format((float) $r['m']['nilai'], 0, ',', '.') . ').';
				$overBudget = true;
				continue;
			}
			$bank = array('bank_id' => trim((string) ($bankIn['bank_id'][$mid] ?? '')), 'accnumber' => trim((string) ($bankIn['accnumber'][$mid] ?? '')), 'accname' => trim((string) ($bankIn['accname'][$mid] ?? '')));
			if (!$r['mine'] && implode('', $bank) === '') {
				$bank = $r['bank']; // dikosongkan di form: item baru memakai bank terakhir
			}
			$plan[] = array('row' => $r, 'nilai' => $val, 'ket' => trim((string) ($ket[$mid] ?? '')), 'bank' => $bank);
		}
		if ($errors) {
			return $fail(implode("\n", $errors), $overBudget ? 'over_budget' : 'not_editable');
		}
		if (!$plan) {
			return $fail($batch ? 'Minimal satu item harus diisi. Untuk membatalkan seluruh batch, pakai tombol Hapus di daftar.' : 'Isi perkiraan biaya minimal satu item sebelum menyimpan.', 'empty');
		}

		if ($this->db->trans_begin() === false) {
			return $fail('Please try again later !', 'trans_begin_failure');
		}
		$userId = method_exists($this->auth, 'user_id') ? $this->auth->user_id() : 1;
		$now = date('Y-m-d H:i:s');
		$kept = array();
		$created = array();
		$ok = true;
		$msg = '';
		try {
		do {
			if ($batch) {
				$noDoc = $batch['no'];
			} else {
				$noDoc = periodik_next_number($this->db, 'BP');
				if ($noDoc === '') { $ok = false; $msg = 'Nomor batch gagal dibuat.'; break; }
				$ok = (bool) $this->db->insert('tr_pengajuan_rutin', array('tipe' => 'rutin', 'no_doc' => $noDoc, 'tanggal_doc' => date('Y-m-d'),
					'periode' => $periode, 'departement' => $departement, 'status' => 0, 'created_by' => $userId, 'created_on' => $now));
				if (!$ok) { break; }
			}
			foreach ($plan as $p) {
				$m = $p['row']['m'];
				$mine = $p['row']['mine'];
				$st = $p['row']['st'];
				$ketText = implode(' - ', array_filter(array(Periodik_logic::ket_prefix($st), $p['ket']), 'strlen'));
				list($upOk, $file) = $this->uploadDoc('doc_' . $m['id']);
				if (!$upOk) { $ok = false; $msg = $file; break 2; }
				$data = array('id_budget' => $m['id'], 'coa' => $m['coa'], 'nama' => $m['nama'], 'tanggal' => $m['tanggal'], 'budget' => $m['nilai'],
					'nilai' => $p['nilai'], 'keterangan' => $ketText, 'metode_pembelian' => '1', 'modified_by' => $userId, 'modified_on' => $now) + $p['bank'];
				if ($file !== null) { $data['doc_file'] = $file; }
				if ($mine) {
					$ok = (bool) $this->db->update('tr_pengajuan_rutin_detail', $data, array('id' => $mine['id']));
					$kept[] = $mine['id'];
				} else {
					$data += array('no_doc' => $noDoc, 'no_item' => periodik_next_number($this->db, 'PI'), 'item_status' => 0,
						'created_by' => $userId, 'created_on' => $now);
					if ($data['no_item'] === '') { $ok = false; $msg = 'Nomor item gagal dibuat.'; break 2; }
					if ($st['state'] === 'back') {
						$data['revisi_dari'] = $st['back']['no_item'];
					}
					$ok = (bool) $this->db->insert('tr_pengajuan_rutin_detail', $data);
					$newId = $this->db->insert_id();
					$kept[] = $newId;
					$created[] = $data['no_item'];
					if ($ok && $st['state'] === 'back') {
						$ok = (bool) $this->db->update('tr_pengajuan_rutin_detail', array('diajukan_ulang_sebagai' => $data['no_item']), array('no_item' => $st['back']['no_item']));
					}
				}
				if (!$ok) { break 2; }
			}
			if ($batch) {
				// item yang biayanya dikosongkan dikeluarkan dari batch; tautan "diajukan ulang" item asal dilepas
				foreach ($batch['items'] as $it) {
					if (in_array($it['id'], $kept, true)) { continue; }
					if ($it['ref'] !== '') {
						$ok = (bool) $this->db->update('tr_pengajuan_rutin_detail', array('diajukan_ulang_sebagai' => null), array('no_item' => $it['ref'])) && $ok;
					}
					$ok = (bool) $this->db->delete('tr_pengajuan_rutin_detail', array('id' => $it['id'])) && $ok;
				}
			}
		} while (false);
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			return $fail('Please try again later !', 'exception');
		}

		if (!$ok || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			return $fail($msg !== '' ? $msg : 'Please try again later !', 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			return $fail('Please try again later !', 'commit_failed');
		}
		$total = array_sum(array_column($plan, 'nilai'));
		$this->logAktifitas($this->addPermission, $noDoc, 'SUKSES, simpan pengajuan rutin ' . $noDoc . ' dept ' . $departement . ' nilai ' . $total, 1, count($plan));
		$this->jsonOut(array('save' => 1, 'no_doc' => $noDoc, 'edit' => $batch ? 1 : 0, 'count' => count($plan),
			'first' => $created ? $created[0] : '', 'last' => $created ? end($created) : '', 'periode' => $this->monthLabel($periode)));
	}

	/** Hapus batch: hanya bila semua item masih menunggu approval. $id = nomor batch. */
	public function hapus_data($id)
	{
		$this->auth->restrict($this->deletePermission);
		$fail = function ($msg, $outcome) use ($id) {
			$this->logAktifitas($this->deletePermission, $id, 'GAGAL, hapus pengajuan rutin ' . $id . ' (' . $outcome . ')', 0);
			$this->jsonOut(array('delete' => 0, 'idx' => $id, 'msg' => $msg));
		};
		$all = $id !== '' ? $this->Pengajuan_rutin_model->GetBatchesWithItems(null, $id) : false;
		$batch = is_array($all) && isset($all[$id]) ? $all[$id] : null;
		if (!$batch) {
			return $fail('Batch tidak ditemukan.', 'not_found');
		}
		if (!$this->isAdmin() && (string) $batch['dept'] !== (string) $this->get_user_department()) {
			return $fail('Akses ditolak', 'unauthorized');
		}
		if (array_unique(array_column($batch['items'], 'status')) !== array('W')) {
			return $fail('Batch sudah diputuskan dan tidak bisa dihapus.', 'already_decided');
		}
		$this->db->trans_begin();
		$ok = true;
		try {
			foreach ($batch['items'] as $it) {
				if ($it['ref'] !== '') {
					$ok = (bool) $this->db->update('tr_pengajuan_rutin_detail', array('diajukan_ulang_sebagai' => null), array('no_item' => $it['ref'])) && $ok;
				}
			}
			$ok = (bool) $this->db->delete('tr_pengajuan_rutin_detail', array('no_doc' => $id)) && $ok;
			$ok = (bool) $this->db->delete('tr_pengajuan_rutin', array('no_doc' => $id)) && $ok;
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			return $fail('Please try again later !', 'exception');
		}
		if (!$ok || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			return $fail('Please try again later !', 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			return $fail('Please try again later !', 'commit_failed');
		}
		$this->logAktifitas($this->deletePermission, $id, 'SUKSES, hapus pengajuan rutin ' . $id, 1);
		$this->jsonOut(array('delete' => 1, 'idx' => $id));
	}

	/** Tutup item yang ditolak tanpa mengajukan ulang. POST: no_item, note (wajib). */
	public function close_item()
	{
		$this->requireWrite();
		$no   = (string) $this->input->post('no_item');
		$note = trim((string) $this->input->post('note'));
		$fail = function ($msg, $outcome) use ($no) {
			$this->logAktifitas($this->managePermission, $no, 'GAGAL, tutup item pengajuan rutin (' . $outcome . ')', 0);
			$this->jsonOut(array('save' => 0, 'msg' => $msg));
		};
		if ($note === '') {
			return $fail('Alasan wajib diisi untuk menutup item.', 'empty_note');
		}
		$item = periodik_is_item_no($no) ? $this->db->get_where('tr_pengajuan_rutin_detail', array('no_item' => $no))->row() : null;
		$head = $item ? $this->db->get_where('tr_pengajuan_rutin', array('no_doc' => $item->no_doc))->row() : null;
		if (!$item || !$head) {
			return $fail('Item tidak ditemukan.', 'not_found');
		}
		if (!$this->isAdmin() && (string) $head->departement !== (string) $this->get_user_department()) {
			return $fail('Anda tidak memiliki akses ke data departemen ini.', 'unauthorized');
		}
		if ((int) $item->item_status !== 8 || !empty($item->diajukan_ulang_sebagai) || !empty($item->closed_at)) {
			return $fail('Hanya item yang ditolak dan belum diajukan ulang yang bisa ditutup.', 'not_closable');
		}
		try {
			$ok = (bool) $this->db->update('tr_pengajuan_rutin_detail',
				array('closed_note' => $note, 'closed_by' => $this->currentUserName(), 'closed_at' => date('Y-m-d H:i:s')), array('no_item' => $no));
		} catch (Throwable $e) {
			$ok = false;
		}
		if (!$ok) {
			return $fail('Please try again later !', 'write_failed');
		}
		$this->logAktifitas($this->managePermission, $no, 'SUKSES, tutup item pengajuan rutin ' . $no, 1);
		$this->jsonOut(array('save' => 1, 'no_item' => $no));
	}

	/* ------------------------------ Approval ------------------------------ */

	public function app_list()
	{
		$this->auth->restrict($this->approvalViewPermission);
		$counts = $this->Pengajuan_rutin_model->CountBatchViews(null);
		$this->auditObserve($counts);
		$this->template->set('wait_count', is_array($counts) ? (int) $counts['wait'] : 0);
		$this->template->set('can_decide', has_permission($this->approvalManagePermission));
		$this->template->title('Approval Pengajuan Periodik');
		$this->template->render('app_list');
	}

	/** Sumber data DataTables serverside halaman approval: view wait (batch menunggu) atau rec (item yang sudah diputuskan). */
	public function app_data()
	{
		$this->auth->restrict($this->approvalViewPermission);
		$in = $this->input->post();
		$view = ($in['view'] ?? '') === 'rec' ? 'rec' : 'wait';
		$search = trim((string) ($in['search']['value'] ?? ''));
		$start = (int) ($in['start'] ?? 0);
		$length = (int) ($in['length'] ?? 10);
		$res = $view === 'wait'
			? $this->Pengajuan_rutin_model->ListPage(null, 'wait', 'batch', 'all', $search, $start, $length)
			: $this->Pengajuan_rutin_model->ListDecidedItems($search, $start, $length);
		$this->auditObserve($res);
		$out = array('draw' => (int) ($in['draw'] ?? 0), 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => array());
		if (is_array($res)) {
			$out['recordsTotal'] = $res[0];
			$out['recordsFiltered'] = $res[1];
			$out['data'] = $view === 'wait' ? $this->appWaitRows($res[2], $start) : $this->appRecRows($res[2]);
		} else {
			$out['error'] = 'Terjadi kesalahan. Silakan coba lagi.';
			$this->logAktifitas($this->approvalViewPermission, 'ListData', 'GAGAL, memuat daftar approval pengajuan rutin', 0);
		}
		$this->jsonOut($out);
	}

	private function appWaitRows(array $batches, $start)
	{
		$names = $this->deptNames();
		$canDecide = has_permission($this->approvalManagePermission);
		$rows = array();
		foreach ($batches as $ix => $b) {
			$rows[] = array(
				'DT_RowAttr' => array('data-batch' => $b['no']),
				$start + $ix + 1,
				$this->esc(isset($names[$b['dept']]) ? $names[$b['dept']] : $b['dept']),
				$this->esc($b['no']),
				count($b['items']),
				number_format((float) array_sum(array_column($b['items'], 'nominal')), 0, ',', '.'),
				'<span style="white-space:nowrap">' . $this->esc(substr((string) $b['date'], 0, 10)) . '</span>',
				'<span style="white-space:nowrap"><button type="button" class="btn c sm" data-view="' . (int) $b['id'] . '">Lihat</button>'
					. ($canDecide ? ' <a class="btn sm" href="' . base_url('pengajuan_rutin/proses/' . (int) $b['id']) . '" style="text-decoration:none">Proses approval</a>' : '') . '</span>',
			);
		}
		return $rows;
	}

	private function appRecRows(array $pairs)
	{
		$label = array('A' => 'Approved', 'R' => 'Rejected');
		$rows = array();
		foreach ($pairs as $p) {
			$b = $p['batch'];
			$i = $p['item'];
			$rows[] = array(
				'DT_RowAttr' => array('data-batch' => $b['no']),
				'<span style="white-space:nowrap">' . $this->esc(substr($i['at'], 0, 16)) . '</span><span class="sub">' . $this->esc($i['by']) . '</span>',
				$this->esc($i['no_item']),
				'<span style="white-space:nowrap">' . $this->esc($b['no']) . '</span>',
				$this->esc($i['desc']),
				number_format((float) $i['nominal'], 0, ',', '.'),
				'<span class="pill ' . $this->esc($i['status']) . '">' . $this->esc($label[$i['status']] ?? $i['status']) . '</span>',
				$i['note'] !== '' ? '<span class="note">' . $this->esc($i['note']) . '</span>' : '',
			);
		}
		return $rows;
	}

	/** Form keputusan satu batch (per item). $id = id header. */
	public function proses($id = '')
	{
		$this->auth->restrict($this->approvalManagePermission);
		$data = $this->Pengajuan_rutin_model->GetDataPengajuanRutin($id);
		$this->auditObserve($data);
		$all = $data ? $this->Pengajuan_rutin_model->GetBatchesWithItems(null, $data->no_doc) : false;
		$this->auditObserve($all);
		$batch = is_array($all) && $data && isset($all[$data->no_doc]) ? $all[$data->no_doc] : null;
		if (!$batch || !in_array('W', array_column($batch['items'], 'status'), true)) {
			$this->template->set_message($batch ? 'Semua item batch ini sudah diputuskan.' : 'Invalid Data', 'error');
			redirect('pengajuan_rutin/app_list');
			return;
		}
		$names = $this->deptNames();
		$chain = array();
		foreach ($batch['items'] as $it) {
			if ($it['ref'] !== '') {
				$chain[$it['no_item']] = $this->revisionChain($it['ref']);
			}
		}
		$this->template->set('batch', $batch);
		$this->template->set('dept_name', isset($names[$batch['dept']]) ? $names[$batch['dept']] : $batch['dept']);
		$this->template->set('chain', $chain);
		$this->template->title('Approval Pengajuan Periodik');
		$this->template->render('approval_form');
	}

	/** Rantai revisi ke belakang: [{no, note}] dari penolakan terdekat. Maksimal 10 tingkat. */
	private function revisionChain($no)
	{
		$out = array();
		for ($g = 0; $no !== '' && $g < 10; $g++) {
			$row = $this->db->get_where('tr_pengajuan_rutin_detail', array('no_item' => $no))->row();
			if (!$row) {
				break;
			}
			$out[] = array('no' => $no, 'note' => (string) $row->item_reject_ket);
			$no = (string) $row->revisi_dari;
		}
		return $out;
	}

	/**
	 * Simpan keputusan per item. POST: id (batch), decision[id item]=A|R, note[id item], general_note.
	 * Keputusan bersifat final: item yang sudah diputuskan tidak diubah, batch tanpa item menunggu ditolak.
	 */
	public function save_decision()
	{
		$this->auth->restrict($this->approvalManagePermission);
		$id = (string) $this->input->post('id');
		$decision = (array) $this->input->post('decision');
		$note = (array) $this->input->post('note');
		$general = trim((string) $this->input->post('general_note'));
		$fail = function ($msg, $outcome) use ($id) {
			$this->logAktifitas($this->approvalManagePermission, $id, 'GAGAL, simpan keputusan approval pengajuan rutin (' . $outcome . ')', 0);
			$this->jsonOut(array('save' => 0, 'msg' => $msg));
		};

		$header = $this->Pengajuan_rutin_model->GetDataPengajuanRutin($id);
		$all = $header ? $this->Pengajuan_rutin_model->GetBatchesWithItems(null, $header->no_doc) : false;
		$batch = is_array($all) && $header && isset($all[$header->no_doc]) ? $all[$header->no_doc] : null;
		if (!$batch) {
			return $fail('Batch tidak ditemukan.', 'not_found');
		}
		$waiting = array_filter($batch['items'], function ($i) { return $i['status'] === 'W'; });
		if (!$waiting) {
			return $fail('Keputusan batch ini sudah disimpan dan tidak bisa diubah.', 'already_decided');
		}

		$plan = array();
		$missing = array();
		foreach ($waiting as $it) {
			$key = $it['id'];
			$dec = isset($decision[$key]) && $decision[$key] === 'R' ? 'R' : 'A';
			$text = trim((string) ($note[$key] ?? ''));
			if ($dec === 'R' && $text === '' && $general === '') {
				$missing[] = $key;
			}
			$plan[] = array('it' => $it, 'dec' => $dec, 'note' => $text !== '' ? $text : $general);
		}
		if ($missing) {
			return $fail('Ada item yang di-reject tanpa alasan. Isi alasan per item atau alasan reject umum.', 'missing_reason');
		}

		$by = $this->currentUserName();
		$byId = method_exists($this->auth, 'user_id') ? (string) $this->auth->user_id() : '';
		$now = date('Y-m-d H:i:s');
		if ($this->db->trans_begin() === false) {
			return $fail('Please try again later !', 'trans_begin_failure');
		}
		$ok = true;
		$approved = $rejected = 0;
		try {
		foreach ($plan as $p) {
			$upd = array('item_status' => $p['dec'] === 'A' ? 1 : 8, 'item_approved_by' => $by, 'item_approved_date' => $now,
				'item_reject_ket' => $p['dec'] === 'R' ? $p['note'] : null);
			if ($p['it']['no_item'] === $p['it']['no_batch']) { // batch lama: nomor item baru dibuat saat diputuskan
				$upd['no_item'] = periodik_next_number($this->db, 'PI');
				if ($upd['no_item'] === '') { $ok = false; break; }
			}
			$ok = (bool) $this->db->update('tr_pengajuan_rutin_detail', $upd, array('id' => $p['it']['id'], 'item_status' => 0)) && $ok;
			$ok = $ok && $this->db->affected_rows() === 1;
			$p['dec'] === 'A' ? $approved++ : $rejected++;
			if (!$ok) { break; }
		}
		if ($ok) {
			// header: status 1 bila ada item disetujui; seluruhnya ditolak -> sts_reject
			$anyApproved = $approved > 0 || in_array('A', array_column($batch['items'], 'status'), true);
			$ok = (bool) $this->db->update('tr_pengajuan_rutin', $anyApproved
				? array('status' => 1, 'sts_reject' => null, 'approved_by' => $byId, 'approved_date' => $now)
				: array('status' => 0, 'sts_reject' => 1, 'reject_ket' => $general !== '' ? $general : 'Seluruh item ditolak', 'reject_by' => $byId, 'reject_date' => $now),
				array('no_doc' => $batch['no']));
		}
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			return $fail('Please try again later !', 'exception');
		}
		if (!$ok || $this->db->trans_status() === false) {
			$this->db->trans_rollback();
			return $fail('Please try again later !', 'write_failed');
		}
		if ($this->db->trans_commit() === false) {
			return $fail('Please try again later !', 'commit_failed');
		}
		$letters = array_merge(array_column($plan, 'dec'), array_column(array_filter($batch['items'], function ($i) { return $i['status'] !== 'W'; }), 'status'));
		list($code, $label) = Periodik_logic::batch_status($letters);
		$this->logAktifitas($this->approvalManagePermission, $batch['no'], 'SUKSES, keputusan approval pengajuan rutin ' . $batch['no'] . ': ' . $approved . ' approved, ' . $rejected . ' rejected', 1, count($plan));
		$this->jsonOut(array('save' => 1, 'no_doc' => $batch['no'], 'status' => $label, 'approved' => $approved, 'rejected' => $rejected));
	}
}
