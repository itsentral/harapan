<?php

if (!defined('BASEPATH')) {
	exit('No direct script access allowed');
}

/*
 * @author Harboens
 * @copyright Copyright (c) 2020
 *
 * This is controller for Trasaction Purchase Request
 */

$status = array();
class Expense extends Admin_Controller
{
	//Permission
	protected $viewPermission 	= 'Expense.View';
	protected $addPermission  	= 'Expense.Add';
	protected $managePermission = 'Expense.Manage';
	protected $deletePermission = 'Expense.Delete';

	/*
	 * Batas id tr_kasbon alur lama (KS-2026-00085, id 86).
	 * Kasbon sampai id ini dijurnal langsung ke COA biaya saat pembayaran
	 * (Dr Biaya / Cr Bank), jadi biayanya sudah diakui dan tidak perlu
	 * pertanggungjawaban. Kalau dipertanggungjawabkan lewat Expense Report,
	 * biayanya akan terbentuk dua kali.
	 */
	const KASBON_ID_ALUR_LAMA = 86;

	protected $status;

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('all/All_model', 'Expense/Expense_model', 'All/All_model', 'Jurnal_nomor/Jurnal_model', 'Coa_expense/Coa_expense_model'));
		$this->template->title('Expense Report');
		$this->template->page_icon('fa fa-cubes');
		date_default_timezone_set('Asia/Bangkok');
		$this->status = array("0" => "Baru", "1" => "Disetujui", "2" => "Disetujui Management", "3" => "Selesai", "9" => "Ditolak");
	}

	// list kasbon
	public function kasbon()
	{
		$this->template->set('status', $this->status);
		$this->template->page_icon('fa fa-list');
		$this->template->title('Kasbon');
		$this->template->render('kasbon_list');
	}

	public function get_data_kasbon()
	{
		$this->Expense_model->get_data_kasbon();
	}

	public function data_side_kasbon()
	{
		$this->Expense_model->get_data_kasbon();
	}
	// list kasbon all
	public function kasbon_list_all()
	{
		$this->template->set('status', $this->status);
		$this->template->page_icon('fa fa-list');
		$this->template->title('Kasbon List');
		$this->template->render('kasbon_list_all');
	}

	public function get_data_kasbon_all()
	{
		$this->Expense_model->get_data_kasbon_all();
	}

	// kasbon create
	public function kasbon_create()
	{

		$list_pr_non_po = [];
		$this->db->select('b.no_pr, b.category')
			->from('material_planning_base_on_produksi_detail a')
			->join('material_planning_base_on_produksi b', 'b.so_number = a.so_number')
			->join('new_inventory_4 c', 'c.code_lv4 = a.id_material', 'left')
			->join('ms_satuan d', 'd.id = c.id_unit', 'left')
			->join('accessories e', 'e.id = a.id_material', 'left')
			->join('ms_satuan f', 'f.id = e.id_unit', 'left')
			->where('b.metode_pembelian', '2')
			->where('a.kasbon_created', null)
			->group_by('b.no_pr');
		$get_detail_pr_stok_material = $this->db->get()->result_array();
		foreach ($get_detail_pr_stok_material as $item) {
			$list_pr_non_po[] = [
				'no_pr' => $item['no_pr'],
				'keterangan' => strtoupper($item['category'])
			];
		}

		$this->db->select('b.no_pr, b.project_name')
			->from('rutin_non_planning_detail a')
			->join('rutin_non_planning_header b', 'b.no_pr = a.no_pr', 'left')
			->join('ms_satuan c', 'c.id = a.satuan', 'left')
			->where('b.metode_pembelian', '2')
			->where('a.kasbon_created', null)
			->group_by('b.no_pr');
		$get_detail_pr_departemen = $this->db->get()->result_array();
		foreach ($get_detail_pr_departemen as $item) {
			$list_pr_non_po[] = [
				'no_pr' => $item['no_pr'],
				'keterangan' => $item['project_name']
			];
		}

		$this->db->select('b.no_pr, b.nama_asset');
		$this->db->from('tran_pr_header a');
		$this->db->join('asset_planning b', 'b.no_pr = a.no_pr', 'left');
		$this->db->where('a.metode_pembelian', 2);
		$this->db->where('a.kasbon_created', null);
		$this->db->group_by('b.no_pr');
		$get_pr_asset = $this->db->get()->result_array();
		foreach ($get_pr_asset as $item) {
			$list_pr_non_po[] = [
				'no_pr' => $item['no_pr'],
				'keterangan' => strtoupper($item['nama_asset'])
			];
		}

		$list_coa_kasbon = [];
		$list_coa_kasbon = $this->Expense_model->GetCoaKasbon();

		$this->template->set('list_pr_non_po', $list_pr_non_po);
		$this->template->set('list_coa_kasbon', $list_coa_kasbon);
		$this->template->set('mod', '');
		$this->template->render('kasbon_form');
	}

	// kasbon save
	// Hitung ulang total detail (qty x harga) dan set sebagai nominal kasbon. Return total.
	private function sync_kasbon_total($no_doc)
	{
		$this->db->query('UPDATE tr_pr_detail_kasbon SET total_harga = qty * harga WHERE id_kasbon = ?', [$no_doc]);
		$row = $this->db->select('COALESCE(SUM(total_harga), 0) as total')->get_where('tr_pr_detail_kasbon', ['id_kasbon' => $no_doc])->row();
		$total = (float) $row->total;
		$this->db->update('tr_kasbon', ['jumlah_kasbon' => $total], ['no_doc' => $no_doc]);

		return $total;
	}

	public function kasbon_save()
	{
		$id             	= $this->input->post("id");
		$tgl_doc  			= $this->input->post("tgl_doc");
		$no_doc		   	 	= $this->input->post("no_doc");
		$coa		   	 	= $this->input->post("coa");
		$departement		= $this->input->post("departement");
		$nama				= $this->input->post("nama");
		$keperluan			= $this->input->post("keperluan");
		$keterangan			= $this->input->post("keterangan");
		$jumlah_kasbon		= $this->input->post("jumlah_kasbon");
		$filename			= $this->input->post("filename");
		$bank_id			= $this->input->post("bank_id");
		$accnumber			= $this->input->post("accnumber");
		$accname			= $this->input->post("accname");
		$filename2			= $this->input->post("filename2");
		$project			= $this->input->post("project");
		$no_pr				= $this->input->post("no_pr");
		$tipe_pr			= $this->input->post("tipe_pr");
		$file_name			= $this->input->post("file_name");
		$doc_pr				= $this->input->post("doc_pr");
		$to_doc_pr			= $this->input->post("to_doc_pr");
		$metode_pembayaran	= 1;

		// No. PR Non PO wajib dipilih, nominal kasbon dihitung dari detail PR
		if (empty($no_pr)) {
			echo json_encode(['save' => false, 'id' => $id]);
			return;
		}

		$this->db->trans_begin();
		$upload_dir = './uploads/expense/';
		if (!is_dir($upload_dir)) {
			mkdir($upload_dir, 0777, true);
		}
		@chmod($upload_dir, 0777);

		$config['upload_path'] = $upload_dir;
		$config['allowed_types'] = '*';
		$config['remove_spaces'] = TRUE;
		$config['encrypt_name'] = TRUE;
		$filenames = '';
		if ($id !== '') {
			$get_filenames = $this->db->select('doc_file')->get_where('tr_kasbon', ['id' => $id])->row_array();
			if (!empty($get_filenames)) {
				$filenames = $get_filenames['doc_file'];
			}
		}
		if (!empty($_FILES['doc_file']['name'])) {
			$_FILES['file']['name'] = $_FILES['doc_file']['name'];
			$_FILES['file']['type'] = $_FILES['doc_file']['type'];
			$_FILES['file']['tmp_name'] = $_FILES['doc_file']['tmp_name'];
			$_FILES['file']['error'] = $_FILES['doc_file']['error'];
			$_FILES['file']['size'] = $_FILES['doc_file']['size'];
			// $this->load->library('upload', $config);
			$this->upload->initialize($config);
			if ($this->upload->do_upload('file')) {
				$uploadData = $this->upload->data();
				$filenames = $uploadData['file_name'];
			}
		}
		$filenames2 = '';
		if ($id !== '') {
			$get_filenames = $this->db->select('doc_file_2')->get_where('tr_kasbon', ['id' => $id])->row_array();
			if (!empty($get_filenames)) {
				$filenames2 = $get_filenames['doc_file_2'];
			}
		}
		if (!empty($_FILES['doc_file_2']['name'])) {
			$_FILES['file']['name'] = $_FILES['doc_file_2']['name'];
			$_FILES['file']['type'] = $_FILES['doc_file_2']['type'];
			$_FILES['file']['tmp_name'] = $_FILES['doc_file_2']['tmp_name'];
			$_FILES['file']['error'] = $_FILES['doc_file_2']['error'];
			$_FILES['file']['size'] = $_FILES['doc_file_2']['size'];
			// $this->load->library('upload', $config);
			$this->upload->initialize($config);
			if ($this->upload->do_upload('file')) {
				$uploadData2 = $this->upload->data();
				$filenames2 = $uploadData2['file_name'];
			}
		}

		if (!empty($file_name)) {
			$filenames = $file_name;

			if (file_exists($doc_pr)) {
				copy('' . $doc_pr . '', '' . $to_doc_pr . '');
			}
		}

		if ($id !== "") {
			$data = array(
				'tgl_doc' => date('Y-m-d', strtotime($tgl_doc)),
				'departement' => $departement,
				'keperluan' => $keperluan,
				'project' => $project,
				'nama' => $nama,
				'keterangan' => $keterangan,
				'jumlah_kasbon' => $jumlah_kasbon,
				'doc_file' => $filenames,
				'doc_file_2' => $filenames2,
				'status' => '0',
				'bank_id' => $bank_id,
				'accnumber' => $accnumber,
				'accname' => $accname,
				'id_pr' => $no_pr,
				'tipe_pr' => $tipe_pr,
				'metode_pembayaran' => $metode_pembayaran,
				'modified_by' => $this->auth->user_name(),
				'modified_on' => date("Y-m-d h:i:s"),
			);
			$this->db->delete('tr_pr_detail_kasbon', ['id_kasbon' => $no_doc]);

			if (!empty($no_pr)) {
				if ($tipe_pr == 'pr departemen') {
					$get_detail_pr = $this->db->get_where('rutin_non_planning_detail', ['no_pr' => $no_pr])->result_array();
					$arrInsertDetail = [];
					$arrUpdateDetail = [];
					foreach ($get_detail_pr as $detail_pr) :
						if (isset($_POST['price_input_' . $detail_pr['id']])) {
							$arrInsertDetail[] = [
								'id_detail' => $detail_pr['id'],
								'id_kasbon' => $no_doc,
								'no_pr' => $no_pr,
								'nm_material' => $detail_pr['nm_barang'],
								'qty' => $detail_pr['qty'],
								'unit' => $detail_pr['satuan'],
								'harga' => str_replace(',', '', $this->input->post('price_input_' . $detail_pr['id'])),
								'total_harga' => str_replace(',', '', $this->input->post('grand_total_' . $detail_pr['id'])),
								'created_by' => $this->auth->user_id(),
								'tipe_pr' => $tipe_pr,
								'created_date' => date('Y-m-d H:i:s')
							];

							$arrUpdateDetail[] = [
								'kasbon_created' => 1
							];

							$update_rutin_non_planning_detail = $this->db->update('rutin_non_planning_detail', ['kasbon_created' => 1], ['id' => $detail_pr['id']]);
							if (!$update_rutin_non_planning_detail) {
								$this->db->trans_rollback();

								print_r($this->db->last_query());
								exit;
							}
						}
					endforeach;

					$insert_pr_detail_kasbon = $this->db->insert_batch('tr_pr_detail_kasbon', $arrInsertDetail);
					if (!$insert_pr_detail_kasbon) {
						$this->db->trans_rollback();

						print_r($this->db->last_query());
						exit;
					}
				} else if ($tipe_pr == 'pr asset') {
					$this->db->select('a.*, b.nama_asset as nm_barang, "Pcs" as satuan, b.qty');
					$this->db->from('tran_pr_header a');
					$this->db->join('asset_planning b', 'b.no_pr = a.no_pr', 'left');
					$this->db->where('a.no_pr', $no_pr);
					$get_detail_pr = $this->db->get()->result_array();
					$arrInsertDetail = [];
					$arrUpdateDetail = [];
					foreach ($get_detail_pr as $detail_pr) :
						if (isset($_POST['price_input_' . $detail_pr['id']])) {
							$arrInsertDetail[] = [
								'id_detail' => $detail_pr['id'],
								'id_kasbon' => $no_doc,
								'no_pr' => $no_pr,
								'id_material' => $detail_pr['id'],
								'nm_material' => $detail_pr['nm_barang'],
								'qty' => $detail_pr['qty'],
								'unit' => $detail_pr['satuan'],
								'harga' => str_replace(',', '', $this->input->post('price_input_' . $detail_pr['id'])),
								'total_harga' => str_replace(',', '', $this->input->post('grand_total_' . $detail_pr['id'])),
								'created_by' => $this->auth->user_id(),
								'tipe_pr' => $tipe_pr,
								'created_date' => date('Y-m-d H:i:s')
							];

							$arrUpdateDetail[] = [
								'id' => $detail_pr['id'],
								'kasbon_created' => 1
							];

							$update_tran_pr_header = $this->db->update('tran_pr_header', ['kasbon_created' => '1'], ['id' => $detail_pr['id']]);
							if (!$update_tran_pr_header) {
								$this->db->trans_rollback();

								print_r($this->db->last_query());
								exit;
							}
						}
					endforeach;

					$update_pr_detail_kasbon = $this->db->insert_batch('tr_pr_detail_kasbon', $arrInsertDetail);
					if (!$update_pr_detail_kasbon) {
						$this->db->trans_rollback();

						print_r($this->db->last_query());
						exit;
					}
				} else {
					// $get_detail_pr = $this->db->get_where('material_planning_base_on_produksi_detail', ['no_pr' => $no_pr])->result_array();
					$this->db->select('a.*, if(c.nama IS NULL, e.stock_name, c.nama) as nm_barang, if(d.code IS NULL, f.code, d.code) as satuan');
					$this->db->from('material_planning_base_on_produksi_detail a');
					$this->db->join('material_planning_base_on_produksi b,', 'b.so_number = a.so_number');
					$this->db->join('new_inventory_4 c', 'c.code_lv4 = a.id_material', 'left');
					$this->db->join('ms_satuan d', 'd.id = c.id_unit', 'left');
					$this->db->join('accessories e', 'e.id = a.id_material', 'left');
					$this->db->join('ms_satuan f', 'f.id = e.id_unit', 'left');
					$this->db->where('b.no_pr', $no_pr);
					$get_detail_pr = $this->db->get()->result_array();
					$arrInsertDetail = [];
					$arrUpdateDetail = [];
					foreach ($get_detail_pr as $detail_pr) :
						if (isset($_POST['price_input_' . $detail_pr['id']])) {
							$arrInsertDetail[] = [
								'id_detail' => $detail_pr['id'],
								'id_kasbon' => $no_doc,
								'no_pr' => $no_pr,
								'id_material' => $detail_pr['id_material'],
								'nm_material' => $detail_pr['nm_barang'],
								'qty' => $detail_pr['propose_purchase'],
								'unit' => $detail_pr['satuan'],
								'harga' => str_replace(',', '', $this->input->post('price_input_' . $detail_pr['id'])),
								'total_harga' => str_replace(',', '', $this->input->post('grand_total_' . $detail_pr['id'])),
								'created_by' => $this->auth->user_id(),
								'tipe_pr' => $tipe_pr,
								'created_date' => date('Y-m-d H:i:s')
							];

							$arrUpdateDetail[] = [
								'id' => $detail_pr['id'],
								'kasbon_created' => 1
							];

							$update_planning_detail = $this->db->update('material_planning_base_on_produksi_detail', ['kasbon_created' => '1'], ['id' => $detail_pr['id']]);
							if (!$update_planning_detail) {
								$this->db->trans_rollback();

								print_r($this->db->last_query());
								exit;
							}
						}
					endforeach;

					$update_pr_detail_kasbon = $this->db->insert_batch('tr_pr_detail_kasbon', $arrInsertDetail);
					if (!$update_pr_detail_kasbon) {
						$this->db->trans_rollback();

						print_r($this->db->last_query());
						exit;
					}
				}
			}

			$update_kasbon = $this->db->update('tr_kasbon', $data, ['id' => $id]);
			if (!$update_kasbon) {
				$this->db->trans_rollback();

				print_r($this->db->last_query());
				exit;
			}

			if ($this->sync_kasbon_total($no_doc) <= 0) {
				$this->db->trans_rollback();
				echo json_encode(['save' => false, 'id' => $id]);
				return;
			}
			// print_r($this->db->last_query());
			// exit;
			if ($this->db->trans_status() === FALSE) {
				$this->db->trans_rollback();
				$result = false;
			} else {
				$this->db->trans_commit();
				$result = true;
			}
		} else {
			// $rec = $this->db->query("select no_perkiraan from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='BUK030' and menu='kasbon'")->row();
			// $no_perkiraan = (!empty($rec)) ? $rec->no_perkiraan : '';
			// if (!empty($rec)) {
			// 	$no_perkiraan = $rec->no_perkiraan;
			// }
			$no_doc = $this->All_model->GetAutoGenerate('format_kasbon');
			$data =  array(
				'no_doc' => $no_doc,
				'tgl_doc' => date('Y-m-d', strtotime($tgl_doc)),
				'departement' => $departement,
				'keperluan' => $keperluan,
				'keterangan' => $keterangan,
				'nama' => $nama,
				'jumlah_kasbon' => $jumlah_kasbon,
				'doc_file' => $filenames,
				'project' => $project,
				'coa' => $coa,
				'status' => 0,
				'doc_file_2' => $filenames2,
				'bank_id' => $bank_id,
				'accnumber' => $accnumber,
				'accname' => $accname,
				'id_pr' => $no_pr,
				'tipe_pr' => $tipe_pr,
				'metode_pembayaran' => $metode_pembayaran,
				'created_by' => $this->auth->user_name(),
				'created_on' => date("Y-m-d h:i:s"),
			);
			$id = $this->db->insert('tr_kasbon', $data);

			if ($tipe_pr !== '') {
				if ($tipe_pr == 'pr departemen') {
					$get_detail_pr = $this->db->get_where('rutin_non_planning_detail', ['no_pr' => $no_pr])->result_array();
					$arrInsertDetail = [];
					$arrUpdateDetail = [];
					foreach ($get_detail_pr as $detail_pr) :
						if (isset($_POST['price_input_' . $detail_pr['id']])) {
							$arrInsertDetail[] = [
								'id_detail' => $detail_pr['id'],
								'id_kasbon' => $no_doc,
								'no_pr' => $no_pr,
								'nm_material' => $detail_pr['nm_barang'],
								'qty' => $detail_pr['qty'],
								'unit' => $detail_pr['satuan'],
								'harga' => str_replace(',', '', $this->input->post('price_input_' . $detail_pr['id'])),
								'total_harga' => str_replace(',', '', $this->input->post('grand_total_' . $detail_pr['id'])),
								'created_by' => $this->auth->user_id(),
								'tipe_pr' => $tipe_pr,
								'created_date' => date('Y-m-d H:i:s')
							];

							$arrUpdateDetail[] = [
								'id' => $detail_pr['id'],
								'kasbon_created' => 1
							];
						}
					endforeach;

					$this->db->insert_batch('tr_pr_detail_kasbon', $arrInsertDetail);
					$this->db->update_batch('rutin_non_planning_detail', $arrUpdateDetail, 'id');
				} else if ($tipe_pr == 'pr asset') {
					$this->db->select('a.*, b.nama_asset as nm_barang, "Pcs" as satuan, b.qty');
					$this->db->from('tran_pr_header a');
					$this->db->join('asset_planning b', 'b.no_pr = a.no_pr', 'left');
					$this->db->where('a.no_pr', $no_pr);
					$get_detail_pr = $this->db->get()->result_array();
					$arrInsertDetail = [];
					$arrUpdateDetail = [];
					foreach ($get_detail_pr as $detail_pr) :
						if (isset($_POST['price_input_' . $detail_pr['id']])) {
							$arrInsertDetail[] = [
								'id_detail' => $detail_pr['id'],
								'id_kasbon' => $no_doc,
								'no_pr' => $no_pr,
								'id_material' => $detail_pr['id'],
								'nm_material' => $detail_pr['nm_barang'],
								'qty' => $detail_pr['qty'],
								'unit' => $detail_pr['satuan'],
								'harga' => str_replace(',', '', $this->input->post('price_input_' . $detail_pr['id'])),
								'total_harga' => str_replace(',', '', $this->input->post('grand_total_' . $detail_pr['id'])),
								'created_by' => $this->auth->user_id(),
								'tipe_pr' => $tipe_pr,
								'created_date' => date('Y-m-d H:i:s')
							];

							$arrUpdateDetail[] = [
								'id' => $detail_pr['id'],
								'kasbon_created' => 1
							];
						}
					endforeach;

					$this->db->insert_batch('tr_pr_detail_kasbon', $arrInsertDetail);
					$this->db->update_batch('tran_pr_header', $arrUpdateDetail, 'id');
				} else {
					$this->db->select('a.*, if(c.nama IS NULL, e.stock_name, c.nama) as nm_barang, if(d.code IS NULL, f.code, d.code) as satuan');
					$this->db->from('material_planning_base_on_produksi_detail a');
					$this->db->join('material_planning_base_on_produksi b', 'b.so_number = a.so_number');
					$this->db->join('new_inventory_4 c', 'c.code_lv4 = a.id_material', 'left');
					$this->db->join('ms_satuan d', 'd.id = c.id_unit', 'left');
					$this->db->join('accessories e', 'e.id = a.id_material', 'left');
					$this->db->join('ms_satuan f', 'f.id = e.id_unit', 'left');
					$this->db->where('b.no_pr', $no_pr);
					$get_detail_pr = $this->db->get()->result_array();
					$arrInsertDetail = [];
					$arrUpdateDetail = [];
					foreach ($get_detail_pr as $detail_pr) :
						if (isset($_POST['price_input_' . $detail_pr['id']])) {
							$arrInsertDetail[] = [
								'id_detail' => $detail_pr['id'],
								'id_kasbon' => $no_doc,
								'no_pr' => $no_pr,
								'id_material' => $detail_pr['id_material'],
								'nm_material' => $detail_pr['nm_barang'],
								'qty' => $detail_pr['propose_purchase'],
								'unit' => $detail_pr['satuan'],
								'harga' => str_replace(',', '', $this->input->post('price_input_' . $detail_pr['id'])),
								'total_harga' => str_replace(',', '', $this->input->post('grand_total_' . $detail_pr['id'])),
								'created_by' => $this->auth->user_id(),
								'tipe_pr' => $tipe_pr,
								'created_date' => date('Y-m-d H:i:s')
							];

							$arrUpdateDetail[] = [
								'id' => $detail_pr['id'],
								'kasbon_created' => 1
							];
						}
					endforeach;

					$this->db->insert_batch('tr_pr_detail_kasbon', $arrInsertDetail);
					$this->db->update_batch('material_planning_base_on_produksi_detail', $arrUpdateDetail, 'id');
				}
			}
			if ($this->sync_kasbon_total($no_doc) <= 0) {
				$this->db->trans_rollback();
				echo json_encode(['save' => false, 'id' => $id]);
				return;
			}

			// if (is_numeric($id)) {
			// 	$result = TRUE;
			// } else {
			// 	$result = FALSE;
			// }
			if ($this->db->trans_status() === FALSE) {
				$this->db->trans_rollback();
				$result = FALSE;
			} else {
				$this->db->trans_commit();
				$result = TRUE;
			}
		}
		$param = array(
			'save' => $result,
			'id' => $id
		);
		echo json_encode($param);
	}

	public function get_kasbon($nama = '', $departement = '')
	{
		$data = $this->db->query("SELECT * FROM tr_kasbon WHERE status = 3")->result();
		$query1 = $this->db->query("
			SELECT
				a.id as id, 
				a.no_doc as no_doc, 
				a.tgl_doc as tgl_doc, 
				a.departement as departement, 
				a.nama as nama, 
				a.jumlah_kasbon as jumlah_kasbon, 
				a.keperluan as keperluan, 
				a.doc_file as doc_file, 
				a.status as status, 
				a.coa as coa, 
				a.doc_file_2 as doc_file_2, 
				a.bank_id as bank_id, 
				a.accnumber as accnumber, 
				a.accname as accname,
				a.project as project, 
				a.keterangan as keterangan,
				'' as id_expense_detail
			FROM
				tr_kasbon a
			WHERE
				(a.nama = '" . $nama . "' AND
				a.departement = '" . $departement . "' AND
				a.status = 3 AND
				(SELECT COUNT(aa.id) FROM tr_expense_detail aa JOIN tr_expense ab ON ab.no_doc = aa.no_doc WHERE aa.id_kasbon = a.no_doc AND ab.pettycash IS NULL) <= 0) OR
				(
					(SELECT COUNT(aa.id) FROM tr_expense_detail aa JOIN tr_expense ab ON aa.no_doc = ab.no_doc WHERE aa.id_kasbon = a.no_doc AND ab.pettycash IS NOT NULL) <= 0
				)
			
			UNION ALL

			SELECT
				a.id as id, 
				a.no_doc as no_doc, 
				a.tanggal as tgl_doc, 
				b.departement as departement, 
				'' as nama, 
				a.nilai as jumlah_kasbon, 
				a.nama as keperluan, 
				a.doc_file as doc_file, 
				a.status as status, 
				'' as coa, 
				'' as doc_file_2, 
				a.bank_id as bank_id, 
				a.accnumber as accnumber, 
				a.accname as accname, 
				'' as project, 
				a.keterangan as keterangan,
				a.id as id_expense_detail
			FROM
				tr_pengajuan_rutin_detail a
				LEFT JOIN tr_pengajuan_rutin b ON b.no_doc = a.no_doc
			WHERE
				a.status = '3' AND
				a.metode_pembelian = '2' AND 
				(SELECT COUNT(aa.id) FROM tr_expense aa JOIN tr_expense_detail ab ON ab.no_doc = aa.no_doc WHERE ab.id_expense_detail = a.id AND aa.status IN ('0','1','2','3')) < 1
		")->num_rows();
		if (!$query1) {
			print_r($this->db->error($query1));
			exit;
		}

		if ($query1 > 0) {

			$data = $this->db->query("
			SELECT
				a.id as id, 
				a.no_doc as no_doc, 
				a.tgl_doc as tgl_doc, 
				a.departement as departement, 
				a.nama as nama, 
				a.jumlah_kasbon as jumlah_kasbon, 
				a.keperluan as keperluan, 
				a.doc_file as doc_file, 
				a.status as status, 
				a.coa as coa, 
				a.doc_file_2 as doc_file_2, 
				a.bank_id as bank_id, 
				a.accnumber as accnumber, 
				a.accname as accname, 
				a.project as project, 
				a.keterangan as keterangan,
				'' as id_expense_detail
			FROM
				tr_kasbon a
			WHERE
				(
					a.nama = '" . $nama . "' AND
					a.departement = '" . $departement . "' AND
					a.status = 3 AND
					(SELECT COUNT(aa.id) FROM tr_expense_detail aa WHERE aa.id_kasbon = a.no_doc) <= 0 AND
					NOT EXISTS (SELECT 1 FROM tr_pr_detail_kasbon pd WHERE pd.id_kasbon = a.no_doc)
				) OR
				(
					a.id_pr IS NOT NULL AND
					NOT EXISTS (SELECT 1 FROM tr_pr_detail_kasbon pd WHERE pd.id_kasbon = a.no_doc) AND
					a.status = 3 AND
					(SELECT COUNT(aa.id) FROM tr_expense_detail aa JOIN tr_expense ab ON ab.no_doc = aa.no_doc WHERE aa.id_kasbon = a.no_doc AND ab.pettycash IS NULL) <= 0
				)
			
			UNION ALL

			SELECT
				a.id as id, 
				a.no_doc as no_doc, 
				a.tanggal as tgl_doc, 
				b.departement as departement, 
				'' as nama, 
				a.nilai as jumlah_kasbon, 
				a.nama as keperluan, 
				a.doc_file as doc_file, 
				a.status as status, 
				'' as coa, 
				'' as doc_file_2, 
				a.bank_id as bank_id, 
				a.accnumber as accnumber, 
				a.accname as accname, 
				'' as project, 
				a.keterangan as keterangan,
				a.id as id_expense_detail
			FROM
				tr_pengajuan_rutin_detail a
				LEFT JOIN tr_pengajuan_rutin b ON b.no_doc = a.no_doc
			WHERE
				a.status = '3' AND
				a.metode_pembelian = '2' AND 
				(SELECT COUNT(aa.id) FROM tr_expense aa JOIN tr_expense_detail ab ON ab.no_doc = aa.no_doc WHERE ab.id_expense_detail = a.id AND aa.status IN ('0','1','2','3')) < 1
		")->result();
			if (!$data) {
				print_r($this->db->error($data));
				exit;
			}
		} else {
			$data = false;
		}
		echo json_encode($data);
	}

	// kasbon edit
	public function kasbon_edit($id, $mod = '')
	{
		$data = $this->Expense_model->GetDataKasbon($id);

		$this->db->select('a.*, IF(b.code IS NULL, a.unit, b.code) as satuan');
		$this->db->from('tr_pr_detail_kasbon a');
		$this->db->join('ms_satuan b', 'b.id = a.unit', 'left');
		$this->db->where('a.id_kasbon', $data->no_doc);
		$get_pr_detail_kasbon = $this->db->get()->result_array();

		$list_coa_kasbon = [];
		$list_coa_kasbon = $this->Expense_model->GetCoaKasbon();

		$this->template->set('mod', $mod);
		$this->template->set('status', $this->status);
		$this->template->set('data', $data);
		$this->template->set('stsview', '');
		$this->template->set('list_detail_pr_kasbon', $get_pr_detail_kasbon);
		$this->template->set('list_coa_kasbon', $list_coa_kasbon);
		$this->template->title('Edit Kasbon');
		$this->template->page_icon('fa fa-list');
		$this->template->render('kasbon_form');
	}

	// kasbon print
	public function kasbon_print($id)
	{
		$results = $this->Expense_model->GetDataKasbon($id);

		$nmuser = $results->created_by;
		if ($results->tipe_pr !== '') {
			if ($results->tipe_pr == 'pr departemen') {
				$this->db->select('b.nm_lengkap');
				$this->db->from('rutin_non_planning_header a');
				$this->db->join('users b', 'b.id_user = a.created_by');
				$this->db->where('a.no_pr', $results->id_pr);
				$get_single_detail = $this->db->get()->row();

				$nmuser = $get_single_detail->nm_lengkap;
			}

			if ($results->tipe_pr == 'pr stok') {
				$this->db->select('b.nm_lengkap');
				$this->db->from('material_planning_base_on_produksi a');
				$this->db->join('users b', 'b.id_user = a.created_by');
				$this->db->where('a.no_pr', $results->id_pr);
				$get_single_detail = $this->db->get()->row();

				$nmuser = $get_single_detail->nm_lengkap;
			}

			if ($results->tipe_pr == 'pr asset') {
				$this->db->select('b.nm_lengkap');
				$this->db->from('tran_pr_header a');
				$this->db->join('users b', 'b.id_user = a.created_by');
				$this->db->where('a.no_pr', $results->id_pr);
				$get_single_detail = $this->db->get()->row();

				$nmuser = $get_single_detail->nm_lengkap;
			}
		}

		$data = array(
			'title'			=> 'Print Kasbon',
			'stsview'		=> 'print',
			'data'			=> $results,
			'nmuser'			=> $nmuser
		);
		$this->load->view('kasbon_print', $data);
	}
	// kasbon view
	public function kasbon_view($id, $mod = '')
	{
		$data = $this->Expense_model->GetDataKasbon($id);

		$this->db->select('a.*, b.code as satuan');
		$this->db->from('tr_pr_detail_kasbon a');
		$this->db->join('ms_satuan b', 'b.id = a.unit', 'left');
		$this->db->where('a.id_kasbon', $data->no_doc);
		$get_pr_detail_kasbon = $this->db->get()->result_array();

		$list_coa_kasbon = [];
		$list_coa_kasbon = $this->Expense_model->GetCoaKasbon();

		$this->template->set('mod', $mod);
		$this->template->set('status', $this->status);
		$this->template->set('data', $data);
		$this->template->set('stsview', 'view');
		$this->template->set('list_detail_pr_kasbon', $get_pr_detail_kasbon);
		$this->template->set('list_coa_kasbon', $list_coa_kasbon);
		$this->template->title('Kasbon Form');
		$this->template->page_icon('fa fa-list');
		$this->template->render('kasbon_form_detail');
	}
	// kasbon approval
	public function kasbon_fin()
	{
		$datawhere = ("a.status=0");
		$data = $this->Expense_model->GetListDataKasbon($datawhere);
		$this->template->set('status', $this->status);
		$this->template->set('results', $data);
		$this->template->set('stsview', 'view');
		$this->template->title('Kasbon Approval');
		$this->template->page_icon('fa fa-list');
		$this->template->render('kasbon_list_fin');
	}

	// kasbon approve
	public function kasbon_approve($id = '')
	{
		$result = false;
		if ($id != "") {
			$data = array(
				'id' => $id,
				'status' => 1,
				'st_reject' => '',
				'approved_by' => $this->auth->user_name(),
				'approved_on' => date("Y-m-d h:i:s")
			);
			$result 		= $this->All_model->dataUpdate('tr_kasbon', $data, array('id' => $id));
			$keterangan     = "SUKSES, Update data " . $id;
			$status         = 1;
			$nm_hak_akses   = $this->managePermission;
			$kode_universal = $id;
			$jumlah 		= 1;
			$sql            = $this->db->last_query();
			simpan_aktifitas($nm_hak_akses, $kode_universal, $keterangan, $jumlah, $sql, $status);
		}
		$param = array(
			'save' => $result,
			'id' => $id
		);
		echo json_encode($param);
	}

	// kasbon delete
	public function kasbon_delete($id)
	{
		$get_kasbon = $this->db->get_where('tr_kasbon', ['id' => $id])->row();

		$no_doc = $get_kasbon->no_doc;
		$get_detail_kasbon = $this->db->get_where('tr_pr_detail_kasbon', ['id_kasbon' => $no_doc])->result_array();
		// print_r($get_detail_kasbon);
		// exit;
		foreach ($get_detail_kasbon as $detail_kasbon) :
			if ($detail_kasbon['tipe_pr'] == 'pr departemen') {
				$this->db->update('rutin_non_planning_detail', ['kasbon_created' => null], ['id' => $detail_kasbon['id_detail']]);
			} else {
				$this->db->update('material_planning_base_on_produksi_detail', ['kasbon_created' => null], ['id' => $detail_kasbon['id_detail']]);
			}
		endforeach;
		$this->db->delete('tr_pr_detail_kasbon', ['id_kasbon' => $no_doc]);
		$result = $this->All_model->dataDelete('tr_kasbon', array('id' => $id));
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
		} else {
			$this->db->trans_commit();
		}
		$param = array('delete' => $result);
		echo json_encode($param);
	}

	// list
	public function index()
	{
		$data = $this->Expense_model->GetListData(array('nama' => $this->auth->user_name(), 'pettycash' => null, 'exp_pib' => null));
		$data_detail = $this->Expense_model->GetListDataAll(array('nama' => $this->auth->user_name(), 'pettycash' => null, 'exp_pib' => null));
		$this->template->set('results', $data);
		$this->template->set('data_detail', $data_detail);
		$this->template->set('status', $this->status);
		$this->template->page_icon('fa fa-list');
		$this->template->title('Expense Report');
		$this->template->render('index');
	}

	// create
	public function create()
	{
		$data_budget 	= $this->All_model->GetComboBudget('', 'EXPENSE', date('Y'));
		$data_pc 		= $this->All_model->GetPettyCashCombo();
		$data_coa 		= $this->Coa_expense_model->GetDataWithJenis('Expense');
		$coa_field 		= $data_coa->coa;
		$coa_array 		= explode(';', $coa_field);
		$option_coa 	= $this->All_model->GetListCoa($coa_array);

		$this->template->set('data_pc', $data_pc);
		$this->template->set('data_budget', $data_budget);
		$this->template->set('data_coa', $data_coa);
		$this->template->set('option_coa', $option_coa);

		$this->template->render('form');
	}

	// edit
	public function edit($id)
	{
		$data 			= $this->Expense_model->GetDataHeader($id);
		if ($this->is_report_expense($data)) {
			$this->render_report_form($data, '');
			return;
		}
		$data_detail	= $this->Expense_model->GetDataDetail($data->no_doc);
		$data_budget 	= $this->All_model->GetComboBudget('', 'EXPENSE', date('Y'));
		$data_pc 		= $this->All_model->GetPettyCashCombo();
		$data_coa 		= $this->Coa_expense_model->GetDataWithJenis('Expense');
		$coa_field 		= $data_coa->coa;
		$coa_array 		= explode(';', $coa_field);
		$option_coa 	= $this->All_model->GetListCoa($coa_array);

		$this->template->set('option_coa', $option_coa);
		$this->template->set('data_pc', $data_pc);
		$this->template->set('data_budget', $data_budget);
		$this->template->set('data_detail', $data_detail);
		$this->template->set('status', $this->status);
		$this->template->set('data', $data);
		$this->template->set('stsview', '');
		$this->template->page_icon('fa fa-list');
		$this->template->render('form');
	}

	// view
	public function view($id)
	{
		$data = $this->Expense_model->GetDataHeader($id);
		if ($this->is_report_expense($data)) {
			$this->render_report_form($data, 'view');
			return;
		}
		$data_detail	= $this->Expense_model->GetDataDetail($data->no_doc);
		$data_budget = $this->All_model->GetComboBudget('', 'EXPENSE', date('Y'));
		$data_pc = $this->All_model->GetPettyCashCombo();

		$get_exp_kasbon = $this->db->select('id_kasbon')->get_where('tr_expense_detail', ['no_doc' => $data->no_doc, 'id_kasbon <>' => ''])->result_array();
		$data_coa 		= $this->Coa_expense_model->GetDataWithJenis('Expense');
		$coa_field 		= $data_coa->coa;
		$coa_array 		= explode(';', $coa_field);
		$option_coa 	= $this->All_model->GetListCoa($coa_array);

		$this->template->set('option_coa', $option_coa);

		$this->template->set('data_pc', $data_pc);
		$this->template->set('data_budget', $data_budget);
		$this->template->set('data_detail', $data_detail);
		$this->template->set('status', $this->status);
		$this->template->set('data', $data);
		$this->template->set('stsview', 'view');
		$this->template->set('data_exp_kasbon', $get_exp_kasbon);
		$this->template->page_icon('fa fa-list');
		$this->template->render('form');
	}
	// =====================================================================
	// Monitoring Lebih Expense (Reimburse ke Karyawan)
	// Expense dari kasbon dengan realisasi > kasbon (kurang_bayar > 0),
	// dipantau dari Request Payment sampai Pembayaran.
	// =====================================================================
	public function monitoring_lebih_expense()
	{
		$this->auth->restrict('Monitoring_Lebih_Expense.View');

		$this->template->page_icon('fa fa-money');
		$this->template->title('Monitoring Lebih Expense (Reimburse ke Karyawan)');
		$this->template->render('monitoring_lebih_expense');
	}

	public function get_monitoring_lebih_expense()
	{
		if (!has_permission('Monitoring_Lebih_Expense.View')) {
			echo json_encode(['data' => [], 'counts' => ['belum' => 0, 'approval' => 0, 'bayar' => 0, 'selesai' => 0]]);
			return;
		}

		$sql = "
			SELECT
				a.id, a.no_doc, a.id_kasbon, a.informasi, a.nama, a.tgl_doc, a.approved_on,
				a.kurang_bayar, a.status, a.sts_reject, a.sts_reject_manage, a.reject_reason,
				u.nm_lengkap,
				(SELECT rp.status FROM request_payment rp WHERE rp.no_doc = a.no_doc AND rp.tipe = 'expense' ORDER BY rp.id DESC LIMIT 1) AS rp_status,
				(SELECT rp.app_checker FROM request_payment rp WHERE rp.no_doc = a.no_doc AND rp.tipe = 'expense' ORDER BY rp.id DESC LIMIT 1) AS rp_checker,
				(SELECT pa.status FROM payment_approve pa WHERE pa.no_doc = a.no_doc AND pa.tipe = 'expense' ORDER BY pa.created_on DESC LIMIT 1) AS pa_status,
				(SELECT pa.id FROM payment_approve pa WHERE pa.no_doc = a.no_doc AND pa.tipe = 'expense' ORDER BY pa.created_on DESC LIMIT 1) AS pa_id,
				(SELECT pa.id_payment FROM payment_approve pa WHERE pa.no_doc = a.no_doc AND pa.tipe = 'expense' ORDER BY pa.created_on DESC LIMIT 1) AS pa_id_payment,
				(SELECT pa.tgl_bayar FROM payment_approve pa WHERE pa.no_doc = a.no_doc AND pa.tipe = 'expense' ORDER BY pa.created_on DESC LIMIT 1) AS pa_tgl_bayar
			FROM tr_expense a
			LEFT JOIN users u ON u.username = a.nama
			WHERE a.kurang_bayar > 0
				AND a.id_kasbon IS NOT NULL AND a.id_kasbon <> ''
				AND a.status IN (1, 2, 3)
				AND (a.pettycash IS NULL OR a.pettycash = '')
				AND a.exp_pib IS NULL
				AND a.exp_inv_po IS NULL
		";
		$params = [];
		// Tanpa akses Expense List: hanya dokumen milik sendiri
		if (!has_permission('Expense_List.View')) {
			$sql .= " AND a.nama = ?";
			$params[] = $this->auth->user_name();
		}
		$sql .= " ORDER BY a.id DESC";

		$query = $this->db->query($sql, $params);
		$rows = $query ? $query->result() : [];

		$counts = ['belum' => 0, 'approval' => 0, 'bayar' => 0, 'selesai' => 0];
		$data = [];
		foreach ($rows as $row) {
			$no_ref = '-';
			$keterangan = '-';

			if ($row->pa_status !== null && (string) $row->pa_status === '2') {
				$stage = 'selesai';
				$badge = '<span class="badge bg-green"><i class="fa fa-check"></i> Sudah Dibayar</span>';
				$no_ref = !empty($row->pa_id_payment) ? $row->pa_id_payment : $row->pa_id;
				$keterangan = !empty($row->pa_tgl_bayar) ? 'Dibayar ' . date('d M Y', strtotime($row->pa_tgl_bayar)) : '-';
			} elseif ($row->pa_status !== null) {
				$stage = 'bayar';
				$badge = '<span class="badge bg-purple"><i class="fa fa-hourglass-half"></i> Menunggu Pembayaran</span>';
				$no_ref = $row->pa_id;
			} elseif ($row->rp_status !== null) {
				$stage = 'approval';
				$badge = '<span class="badge bg-blue"><i class="fa fa-hourglass-half"></i> Menunggu Approval Request Payment</span>';
				$keterangan = ((string) $row->rp_checker === '1') ? 'Disetujui checker, menunggu management' : 'Menunggu approval checker';
			} elseif ((string) $row->status === '3') {
				// mode langsung: reimburse sudah dijurnal ke bank saat approve
				$stage = 'selesai';
				$badge = '<span class="badge bg-green"><i class="fa fa-check"></i> Selesai (dibayar saat approve)</span>';
			} else {
				$stage = 'belum';
				$badge = '<span class="badge bg-yellow"><i class="fa fa-clock-o"></i> Menunggu Diajukan Finance</span>';
				if ((string) $row->sts_reject === '1' || (string) $row->sts_reject_manage === '1') {
					$badge .= '<br><span class="badge bg-red" style="margin-top:3px;"><i class="fa fa-times-circle"></i> Ditolak di Request Payment</span>';
					$keterangan = !empty($row->reject_reason) ? htmlspecialchars($row->reject_reason) : '-';
				}
			}

			$counts[$stage]++;
			$tgl_approval = !empty($row->approved_on) ? date('d M Y', strtotime($row->approved_on)) : (!empty($row->tgl_doc) ? date('d M Y', strtotime($row->tgl_doc)) : '-');

			$data[] = [
				'stage' => $stage,
				'id' => (int) $row->id,
				'no_doc' => htmlspecialchars($row->no_doc),
				'no_kasbon' => htmlspecialchars($row->id_kasbon),
				'nama' => htmlspecialchars(!empty($row->nm_lengkap) ? $row->nm_lengkap : $row->nama),
				'informasi' => htmlspecialchars((string) $row->informasi),
				'tgl_approval' => $tgl_approval,
				'kurang_bayar' => (float) $row->kurang_bayar,
				'status' => $badge,
				'no_ref' => htmlspecialchars((string) $no_ref),
				'keterangan' => $keterangan
			];
		}

		echo json_encode(['data' => $data, 'counts' => $counts]);
	}

	// =====================================================================
	// Expense Report berdasarkan Kasbon (realisasi per item PR Non PO)
	// =====================================================================

	// Approve Expense Report kasbon: posting jurnal + update status (satu transaksi)
	private function approve_expense_report($expense)
	{
		$fail = function ($message) use ($expense) {
			echo json_encode(['save' => false, 'id' => $expense->id, 'message' => $message]);
		};

		if ((string) $expense->status !== '0') {
			return $fail('Dokumen sudah diproses atau belum diajukan. Muat ulang data.');
		}

		$kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $expense->id_kasbon])->row();
		if (empty($kasbon)) {
			return $fail('Kasbon ' . $expense->id_kasbon . ' tidak ditemukan.');
		}

		$mode = $this->expense_jurnal->mode();
		$user_name = $this->auth->user_name();

		$this->db->trans_begin();
		try {
			// 1) status dokumen
			if ($mode === Expense_jurnal::MODE_LANGSUNG) {
				$status = 3; // selesai: sisa sudah dijurnal ke bank, tidak ada request payment / verifikasi
			} else {
				$status = ($expense->kurang_bayar > 0) ? 1 : 3; // lebih expense -> Request Payment
			}

			$update = $this->db->update('tr_expense', [
				'status' => $status,
				'st_reject' => '',
				'approved_by' => $user_name,
				'approved_on' => date('Y-m-d H:i:s')
			], ['id' => $expense->id]);
			if (!$update) {
				throw new Exception('Gagal memperbarui status dokumen.');
			}
			$this->db->update('tr_expense_detail', ['status' => 2], ['no_doc' => $expense->no_doc]);

			// 2) mode langsung + lebih kasbon: catat pengembalian sebagai sudah selesai (supaya tidak muncul sebagai outstanding)
			if ($mode === Expense_jurnal::MODE_LANGSUNG && (float) $expense->lebih_bayar > 0) {
				$this->db->insert('tr_pengembalian_expense', [
					'no_doc' => $expense->no_doc,
					'transfer_coa_bank' => $expense->transfer_coa_bank,
					'transfer_tanggal' => date('Y-m-d'),
					'transfer_jumlah' => (float) $expense->lebih_bayar,
					'status' => '1',
					'created_by' => $this->auth->user_id(),
					'created_date' => date('Y-m-d H:i:s'),
					'app_by' => $this->auth->user_id(),
					'app_date' => date('Y-m-d H:i:s')
				]);
			}

			// 3) jurnal paling akhir (tabel GL MyISAM tidak bisa di-rollback).
			//    Lempar Exception bila tidak balance / COA kosong / bank belum dipilih.
			$this->expense_jurnal->post_approval($expense, $kasbon);

			if ($this->db->trans_status() === false) {
				throw new Exception('Gagal menyimpan data.');
			}
			$this->db->trans_commit();
		} catch (Exception $e) {
			$this->db->trans_rollback();
			return $fail($e->getMessage());
		}

		simpan_aktifitas($this->managePermission, $expense->id, 'SUKSES, Approve data ' . $expense->id, 1, $this->db->last_query(), 1);

		echo json_encode(['save' => true, 'id' => $expense->id, 'message' => 'Berhasil menyetujui expense.']);
	}

	// Rincian item kasbon (hasil pilihan PR Non PO di form kasbon)
	private function get_kasbon_items($no_kasbon)
	{
		$query = $this->db->query(
			"SELECT a.*, IF(b.code IS NULL, a.unit, b.code) AS satuan_name
			FROM tr_pr_detail_kasbon a
			LEFT JOIN ms_satuan b ON b.id = a.unit
			WHERE a.id_kasbon = ?
			ORDER BY a.id_detail ASC",
			[$no_kasbon]
		);

		return $query ? $query->result_array() : [];
	}

	// Kasbon belum pernah dibuatkan expense report (aturan sama dengan get_kasbon)
	private function kasbon_report_available($no_kasbon)
	{
		$query = $this->db->query(
			"SELECT COUNT(aa.id) AS jml
			FROM tr_expense_detail aa
			JOIN tr_expense ab ON ab.no_doc = aa.no_doc
			WHERE aa.id_kasbon = ? AND ab.pettycash IS NULL",
			[$no_kasbon]
		);
		$row = $query ? $query->row() : null;

		return ($row && (int) $row->jml === 0);
	}

	// Dokumen expense dibuat dari form Expense Report (id_expense_detail terisi referensi item kasbon)
	private function is_report_expense($data)
	{
		if (empty($data) || empty($data->id_kasbon) || !empty($data->pettycash)) {
			return false;
		}

		$items = $this->get_kasbon_items($data->id_kasbon);
		if (empty($items)) {
			return false;
		}
		$refs = [];
		foreach ($items as $item) {
			$refs[] = (string) $item['id_detail'];
		}

		if (!$this->db->field_exists('id_pr_detail', 'tr_expense_detail')) {
			return false;
		}

		// baris dokumen report ditandai id_pr_detail = id_detail item kasbon
		$rows = $this->db->select('id_pr_detail')->get_where('tr_expense_detail', ['no_doc' => $data->no_doc])->result_array();
		foreach ($rows as $row) {
			if ($row['id_pr_detail'] !== null && in_array((string) $row['id_pr_detail'], $refs, true)) {
				return true;
			}
		}

		return false;
	}

	// pilihan COA expense (sama dengan form expense biasa)
	private function get_report_coa_options()
	{
		$data_coa = $this->Coa_expense_model->GetDataWithJenis('Expense');
		$coa_array = (!empty($data_coa) && !empty($data_coa->coa)) ? explode(';', $data_coa->coa) : [];

		return $this->All_model->GetListCoa($coa_array);
	}

	// pilihan COA di form report = daftar COA Expense + COA bawaan/tersimpan tiap item
	private function report_coa_options($detail_items)
	{
		$options = [];
		foreach ($this->get_report_coa_options() as $no => $label) {
			if ((string) $no !== '0') {
				$options[$no] = $label;
			}
		}

		foreach ($detail_items as $item) {
			foreach (['coa', 'coa_default'] as $key) {
				$code = $item[$key];
				if ($code !== '' && !isset($options[$code])) {
					$row = $this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $code])->row();
					$options[$code] = $code . (!empty($row) ? ' - ' . $row->nama : '');
				}
			}
		}

		return $options;
	}

	// COA bawaan item dari PR (bila ada). Hanya pr departemen yang menyimpan COA di detailnya.
	private function get_item_default_coa($item)
	{
		if (isset($item['tipe_pr']) && $item['tipe_pr'] == 'pr departemen' && !empty($item['id_detail'])) {
			// kolom coa per item belum tentu ada di semua database
			if (!$this->db->field_exists('coa', 'rutin_non_planning_detail')) {
				return '';
			}
			$query = $this->db->select('coa')->get_where('rutin_non_planning_detail', ['id' => $item['id_detail']]);
			$row = $query ? $query->row() : null;
			if (!empty($row) && !empty($row->coa)) {
				return $row->coa;
			}
		}

		return '';
	}

	// Susun baris form: kasbon awal + realisasi (default = kasbon, atau data tersimpan saat edit/view)
	private function build_report_items($kasbon, $no_doc = '')
	{
		if (empty($kasbon)) {
			return [];
		}

		$items = $this->get_kasbon_items($kasbon->no_doc);

		$saved = [];
		$files = [];
		if ($no_doc !== '') {
			// baris realisasi = baris tanpa id_kasbon, ditandai id_pr_detail (baris kasbon dilewati)
			foreach ($this->db->get_where('tr_expense_detail', ['no_doc' => $no_doc])->result_array() as $row) {
				if ($row['id_pr_detail'] !== null && ($row['id_kasbon'] === null || $row['id_kasbon'] === '')) {
					$saved[(string) $row['id_pr_detail']] = $row;
				}
			}
			if ($this->db->table_exists('tr_expense_detail_file')) {
				foreach ($this->db->order_by('id', 'ASC')->get_where('tr_expense_detail_file', ['no_doc' => $no_doc])->result() as $file) {
					$files[$file->id_detail][] = $file;
				}
			}
		}

		$result = [];
		foreach ($items as $item) {
			$ref = (string) $item['id_detail'];
			$qty_kasbon = (float) $item['qty'];
			$harga_kasbon = (float) $item['harga'];
			$total_kasbon = (float) $item['total_harga'];
			$row = isset($saved[$ref]) ? $saved[$ref] : null;
			$default_coa = $this->get_item_default_coa($item);

			// dokumen tersimpan tanpa baris realisasi berarti item itu tidak terealisasi (0)
			if ($no_doc !== '') {
				$qty = $row ? (float) $row['qty'] : 0;
				$harga = $row ? (float) $row['harga'] : 0;
			} else {
				$qty = $qty_kasbon;
				$harga = $harga_kasbon;
			}

			$result[] = [
				'ref' => $ref,
				'id_detail' => $row ? $row['id'] : '',
				'deskripsi' => $row ? $row['deskripsi'] : $item['nm_material'],
				'keterangan' => $row ? $row['keterangan'] : (!empty($item['no_pr']) ? 'No. PR: ' . $item['no_pr'] : ''),
				'tanggal' => $row ? $row['tanggal'] : (!empty($kasbon->tgl_doc) ? $kasbon->tgl_doc : date('Y-m-d')),
				'coa' => ($row && !empty($row['coa'])) ? $row['coa'] : $default_coa,
				'coa_default' => $default_coa,
				'satuan' => $item['satuan_name'],
				'qty_kasbon' => $qty_kasbon,
				'harga_kasbon' => $harga_kasbon,
				'total_kasbon' => $total_kasbon,
				'qty' => $qty,
				'harga' => $harga,
				'files' => ($row && isset($files[$row['id']])) ? $files[$row['id']] : []
			];
		}

		return $result;
	}

	private function render_report_form($data, $stsview)
	{
		$kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $data->id_kasbon])->row();

		$this->template->set('data', $data);
		$detail_items = $this->build_report_items($kasbon, $data->no_doc);
		$this->template->set('data_kasbon', $kasbon);
		$this->template->set('detail_items', $detail_items);
		$this->template->set('option_coa', $this->report_coa_options($detail_items));
		$this->load->library('expense_jurnal');
		$this->template->set('kasbon_mode', $this->expense_jurnal->mode());
		$this->template->set('list_bank', $this->expense_jurnal->bank_options());
		$this->template->set('status', $this->status);
		$this->template->set('stsview', $stsview);
		$this->template->set('files_table_ok', $this->db->table_exists('tr_expense_detail_file'));
		$this->template->page_icon('fa fa-list');
		$this->template->render('form_report');
	}

	// daftar kasbon (punya rincian PR Non PO) yang belum dilaporkan, untuk modal di halaman list
	public function get_kasbon_report()
	{
		if (!has_permission('Expense.Add')) {
			echo json_encode([]);
			return;
		}

		$query = $this->db->query(
			"SELECT a.id, a.no_doc, a.tgl_doc, a.keperluan, a.keterangan, a.jumlah_kasbon
			FROM tr_kasbon a
			WHERE a.status = 3
			AND a.id > " . self::KASBON_ID_ALUR_LAMA . "
			AND EXISTS (SELECT 1 FROM tr_pr_detail_kasbon pd WHERE pd.id_kasbon = a.no_doc)
			AND NOT EXISTS (
				SELECT 1 FROM tr_expense_detail aa
				JOIN tr_expense ab ON ab.no_doc = aa.no_doc
				WHERE aa.id_kasbon = a.no_doc AND ab.pettycash IS NULL
			)
			ORDER BY a.tgl_doc DESC, a.id DESC"
		);

		echo json_encode($query ? $query->result_array() : []);
	}

	// form pertanggungjawaban kasbon
	public function create_report($no_kasbon = '')
	{
		$no_kasbon = urldecode($no_kasbon);

		if (!has_permission('Expense.Add')) {
			echo '<div class="alert alert-danger">Anda tidak memiliki akses untuk membuat Expense Report.</div>';
			return;
		}

		// struktur database yang dibutuhkan (lihat sql/expense_report_kasbon_jurnal.sql)
		if (!$this->db->field_exists('id_pr_detail', 'tr_expense_detail') || !$this->db->field_exists('no_pr', 'tr_expense_detail') || !$this->db->table_exists('tr_expense_detail_file') || !$this->db->field_exists('keterangan_kurang_bayar', 'tr_expense')) {
			echo '<div class="alert alert-danger">Struktur database belum lengkap untuk Expense Report kasbon (kolom tr_expense_detail.id_pr_detail / no_pr, tr_expense.keterangan_kurang_bayar, atau tabel tr_expense_detail_file). Jalankan sql/expense_report_kasbon_jurnal.sql terlebih dahulu.</div>';
			return;
		}

		$kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $no_kasbon, 'status' => 3])->row();
		if (empty($kasbon)) {
			echo '<div class="alert alert-danger">Kasbon tidak ditemukan atau belum disetujui.</div>';
			return;
		}
		if (!$this->kasbon_report_available($no_kasbon)) {
			echo '<div class="alert alert-danger">Kasbon ' . htmlspecialchars($no_kasbon) . ' sudah dibuatkan Expense Report.</div>';
			return;
		}

		$detail_items = $this->build_report_items($kasbon);
		if (empty($detail_items)) {
			echo '<div class="alert alert-danger">Kasbon ini tidak memiliki rincian item PR Non PO.</div>';
			return;
		}

		$this->template->set('data_kasbon', $kasbon);
		$this->template->set('detail_items', $detail_items);
		$this->template->set('option_coa', $this->report_coa_options($detail_items));
		$this->load->library('expense_jurnal');
		$this->template->set('kasbon_mode', $this->expense_jurnal->mode());
		$this->template->set('list_bank', $this->expense_jurnal->bank_options());
		$this->template->set('status', $this->status);
		$this->template->set('stsview', '');
		$this->template->set('files_table_ok', $this->db->table_exists('tr_expense_detail_file'));
		$this->template->page_icon('fa fa-list');
		$this->template->render('form_report');
	}

	// upload multi file (bon/bukti). Return array nama file; lempar Exception bila ada yang gagal
	private function upload_report_files($field, &$uploaded)
	{
		$names = [];
		if (empty($_FILES[$field]['name']) || !is_array($_FILES[$field]['name'])) {
			return $names;
		}

		$dir = FCPATH . 'uploads/expense/';
		if (!is_dir($dir)) {
			@mkdir($dir, 0775, true);
		}

		$this->load->library('upload');
		$config = [
			'upload_path' => $dir,
			'allowed_types' => 'jpg|jpeg|png|pdf',
			'max_size' => 10240,
			'encrypt_name' => true,
			'remove_spaces' => true
		];

		$source = $_FILES[$field];
		foreach ($source['name'] as $i => $name) {
			if ($name === '' || empty($source['tmp_name'][$i])) {
				continue;
			}

			$_FILES['report_single_file'] = [
				'name' => $name,
				'type' => $source['type'][$i],
				'tmp_name' => $source['tmp_name'][$i],
				'error' => $source['error'][$i],
				'size' => $source['size'][$i]
			];

			$this->upload->initialize($config);
			if ($this->upload->do_upload('report_single_file')) {
				$info = $this->upload->data();
				$names[] = $info['file_name'];
				$uploaded[] = $dir . $info['file_name'];
			} else {
				throw new Exception('Gagal upload file "' . $name . '": ' . strip_tags($this->upload->display_errors('', '')));
			}
		}

		return $names;
	}

	// simpan expense report kasbon. Nominal dihitung ulang di server dari rincian kasbon.
	private function save_expense_report()
	{
		$fail = function ($message) {
			echo json_encode(['save' => false, 'message' => $message]);
		};
		$num = function ($value) {
			return (float) str_replace(',', '', (string) $value);
		};

		$id = trim((string) $this->input->post('id'));
		$no_kasbon = trim((string) $this->input->post('no_doc_kasbon'));
		$informasi = trim((string) $this->input->post('informasi'));
		$tgl_doc = (string) $this->input->post('tgl_doc');

		if (!$this->db->table_exists('tr_expense_detail_file')) {
			return $fail('Tabel tr_expense_detail_file belum dibuat. Jalankan sql/create_tr_expense_detail_file.sql terlebih dahulu.');
		}
		if (!$this->db->field_exists('id_pr_detail', 'tr_expense_detail') || !$this->db->field_exists('no_pr', 'tr_expense_detail')) {
			return $fail('Kolom id_pr_detail / no_pr belum ada di tabel tr_expense_detail.');
		}
		if (!$this->db->field_exists('keterangan_kurang_bayar', 'tr_expense')) {
			return $fail('Kolom keterangan_kurang_bayar belum ada di tabel tr_expense. Jalankan sql/expense_report_kasbon_jurnal.sql terlebih dahulu.');
		}
		if ($informasi === '') {
			return $fail('Keterangan laporan expense wajib diisi!');
		}
		if ($tgl_doc === '' || !strtotime($tgl_doc)) {
			return $fail('Tanggal dokumen tidak valid!');
		}

		// --- validasi dokumen & kasbon ---
		$expense = null;
		if ($id !== '') {
			if (!has_permission('Expense.Manage')) {
				return $fail('Anda tidak memiliki akses untuk mengubah Expense Report.');
			}
			$expense = $this->db->get_where('tr_expense', ['id' => $id])->row();
			if (empty($expense) || (string) $expense->id_kasbon !== $no_kasbon || !in_array((string) $expense->status, ['0', '9'], true)) {
				return $fail('Dokumen tidak dapat diubah.');
			}
			$kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $no_kasbon])->row();
		} else {
			if (!has_permission('Expense.Add')) {
				return $fail('Anda tidak memiliki akses untuk membuat Expense Report.');
			}
			$kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $no_kasbon, 'status' => 3])->row();
			if (!empty($kasbon) && !$this->kasbon_report_available($no_kasbon)) {
				return $fail('Kasbon ini sudah dibuatkan Expense Report.');
			}
		}
		if (empty($kasbon)) {
			return $fail('Kasbon tidak ditemukan atau belum disetujui.');
		}

		$kasbon_items = $this->get_kasbon_items($no_kasbon);
		if (empty($kasbon_items)) {
			return $fail('Kasbon ini tidak memiliki rincian item PR Non PO.');
		}

		// --- baca isian form per item ---
		$post_ref = (array) $this->input->post('ref_detail');
		$post_key = (array) $this->input->post('detail_id');
		$post_qty = (array) $this->input->post('qty');
		$post_harga = (array) $this->input->post('harga');
		$post_deskripsi = (array) $this->input->post('deskripsi');
		$post_keterangan = (array) $this->input->post('keterangan');
		$post_tanggal = (array) $this->input->post('tanggal');
		$post_coa = (array) $this->input->post('coa');

		$allowed_coa = [];
		foreach ($this->get_report_coa_options() as $no => $label) {
			$allowed_coa[(string) $no] = true;
		}

		$index_by_ref = [];
		foreach ($post_ref as $i => $ref) {
			$index_by_ref[(string) $ref] = $i;
		}

		$no_doc_existing = $expense ? $expense->no_doc : '';
		$total_kasbon = 0;
		$total_expense = 0;
		$lines = [];
		$missing_proof = [];
		foreach ($kasbon_items as $item) {
			$ref = (string) $item['id_detail'];
			if (!isset($index_by_ref[$ref])) {
				return $fail('Rincian item kasbon tidak lengkap, silakan muat ulang form.');
			}
			$i = $index_by_ref[$ref];
			$key = isset($post_key[$i]) ? (string) $post_key[$i] : '';

			// kolom qty & harga di tr_expense_detail bertipe bilangan bulat
			$qty = round($num(isset($post_qty[$i]) ? $post_qty[$i] : 0));
			$harga = round($num(isset($post_harga[$i]) ? $post_harga[$i] : 0));
			if ($qty < 0 || $harga < 0) {
				return $fail('Qty dan harga realisasi tidak boleh negatif!');
			}
			$expense_line = $qty * $harga;

			// COA expense per item (tujuan debit jurnal)
			$coa_line = isset($post_coa[$i]) ? trim((string) $post_coa[$i]) : '';
			$default_coa = $this->get_item_default_coa($item);
			if ($expense_line > 0) {
				if ($coa_line === '' || $coa_line === '0') {
					return $fail('Pilih Akun COA untuk item: ' . $item['nm_material']);
				}
				if (!isset($allowed_coa[$coa_line]) && $coa_line !== $default_coa) {
					return $fail('Akun COA tidak valid untuk item: ' . $item['nm_material']);
				}
			}

			$tanggal = isset($post_tanggal[$i]) ? $post_tanggal[$i] : '';
			$tanggal = ($tanggal !== '' && strtotime($tanggal)) ? date('Y-m-d', strtotime($tanggal)) : date('Y-m-d', strtotime($tgl_doc));

			$kept = array_values(array_filter((array) $this->input->post('existing_files_' . $key)));
			$has_new = (!empty($_FILES['doc_files_' . $key]['name']) && is_array($_FILES['doc_files_' . $key]['name']) && $_FILES['doc_files_' . $key]['name'][0] !== '');
			$has_existing = false;
			if ($expense && !empty($kept)) {
				$existing_detail = $this->db->where('id_kasbon IS NULL', null, false)->get_where('tr_expense_detail', ['no_doc' => $no_doc_existing, 'id_pr_detail' => $ref])->row();
				if (!empty($existing_detail)) {
					$has_existing = $this->db->where('no_doc', $no_doc_existing)->where('id_detail', $existing_detail->id)->where_in('id', $kept)->count_all_results('tr_expense_detail_file') > 0;
				}
			}

			$deskripsi = trim(isset($post_deskripsi[$i]) ? (string) $post_deskripsi[$i] : '');
			if ($deskripsi === '') {
				$deskripsi = $item['nm_material'];
			}
			if ($expense_line > 0 && !$has_new && !$has_existing) {
				$missing_proof[] = $deskripsi;
			}

			$lines[] = [
				'ref' => $ref,
				'key' => $key,
				'deskripsi' => $deskripsi,
				'keterangan' => isset($post_keterangan[$i]) ? (string) $post_keterangan[$i] : '',
				'tanggal' => $tanggal,
				'qty' => $qty,
				'harga' => $harga,
				'expense' => $expense_line,
				'coa' => $coa_line,
				'no_pr' => isset($item['no_pr']) ? $item['no_pr'] : null,
				'kasbon' => (float) $item['total_harga'],
				'kasbon_qty' => (float) $item['qty'],
				'kasbon_harga' => (float) $item['harga'],
				'kasbon_nama' => $item['nm_material'],
				'kept' => $kept
			];

			$total_kasbon += (float) $item['total_harga'];
			$total_expense += $expense_line;
		}

		$total_kasbon = round($total_kasbon, 2);
		$total_expense = round($total_expense, 2);

		if ($total_expense <= 0) {
			return $fail('Total realisasi pengeluaran harus lebih dari 0!');
		}
		if (!empty($missing_proof)) {
			return $fail('Bon / Bukti wajib dilampirkan untuk setiap item yang ada realisasinya. Belum ada bukti pada: ' . implode(', ', $missing_proof));
		}

		// --- selisih kasbon vs realisasi ---
		$selisih = round($total_kasbon - $total_expense, 2);
		$lebih_bayar = ($selisih > 0) ? $selisih : null;
		$kurang_bayar = ($selisih < 0) ? abs($selisih) : null;

		$this->load->library('expense_jurnal');
		$mode = $this->expense_jurnal->mode();

		// mode langsung: rekening bank untuk sisa kasbon / reimburse dipilih di form
		$transfer_bank = null;
		if ($mode === Expense_jurnal::MODE_LANGSUNG && $selisih != 0) {
			$transfer_bank = trim((string) $this->input->post('transfer_coa_bank'));
			if ($transfer_bank === '' || !array_key_exists($transfer_bank, $this->expense_jurnal->bank_options())) {
				return $fail(($selisih > 0) ? 'Pilih rekening bank penerima pengembalian kelebihan kasbon!' : 'Pilih rekening bank pembayaran reimburse!');
			}
		}

		// Lebih kasbon (mode verifikasi): pengembalian selalu Transfer Bank.
		// Bukti transfer diupload belakangan di menu Pengembalian Expense, bukan di form ini.
		$pengembalian = ($selisih > 0 && $mode === Expense_jurnal::MODE_VERIFIKASI) ? '2' : '';

		// --- simpan ---
		$uploaded = [];
		$remove_after_commit = [];
		$user_name = $this->auth->user_name();
		$data_user = $this->db->get_where('users', ['id_user' => $this->auth->user_id()])->row();

		$this->db->trans_begin();
		try {
			// bukti pengembalian lama (bila ada) dibiarkan apa adanya
			$bukti_lama = ($expense && !empty($expense->bukti_pengembalian)) ? $expense->bukti_pengembalian : null;

			$header = [
				'tgl_doc' => date('Y-m-d', strtotime($tgl_doc)),
				'informasi' => $informasi,
				'bank_id' => $this->input->post('bank_id'),
				'accnumber' => $this->input->post('accnumber'),
				'accname' => $this->input->post('accname'),
				'jumlah' => $total_expense,
				'tipe_pengembalian' => $pengembalian,
				'tipe_penggantian' => '',
				'bukti_pengembalian' => $bukti_lama,
				'lebih_bayar' => $lebih_bayar,
				'kurang_bayar' => $kurang_bayar,
				'id_kasbon' => $no_kasbon,
				'transfer_coa_bank' => $transfer_bank,
				'status' => 0
			];
			if ($this->db->field_exists('total_kasbon', 'tr_expense')) {
				$header['total_kasbon'] = $total_kasbon;
			}
			// alasan lebih expense (hanya disimpan bila realisasi > kasbon)
			$ket_kurang = trim((string) $this->input->post('keterangan_kurang_bayar'));
			$header['keterangan_kurang_bayar'] = ($kurang_bayar !== null && $ket_kurang !== '') ? $ket_kurang : null;

			if ($expense) {
				$no_doc = $expense->no_doc;
				$header['st_reject'] = null;
				$header['modified_by'] = $user_name;
				$header['modified_on'] = date('Y-m-d H:i:s');
				if (!$this->db->update('tr_expense', $header, ['id' => $expense->id])) {
					throw new Exception('Gagal memperbarui dokumen expense.');
				}
				$id = $expense->id;
			} else {
				$no_doc = $this->All_model->GetAutoGenerate('format_expense');
				$header['no_doc'] = $no_doc;
				$header['departement'] = !empty($data_user) ? $data_user->department_id : '';
				$header['nama'] = $user_name;
				$header['approval'] = $this->input->post('approval');
				$header['pettycash'] = null;
				$header['bon_bukti'] = '';
				$header['created_by'] = $user_name;
				$header['created_on'] = date('Y-m-d H:i:s');
				if (!$this->db->insert('tr_expense', $header)) {
					throw new Exception('Gagal menyimpan dokumen expense.');
				}
				$id = $this->db->insert_id();
			}

			// Bentuk data sama dengan expense kasbon lama (dibaca jurnal & request payment):
			//  - baris kasbon   : id_kasbon terisi, kasbon = nilai kasbon, expense = 0   (kredit akun kasbon)
			//  - baris realisasi: id_kasbon kosong, kasbon = 0, expense = realisasi      (debit akun expense)
			// Keduanya ditandai id_pr_detail = id item kasbon agar form bisa dibentuk ulang.
			$kasbon_coa = !empty($kasbon->coa) ? $kasbon->coa : '';
			$kasbon_tanggal = !empty($kasbon->tgl_doc) ? $kasbon->tgl_doc : date('Y-m-d', strtotime($tgl_doc));

			$save_row = function ($existing, $row) use ($user_name) {
				if ($existing) {
					$row['modified_by'] = $user_name;
					$row['modified_on'] = date('Y-m-d H:i:s');
					if (!$this->db->update('tr_expense_detail', $row, ['id' => $existing->id])) {
						throw new Exception('Gagal memperbarui rincian expense.');
					}
					return $existing->id;
				}
				$row['created_by'] = $user_name;
				$row['created_on'] = date('Y-m-d H:i:s');
				if (!$this->db->insert('tr_expense_detail', $row)) {
					throw new Exception('Gagal menyimpan rincian expense.');
				}
				return $this->db->insert_id();
			};

			foreach ($lines as $line) {
				// 1) baris kasbon
				$existing_kasbon = $this->db->get_where('tr_expense_detail', ['no_doc' => $no_doc, 'id_pr_detail' => $line['ref'], 'id_kasbon' => $no_kasbon])->row();
				$save_row($existing_kasbon, [
					'no_doc' => $no_doc,
					'deskripsi' => $line['kasbon_nama'],
					'keterangan' => !empty($line['no_pr']) ? 'No. PR: ' . $line['no_pr'] : '',
					'qty' => $line['kasbon_qty'],
					'harga' => $line['kasbon_harga'],
					'total_harga' => $line['kasbon'],
					'kasbon' => $line['kasbon'],
					'expense' => 0,
					'status' => 1,
					'tanggal' => $kasbon_tanggal,
					'coa' => $kasbon_coa,
					'id_kasbon' => $no_kasbon,
					'id_pr_detail' => $line['ref'],
					'no_pr' => $line['no_pr']
				]);

				// 2) baris realisasi (hanya bila ada realisasi)
				$existing = $this->db->where('id_kasbon IS NULL', null, false)->get_where('tr_expense_detail', ['no_doc' => $no_doc, 'id_pr_detail' => $line['ref']])->row();

				if ($line['expense'] <= 0) {
					if ($existing) {
						foreach ($this->db->get_where('tr_expense_detail_file', ['no_doc' => $no_doc, 'id_detail' => $existing->id])->result() as $old_file) {
							$remove_after_commit[] = FCPATH . 'uploads/expense/' . basename($old_file->doc_file);
						}
						$this->db->delete('tr_expense_detail_file', ['no_doc' => $no_doc, 'id_detail' => $existing->id]);
						$this->db->delete('tr_expense_detail', ['id' => $existing->id]);
					}
					continue;
				}

				$detail_pk = $save_row($existing, [
					'no_doc' => $no_doc,
					'deskripsi' => $line['deskripsi'],
					'keterangan' => $line['keterangan'],
					'qty' => $line['qty'],
					'harga' => $line['harga'],
					'total_harga' => $line['expense'],
					'kasbon' => 0,
					'expense' => $line['expense'],
					'status' => 1,
					'tanggal' => $line['tanggal'],
					'coa' => $line['coa'],
					'id_kasbon' => null,
					'id_pr_detail' => $line['ref'],
					'no_pr' => $line['no_pr']
				]);

				// lampiran lama yang dihapus user
				$this->db->where('no_doc', $no_doc)->where('id_detail', $detail_pk);
				if (!empty($line['kept'])) {
					$this->db->where_not_in('id', $line['kept']);
				}
				foreach ($this->db->get('tr_expense_detail_file')->result() as $old_file) {
					$remove_after_commit[] = FCPATH . 'uploads/expense/' . basename($old_file->doc_file);
					$this->db->delete('tr_expense_detail_file', ['id' => $old_file->id]);
				}

				// lampiran baru
				$new_files = $this->upload_report_files('doc_files_' . $line['key'], $uploaded);
				foreach ($new_files as $file_name) {
					$this->db->insert('tr_expense_detail_file', [
						'no_doc' => $no_doc,
						'id_detail' => $detail_pk,
						'doc_file' => $file_name,
						'created_by' => $user_name
					]);
				}

				// doc_file (kompatibilitas tampilan lama) = lampiran pertama
				$first_file = $this->db->order_by('id', 'ASC')->get_where('tr_expense_detail_file', ['no_doc' => $no_doc, 'id_detail' => $detail_pk], 1)->row();
				$this->db->update('tr_expense_detail', ['doc_file' => $first_file ? $first_file->doc_file : ''], ['id' => $detail_pk]);
			}

			if ($this->db->trans_status() === false) {
				throw new Exception('Gagal menyimpan data ke database.');
			}
			$this->db->trans_commit();
		} catch (Exception $e) {
			$this->db->trans_rollback();
			foreach ($uploaded as $file_path) {
				@unlink($file_path);
			}
			return $fail($e->getMessage());
		}

		foreach ($remove_after_commit as $file_path) {
			@unlink($file_path);
		}

		echo json_encode(['save' => true, 'id' => $id, 'no_doc' => $no_doc]);
	}

	// print
	public function expense_print($id)
	{
		$response = $this->Expense_model->GetDataHeader($id);
		$data_detail	= $this->Expense_model->GetDataDetail($response->no_doc);
		$data = array(
			'status'		=> $this->status,
			'data_detail'	=> $data_detail,
			'data'			=> $response,
		);
		$this->load->view('expense_print', $data);
	}
	public function expense_pettycash_print($id)
	{
		$response = $this->Expense_model->GetDataHeader($id);
		$data_detail	= $this->Expense_model->GetDataDetail($response->no_doc);
		$data = array(
			'status'		=> $this->status,
			'data_detail'	=> $data_detail,
			'data'			=> $response,
		);
		$this->load->view('expense_pettycash_print', $data);
	}
	public function list_expense_approval()
	{

		$data = $this->Expense_model->GetListData('status=0');

		$this->db->select('a.*, IF(SUM(b.total_harga) IS NULL, 0, SUM(b.total_harga)) as nominal, c.username as nmuser, d.username as nmapproval');
		$this->db->from('tr_expense a');
		$this->db->join('tr_expense_detail b', 'b.no_doc = a.no_doc', 'left');
		$this->db->join('users c', 'a.nama=c.username', 'left');
		$this->db->join('users d', 'a.approval=d.username', 'left');
		$this->db->where('a.status', 0);
		$this->db->where('b.id_kasbon IS NULL');
		$this->db->group_by('a.no_doc');
		$data = $this->db->get()->result();

		$this->template->set('status', $this->status);
		$this->template->set('data', $data);
		$this->template->page_icon('fa fa-list');
		$this->template->title('Expense Approval');
		$this->template->render('index_approval');
	}
	public function expense_list_all()
	{
		$data = $this->Expense_model->GetListData();
		$data_detail = $this->Expense_model->GetListDataAll();
		$this->template->page_icon('fa fa-list');
		$this->template->title('Expense Report List');
		$this->template->set('status', $this->status);
		$this->template->set('results', $data);
		$this->template->set('data_detail', $data_detail);
		$this->template->set('export_url', 'expense/download_excel/all');
		$this->template->render('index');
	}
	public function approval($id)
	{
		$data 			= $this->Expense_model->GetDataHeader($id);
		if ($this->is_report_expense($data)) {
			$this->render_report_form($data, 'approval');
			return;
		}
		$data_detail 	= $this->Expense_model->GetDataDetail($data->no_doc);
		$data_budget 	= $this->All_model->GetComboBudget('', 'EXPENSE', date('Y'));
		$get_exp_kasbon = $this->db->select('id_kasbon')->get_where('tr_expense_detail', ['no_doc' => $data->no_doc, 'id_kasbon <>' => ''])->result_array();
		$data_coa 		= $this->Coa_expense_model->GetDataWithJenis('Expense');
		$coa_field 		= $data_coa->coa;
		$coa_array 		= explode(';', $coa_field);
		$option_coa 	= $this->All_model->GetListCoa($coa_array);
		$this->template->set('option_coa', $option_coa);
		$this->template->set('data_budget', $data_budget);
		$this->template->set('data_detail', $data_detail);
		$this->template->set('status', $this->status);
		$this->template->set('data', $data);
		if (!empty($get_exp_kasbon)) {
			$this->template->set('data_exp_kasbon', $get_exp_kasbon);
		}
		$this->template->set('stsview', 'approval');
		$this->template->page_icon('fa fa-list');
		if ($data->pettycash != "") {
			$data_budget = $this->All_model->GetPettyCashComboCoa($data->pettycash);
			$data_pc = $this->All_model->GetOneTable('ms_petty_cash', '', 'nama');
			$this->template->set('data_pc', $data_pc);
			$this->template->set('data_budget', $data_budget);
			$this->template->render('form_pc');
		} else {
			$this->template->render('form');
		}
	}

	// approve
	public function approve($id = '')
	{
		$result = false;
		if ($id != "") {
			$get_expense 		= $this->db->get_where('tr_expense', ['id' => $id])->row();
			$get_expense_detail = $this->db->get_where('tr_expense_detail', ['no_doc' => $get_expense->no_doc])->result();

			// Expense Report kasbon: approve + jurnal (alur sendiri)
			$this->load->library('expense_jurnal');
			if ($this->expense_jurnal->is_report_expense($get_expense)) {
				$this->approve_expense_report($get_expense);
				return;
			}

			if ($get_expense->id_kasbon != null && $get_expense->kurang_bayar > 0) {
				$data = array(
					array(
						'id' => $id,
						'status' => 1,
						'st_reject' => "",
						'approved_by' => $this->auth->user_name(),
						'approved_on' => date("Y-m-d h:i:s")
					)
				);
			} else if ($get_expense->id_kasbon != null && $get_expense->kurang_bayar == null) {
				$data = array(
					array(
						'id' => $id,
						'status' => 3,
						'st_reject' => "",
						'approved_by' => $this->auth->user_name(),
						'approved_on' => date("Y-m-d h:i:s")
					)
				);
			} else if ($get_expense->id_kasbon != null && $get_expense->lebih_bayar != null) {
				$data = array(
					array(
						'id' => $id,
						'status' => 3,
						'st_reject' => "",
						'approved_by' => $this->auth->user_name(),
						'approved_on' => date("Y-m-d h:i:s")
					)
				);
			} else {
				$data = array(
					array(
						'id' => $id,
						'status' => 1,
						'st_reject' => "",
						'approved_by' => $this->auth->user_name(),
						'approved_on' => date("Y-m-d h:i:s")
					)
				);
			}
			$result = $this->Expense_model->update_batch($data, 'id');

			$nilai_expense = 0;
			foreach ($get_expense_detail as $item) {
				$nilai_expense += $item->expense;
				$detail = array(
					'status' => 2,
				);
				$this->db->update('tr_expense_detail', $detail, ['id' => $item->id]);
			}

			// if ($get_expense->pettycash !== '' && $get_expense->pettycash !== null) {
			// 	$get_pettycash = $this->db->get_where('ms_petty_cash', ['nama' => $get_expense->pettycash])->row();

			// 	$nilai_update_pettycash = ($get_pettycash->budget - $nilai_expense);

			// 	$this->db->update('ms_petty_cash', ['budget' => $nilai_update_pettycash], ['id' => $get_pettycash->id]);
			// 	$this->db->update('tr_pengembalian_expense', [
			// 		'status' => 1,
			// 		'app_by' => $this->auth->user_id(),
			// 		'app_date' => date('Y-m-d H:i:s')
			// 	], [
			// 		'id_expense_pettycash' => $get_expense->no_doc
			// 	]);
			// }

			$keterangan     = "SUKSES, Approve data " . $id;
			$status         = 1;
			$nm_hak_akses   = $this->managePermission;
			$kode_universal = $id;
			$jumlah 		= 1;
			$sql            = $this->db->last_query();
			simpan_aktifitas($nm_hak_akses, $kode_universal, $keterangan, $jumlah, $sql, $status);
		}
		$param = array(
			'save' => $result,
			'id' => $id
		);
		echo json_encode($param);
	}

	// save
	public function save()
	{
		// Expense Report berdasarkan kasbon (realisasi per item) punya alur simpan tersendiri
		if ($this->input->post('report_mode') == '1') {
			$this->save_expense_report();
			return;
		}

		$post = $this->input->post();
		$id             		= $this->input->post("id");
		$tgl_doc  				= $this->input->post("tgl_doc");
		$no_doc		    		= $this->input->post("no_doc");
		$no_docc		    	= $this->input->post("no_docc");
		$departement			= $this->input->post("departement");
		$nama					= $this->input->post("nama");
		$approval				= $this->input->post("approval");
		$informasi				= $this->input->post("informasi");
		$bank_id				= $this->input->post("bank_id");
		$accnumber				= $this->input->post("accnumber");
		$accname				= $this->input->post("accname");
		$pettycash				= $this->input->post("pettycash");

		$coa					= $this->input->post("coa");
		$detail_id				= $this->input->post("detail_id");
		$id_detail				= $this->input->post("id_detail");
		$deskripsi				= $this->input->post("deskripsi");
		$spesifikasi			= $this->input->post("spesifikasi");
		$qty					= $this->input->post("qty");
		$harga					= $this->input->post("harga");
		$kasbon					= $this->input->post("kasbon");
		$expense				= $this->input->post("expense");
		$tanggal				= $this->input->post("tanggal");
		$keterangan				= $this->input->post("keterangan");
		$filename				= $this->input->post("filename");
		$id_kasbon				= $this->input->post("id_kasbon");
		$total_kasbon			= $this->input->post("total_kasbon");
		$total_expense			= $this->input->post("total_expense");
		$grand_total			= $this->input->post("grand_total");
		$id_expense_detail		= $this->input->post("id_expense_detail");
		$no_doc_kasbon			= $this->input->post("no_doc_kasbon");
		$idKasbon				= $this->input->post("idKasbon");

		$pengembalian = $this->input->post('pengembalian');
		if (!isset($pengembalian)) {
			$pengembalian = '';
		}

		$penggantian = $this->input->post('penggantian');
		if (!isset($penggantian)) {
			$penggantian = '';
		}

		//proses utama update tr_expense
		$upload_dir = './uploads/expense/';
		if (!is_dir($upload_dir)) {
			mkdir($upload_dir, 0777, true);
		}
		@chmod($upload_dir, 0777);

		$this->db->trans_begin();
		if ($id != "") {
			$data = array(
				'tgl_doc' => $tgl_doc,
				'jumlah' => $total_expense,
				'informasi' => $informasi,
				'bank_id' => $bank_id,
				'accnumber' => $accnumber,
				'status' => 0,
				'accname' => $accname,
				'pettycash' => $pettycash,
				'tipe_pengembalian' => $pengembalian,
				'tipe_penggantian' => $penggantian,
				'st_reject' => null,
				'modified_by' => $this->auth->user_name(),
				'modified_on' => date("Y-m-d h:i:s")
			);
			$this->db->update('tr_expense', $data, ['id' => $id]);

			$this->db->delete('tr_expense_detail', ['no_doc' => $this->auth->user_id()]);
			if (!empty($detail_id)) {
				foreach ($detail_id as $keys => $val) {
					$no_doc = $no_doc;

					// proses update jika ada id_detail
					if ($id_detail[$keys] !== '') {
						if ($qty[$keys] > 0) {
							$config['upload_path'] = $upload_dir;
							$config['allowed_types'] = '*';
							$config['remove_spaces'] = TRUE;
							$config['encrypt_name'] = TRUE;
							$filenames = '';
							$get_filenames = $this->db->select('doc_file')->get_where('tr_expense_detail', ['id' => $id_detail[$keys]])->row_array();
							if (!empty($get_filenames)) {
								$filenames = $get_filenames['doc_file'];
							}
							if (!empty($_FILES['doc_file_' . $val]['name'])) {
								$_FILES['file']['name'] = $_FILES['doc_file_' . $val]['name'];
								$_FILES['file']['type'] = $_FILES['doc_file_' . $val]['type'];
								$_FILES['file']['tmp_name'] = $_FILES['doc_file_' . $val]['tmp_name'];
								$_FILES['file']['error'] = $_FILES['doc_file_' . $val]['error'];
								$_FILES['file']['size'] = $_FILES['doc_file_' . $val]['size'];
								$this->load->library('upload', $config);
								$this->upload->initialize($config);
								if ($this->upload->do_upload('file')) {
									$uploadData = $this->upload->data();
									$filenames = $uploadData['file_name'];
								}
							}

							// untuk update kasbon kasbon pr non po yang dikirim dari form_pc
							if (isset($post['kasbon_pr_non_po_' . $detail_id[$keys]])) {
								$data_detail =  array(
									'no_doc' => $no_doc,
									'deskripsi' => $deskripsi[$keys],
									'qty' => $qty[$keys],
									'harga' => $harga[$keys],
									'total_harga' => ($qty[$keys] * $harga[$keys]),
									'expense' => $expense[$keys],
									'tanggal' => date('Y-m-d', strtotime($tanggal[$keys])),
									'keterangan' => $keterangan[$keys],
									'coa' => $coa[$keys],
									'doc_file' => $filenames,
									'modified_by' => $this->auth->user_name(),
									'modified_on' => date("Y-m-d h:i:s"),
									'id_expense_detail' => (!empty($id_expense_detail[$keys])) ? $id_expense_detail[$keys] : '',
									'kasbon_pr_non_po_pett' => $post['kasbon_pr_non_po_' . $detail_id[$keys]]
								);

								$this->db->update('tr_kasbon', ['id_expense_pett_pr_non_po' => $no_doc], ['no_doc' => $post['kasbon_pr_non_po_' . $detail_id[$keys]]]);
							}

							// untuk update tr_expense bila ada pengembalian expense & insert ke tr_pengembalian_expense yang dikirim dari form_pc
							else if (isset($post['pengembalian_expense_' . $detail_id[$keys]])) {
								$data_detail =  array(
									'no_doc' => $no_doc,
									'deskripsi' => $deskripsi[$keys],
									'qty' => $qty[$keys],
									'harga' => $harga[$keys],
									'total_harga' => ($qty[$keys] * $harga[$keys]),
									'expense' => $expense[$keys],
									'tanggal' => date('Y-m-d', strtotime($tanggal[$keys])),
									'keterangan' => $keterangan[$keys],
									'coa' => $coa[$keys],
									'doc_file' => $filenames,
									'modified_by' => $this->auth->user_name(),
									'modified_on' => date("Y-m-d h:i:s"),
									'id_expense_detail' => (!empty($id_expense_detail[$keys])) ? $id_expense_detail[$keys] : '',
									'id_expense_bayar_sisa' => $post['pengembalian_expense_' . $detail_id[$keys]]
								);

								$this->db->update('tr_expense', ['expense_id_kembalian' => $no_doc], ['no_doc' => $post['pengembalian_expense_' . $detail_id[$keys]]]);

								$this->db->insert('tr_pengembalian_expense', [
									'no_doc' => $post['pengembalian_expense_' . $detail_id[$keys]],
									'transfer_coa_bank' => $coa[$keys],
									'transfer_tanggal' => date('Y-m-d', strtotime($tanggal[$keys])),
									'transfer_jumlah' => $expense[$keys],
									'jalur_pettycash' => 1,
									'id_expense_pettycash' => $no_doc,
									'created_by' => $this->auth->user_id(),
									'created_date' => date('Y-m-d H:i:s')
								]);
							}

							// untuk update tr_expense detail
							else {
								$data_detail =  array(
									'no_doc' => $no_doc,
									'deskripsi' => $deskripsi[$keys],
									'qty' => $qty[$keys],
									'harga' => $harga[$keys],
									'total_harga' => ($qty[$keys] * $harga[$keys]),
									'kasbon' => $kasbon[$keys],
									'expense' => $expense[$keys],
									'status' => 1,
									'tanggal' => date('Y-m-d', strtotime($tanggal[$keys])),
									'keterangan' => $keterangan[$keys],
									'coa' => $coa[$keys],
									'doc_file' => $filenames,
									'id_kasbon' => (($id_kasbon[$keys]) ? $id_kasbon[$keys] : null),
									'modified_by' => $this->auth->user_name(),
									'modified_on' => date("Y-m-d h:i:s"),
									'id_expense_detail' => (!empty($id_expense_detail[$keys]) ? $id_expense_detail[$keys] : null)
								);
							}
							$this->db->update('tr_expense_detail', $data_detail, ['id' => $id_detail[$keys]]);
						}
					}

					// proses insert karena tidak ada id_detail
					else {
						if ($qty[$keys] > 0) {
							$config['upload_path'] = $upload_dir;
							$config['allowed_types'] = '*';
							$config['remove_spaces'] = TRUE;
							$config['encrypt_name'] = TRUE;
							$filenames = '';
							$get_filenames = $this->db->select('doc_file')->get_where('tr_expense_detail', ['id' => $id]);
							if (!empty($_FILES['doc_file_' . $val]['name'])) {
								$_FILES['file']['name'] = $_FILES['doc_file_' . $val]['name'];
								$_FILES['file']['type'] = $_FILES['doc_file_' . $val]['type'];
								$_FILES['file']['tmp_name'] = $_FILES['doc_file_' . $val]['tmp_name'];
								$_FILES['file']['error'] = $_FILES['doc_file_' . $val]['error'];
								$_FILES['file']['size'] = $_FILES['doc_file_' . $val]['size'];
								$this->load->library('upload', $config);
								$this->upload->initialize($config);
								if ($this->upload->do_upload('file')) {
									$uploadData = $this->upload->data();
									$filenames = $uploadData['file_name'];
								}
							}

							// update tr_kasbon berdasarkan kasbon_pr_non_po
							if (isset($post['kasbon_pr_non_po_' . $detail_id[$keys]])) {
								$data_detail =  array(
									'no_doc' => $no_doc,
									'deskripsi' => $deskripsi[$keys],
									'qty' => $qty[$keys],
									'harga' => $harga[$keys],
									'total_harga' => ($qty[$keys] * $harga[$keys]),
									'expense' => $expense[$keys],
									'tanggal' => date('Y-m-d', strtotime($tanggal[$keys])),
									'keterangan' => $keterangan[$keys],
									'coa' => $coa[$keys],
									'doc_file' => $filenames,
									'created_by' => $this->auth->user_name(),
									'created_on' => date("Y-m-d h:i:s"),
									'modified_by' => $this->auth->user_name(),
									'modified_on' => date("Y-m-d h:i:s"),
									'id_expense_detail' => (!empty($id_expense_detail[$keys])) ? $id_expense_detail[$keys] : '',
									'kasbon_pr_non_po_pett' => $post['kasbon_pr_non_po_' . $detail_id[$keys]]
								);

								$this->db->update('tr_kasbon', ['id_expense_pett_pr_non_po' => $no_doc], ['no_doc' => $post['kasbon_pr_non_po_' . $detail_id[$keys]]]);
							}

							// update tr_expense berdasarkan pengembalian expense, dan insert tr_pengembalian_expense
							else if (isset($post['pengembalian_expense_' . $detail_id[$keys]])) {
								$data_detail =  array(
									'no_doc' => $no_doc,
									'deskripsi' => $deskripsi[$keys],
									'qty' => $qty[$keys],
									'harga' => $harga[$keys],
									'total_harga' => ($qty[$keys] * $harga[$keys]),
									'expense' => $expense[$keys],
									'tanggal' => date('Y-m-d', strtotime($tanggal[$keys])),
									'keterangan' => $keterangan[$keys],
									'coa' => $coa[$keys],
									'doc_file' => $filenames,
									'created_by' => $this->auth->user_name(),
									'created_on' => date("Y-m-d h:i:s"),
									'modified_by' => $this->auth->user_name(),
									'modified_on' => date("Y-m-d h:i:s"),
									'id_expense_detail' => (!empty($id_expense_detail[$keys])) ? $id_expense_detail[$keys] : '',
									'id_expense_bayar_sisa' => $post['pengembalian_expense_' . $detail_id[$keys]]
								);

								$this->db->update('tr_expense', ['expense_id_kembalian' => $no_doc], ['no_doc' => $post['pengembalian_expense_' . $detail_id[$keys]]]);

								$this->db->insert('tr_pengembalian_expense', [
									'no_doc' => $post['pengembalian_expense_' . $detail_id[$keys]],
									'transfer_coa_bank' => $coa[$keys],
									'transfer_tanggal' => date('Y-m-d', strtotime($tanggal[$keys])),
									'transfer_jumlah' => $expense[$keys],
									'jalur_pettycash' => 1,
									'id_expense_pettycash' => $no_doc,
									'created_by' => $this->auth->user_id(),
									'created_date' => date('Y-m-d H:i:s')
								]);
							}

							// insert tr_expense_detail baru 
							else {
								$data_detail =  array(
									'no_doc' => $no_doc,
									'deskripsi' => $deskripsi[$keys],
									'qty' => $qty[$keys],
									'harga' => $harga[$keys],
									'total_harga' => ($qty[$keys] * $harga[$keys]),
									'kasbon' => $kasbon[$keys],
									'expense' => $expense[$keys],
									'tanggal' => date('Y-m-d', strtotime($tanggal[$keys])),
									'keterangan' => $keterangan[$keys],
									'coa' => $coa[$keys],
									'doc_file' => $filenames,
									'id_kasbon' => $id_kasbon[$keys],
									'created_by' => $this->auth->user_name(),
									'created_on' => date("Y-m-d h:i:s"),
									'modified_by' => $this->auth->user_name(),
									'modified_on' => date("Y-m-d h:i:s"),
									'id_expense_detail' => (!empty($id_expense_detail[$keys])) ? $id_expense_detail[$keys] : ''
								);
							}
							$this->All_model->dataSave('tr_expense_detail', $data_detail);
						}
					}
				}
			}

			if ($this->db->trans_status() === FALSE) {
				$this->db->trans_rollback();
				$result = FALSE;
			} else {
				$this->db->trans_commit();
				$result = TRUE;
			}
		}

		// proses utama insert tr_expense
		else {
			$no_doc = $this->All_model->GetAutoGenerate('format_expense');

			$uploadDirectory = "./uploads/expense/";
			if (!is_dir($uploadDirectory)) {
				mkdir($uploadDirectory, 0777, true);
			}
			@chmod($uploadDirectory, 0777);

			$pathBonBukti = [];
			$pathBuktiPengembalian = [];

			if (!empty($_FILES['doc_file']['name'][0])) {
				foreach ($_FILES['doc_file']['name'] as $index => $name) {
					$tmpName = $_FILES['doc_file']['tmp_name'][$index];
					$filePath = $uploadDirectory . basename($name);

					if (move_uploaded_file($tmpName, $filePath)) {
						$pathBonBukti[] = $filePath;
					} else {
						echo "Gagal mengunggah file: $name<br>";
					}
				}
			}
			$bonBukti = implode(";", $pathBonBukti);

			if (!empty($_FILES['bukti_pengembalian']['name'][0])) {
				foreach ($_FILES['bukti_pengembalian']['name'] as $index => $name) {
					$tmpName = $_FILES['bukti_pengembalian']['tmp_name'][$index];
					$filePath = $uploadDirectory . basename($name);

					if (move_uploaded_file($tmpName, $filePath)) {
						$pathBuktiPengembalian[] = $filePath;
					} else {
						echo "Gagal mengunggah file: $name<br>";
					}
				}
			}

			if ($pengembalian == 2) {
				$buktiPengembalian = implode(";", $pathBuktiPengembalian);
			} else {
				$buktiPengembalian = null;
			}

			$grand_total = $total_kasbon - $total_expense;
			if ($grand_total < 0) {
				$kurang_bayar 	= abs($grand_total);
				$lebih_bayar	= null;
			} else {
				$kurang_bayar 	= null;
				$lebih_bayar	= $grand_total;
			}

			$data =  array(
				'no_doc' 				=> $no_doc,
				'tgl_doc' 				=> date('Y-m-d', strtotime($tgl_doc)),
				'departement' 			=> $departement,
				'nama' 					=> $nama,
				'informasi' 			=> $informasi,
				'bank_id' 				=> $bank_id,
				'accnumber' 			=> $accnumber,
				'accname' 				=> $accname,
				'pettycash' 			=> $pettycash,
				'approval' 				=> $approval,
				'status' 				=> 0,
				'jumlah' 				=> $total_expense,
				'tipe_penggantian' 		=> $penggantian,
				'tipe_pengembalian' 	=> $pengembalian,
				'bon_bukti' 			=> $bonBukti,
				'bukti_pengembalian' 	=> $buktiPengembalian,
				'lebih_bayar' 			=> $lebih_bayar ?: null,
				'kurang_bayar' 			=> $kurang_bayar ?: null,
				'id_kasbon'				=> $no_doc_kasbon ?: null,
				'created_by' 			=> $this->auth->user_name(),
				'created_on' 			=> date("Y-m-d h:i:s")
			);

			$insert_expense = $this->db->insert('tr_expense', $data);

			if (!$insert_expense) {
				print_r($this->db->error($insert_expense));
				exit;
			}

			$this->db->delete('tr_expense_detail', ['no_doc' => $this->auth->user_id()]);

			// jika detail_id tidak kosong
			if (!empty($detail_id)) {
				foreach ($detail_id as $keys => $val) {
					$no_doc			= $no_doc;
					if ($qty[$keys] > 0) {
						$config['upload_path'] = $uploadDirectory;
						$config['allowed_types'] = '*';
						$config['remove_spaces'] = TRUE;
						$config['encrypt_name'] = TRUE;
						$filenames = "";
						if (!empty($_FILES['doc_file_' . $val]['name'])) {
							$_FILES['file']['name'] = $_FILES['doc_file_' . $val]['name'];
							$_FILES['file']['type'] = $_FILES['doc_file_' . $val]['type'];
							$_FILES['file']['tmp_name'] = $_FILES['doc_file_' . $val]['tmp_name'];
							$_FILES['file']['error'] = $_FILES['doc_file_' . $val]['error'];
							$_FILES['file']['size'] = $_FILES['doc_file_' . $val]['size'];
							$this->load->library('upload', $config);
							$this->upload->initialize($config);
							if ($this->upload->do_upload('file')) {
								$uploadData = $this->upload->data();
								$filenames = $uploadData['file_name'];
							}
						}

						//update tr_kasbon berdasarkan kasbon_pr_non_po yang datanya dari form pc
						if (isset($post['kasbon_pr_non_po_' . $detail_id[$keys]])) {
							$data_detail =  array(
								'no_doc' => $no_doc,
								'deskripsi' => $deskripsi[$keys],
								'qty' => $qty[$keys],
								'harga' => $harga[$keys],
								'total_harga' => ($qty[$keys] * $harga[$keys]),
								'expense' => $expense[$keys],
								'tanggal' => date('Y-m-d', strtotime($tanggal[$keys])),
								'keterangan' => $keterangan[$keys],
								'coa' => $coa[$keys],
								'created_by' => $this->auth->user_name(),
								'created_on' => date("Y-m-d h:i:s"),
								'doc_file' => $filenames,
								'id_expense_detail' => (isset($id_expense_detail[$keys])) ? $id_expense_detail[$keys] : null,
								'kasbon_pr_non_po_pett' => $post['kasbon_pr_non_po_' . $detail_id[$keys]]
							);

							$this->db->update('tr_kasbon', ['id_expense_pett_pr_non_po' => $no_doc], ['no_doc' => $post['kasbon_pr_non_po_' . $detail_id[$keys]]]);
						}

						//update tr_expense berdasarkan pengembalian_expense yang datanya dari form_pc
						else if (isset($post['pengembalian_expense_' . $detail_id[$keys]])) {
							$data_detail =  array(
								'no_doc' => $no_doc,
								'deskripsi' => $deskripsi[$keys],
								'qty' => $qty[$keys],
								'harga' => $harga[$keys],
								'total_harga' => ($qty[$keys] * $harga[$keys]),
								'expense' => $expense[$keys],
								'tanggal' => date('Y-m-d', strtotime($tanggal[$keys])),
								'keterangan' => $keterangan[$keys],
								'doc_file' => $filenames,
								'coa' => $coa[$keys],
								'created_by' => $this->auth->user_name(),
								'created_on' => date("Y-m-d h:i:s"),
								'id_expense_detail' => (isset($id_expense_detail[$keys])) ? $id_expense_detail[$keys] : null,
								'id_expense_bayar_sisa' => $post['pengembalian_expense_' . $detail_id[$keys]]
							);

							$update_expense_kembalian = $this->db->update('tr_expense', ['expense_id_kembalian' => $no_doc], ['no_doc' => $post['pengembalian_expense_' . $detail_id[$keys]]]);
							if (!$update_expense_kembalian) {
								print_r($this->db->error($update_expense_kembalian));
								exit;
							}

							$insert_log_kembalian = $this->db->insert('tr_pengembalian_expense', [
								'no_doc' => $post['pengembalian_expense_' . $detail_id[$keys]],
								'transfer_coa_bank' => $coa[$keys],
								'transfer_tanggal' => date('Y-m-d', strtotime($tanggal[$keys])),
								'transfer_jumlah' => $expense[$keys],
								'jalur_pettycash' => 1,
								'id_expense_pettycash' => $no_doc,
								'created_by' => $this->auth->user_id(),
								'created_date' => date('Y-m-d H:i:s')
							]);
							if (!$insert_log_kembalian) {
								print_r($this->db->error($insert_log_kembalian));
								exit;
							}
						}

						// insert pertama kalinya ke tr_expense_detail
						else {
							$data_detail =  array(
								'no_doc' => $no_doc,
								'qty' => (isset($qty[$keys]) ? $qty[$keys] : 0),
								'harga' => (isset($harga[$keys]) ? $harga[$keys] : 0),
								'total_harga' => ($qty[$keys] * $harga[$keys]),
								'kasbon' => (isset($kasbon[$keys]) ? $kasbon[$keys] : 0),
								'expense' => (isset($expense[$keys]) ? $expense[$keys] : 0),
								'tanggal' => date('Y-m-d', strtotime($tanggal[$keys])),
								'deskripsi' => $deskripsi[$keys],
								'keterangan' => $keterangan[$keys],
								'status'	=> 1,
								// 'doc_file' => $filenames,
								'id_kasbon' => (($id_kasbon[$keys]) ? $id_kasbon[$keys] : null),
								'coa' => (isset($coa[$keys]) ? $coa[$keys] : ""),
								'created_by' => $this->auth->user_name(),
								'created_on' => date("Y-m-d h:i:s"),
								'id_expense_detail' => (!empty($id_expense_detail[$keys]) ? $id_expense_detail[$keys] : null)
							);
						}

						$insert_detail_expense = $this->db->insert('tr_expense_detail', $data_detail);
						if (!$insert_detail_expense) {
							print_r($this->db->error($insert_detail_expense));
							exit;
						}
					}
				}
			}

			if ($this->db->trans_status() === FALSE) {
				$this->db->trans_rollback();
				$result = FALSE;
			} else {
				$this->db->trans_commit();
				$result = TRUE;
			}
		}

		//proses parsing data
		$param = array(
			'save' => $result,
			'id' => $id
		);
		echo json_encode($param);
	}

	// delete
	public function delete($id)
	{
		$this->db->trans_begin();
		$data = $this->Expense_model->GetDataHeader($id);

		$get_expense_detail = $this->db->get_where('tr_expense_detail', ['no_doc' => $data->no_doc])->result();
		foreach ($get_expense_detail as $item) {
			if ($item->kasbon_pr_non_po_pett !== null) {
				$this->db->update('tr_kasbon', ['id_expense_pett_pr_non_po' => null], ['id_expense_pett_pr_non_po' => $data->no_doc]);
			}
			if ($item->id_expense_bayar_sisa !== null) {
				$this->db->update('tr_expense', ['expense_id_kembalian' => null], ['expense_id_kembalian' => $data->no_doc]);
				$this->db->delete('tr_pengembalian_expense', ['id_expense_pettycash' => $data->no_doc]);
			}
		}

		$report_files = array();
		if ($this->db->table_exists('tr_expense_detail_file')) {
			$report_files = $this->db->get_where('tr_expense_detail_file', ['no_doc' => $data->no_doc])->result();
			$this->db->delete('tr_expense_detail_file', ['no_doc' => $data->no_doc]);
		}

		$this->All_model->dataDelete('tr_expense_detail', array('no_doc' => $data->no_doc));
		$this->All_model->dataDelete('tr_expense', array('no_doc' => $data->no_doc));
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = FALSE;
		} else {
			$this->db->trans_commit();
			$result = TRUE;
			foreach ($report_files as $report_file) {
				@unlink(FCPATH . 'uploads/expense/' . basename($report_file->doc_file));
			}
		}
		$param = array('delete' => $result);
		echo json_encode($param);
	}

	function cekbudget()
	{
		$dtl		= $this->input->post("dtl");
		$divisi		= $this->input->post("divisi");

		$tanggal	= $this->input->post("tgl_doc");
		$coa	= $this->input->post("coa");
		$tahun = date("Y", strtotime($tanggal));
		$data = $this->Expense_model->GetBudget($coa, $tahun);
		$param = array();
		if ($data !== false) {
			if ($dtl == '') {
				$bulan = date("n", strtotime($tanggal));
				$budget = 0;
				$terpakai = 0;
				for ($i = 1; $i <= $bulan; $i++) {
					$budget = ($budget + $data->{"bulan_" . $i});
					$terpakai = ($terpakai + $data->{"terpakai_bulan_" . $i});
				}
				$sisa = ($budget - $terpakai);
				$param = array(
					'budget' => $budget,
					'terpakai' => $terpakai,
					'sisa' => $sisa,
				);
			} else {
				$param = $data;
			}
		} else {
			if ($dtl == '') {
				$param = array(
					'budget' => 0,
					'terpakai' => 0,
					'sisa' => 0,
					'tipe' => '',
				);
			}
		}
		echo json_encode($param);
	}
	// list management transport
	public function transport_req_mgt()
	{
		$data = $this->Expense_model->GetListDataTransportRequest($this->auth->user_name());
		$this->template->set('results', $data);
		$this->template->set('status', $this->status);
		$this->template->page_icon('fa fa-list');
		$this->template->title('Persetujuan Managemen Penggantian Transport');
		$this->template->render('transport_req_mgt_list');
	}

	// list finance transport
	public function transport_req_fin()
	{
		$this->template->page_icon('fa fa-list');
		$this->template->title('Pengecekan Finance Penggantian Transport');
		$this->template->render('transport_req_fin_list');
	}
	// list pengajuan transport
	public function transport_req_all()
	{
		$status = array("0" => "Baru", "1" => "Disetujui", "2" => "Selesai", "3" => "Selesai", "9" => "Ditolak");
		$data = $this->Expense_model->GetListDataTransportRequest();
		$data_detail = $this->Expense_model->GetListDataTransportRequestAll();
		$this->template->set('results', $data);
		$this->template->set('data_detail', $data_detail);
		$this->template->set('status', $status);
		$this->template->page_icon('fa fa-list');
		$this->template->title('Pengajuan  Transport');
		$this->template->render('transport_req_all');
	}

	// list pengajuan transport
	public function transport_req()
	{
		$this->template->page_icon('fa fa-list');
		$this->template->title('Pengajuan Penggantian Transport');
		$this->template->render('transport_req_list');
	}
	// transport pengajuan create
	public function transport_req_create()
	{
		$this->template->set('mod', '');
		$this->template->render('transport_req_form');
	}

	// transport req save
	public function transport_req_save()
	{
		$id             = $this->input->post("id");
		$tgl_doc  		= $this->input->post("tgl_doc");
		$no_doc		    = $this->input->post("no_doc");
		$departement	= $this->input->post("departement");
		$nama			= $this->input->post("nama");
		$date1  		= $this->input->post("date1");
		$date2  		= $this->input->post("date2");
		$id_transport	= $this->input->post("id_transport");
		$jumlah_expense	= $this->input->post("jumlah_expense");
		$bank_id		= $this->input->post("bank_id");
		$accnumber		= $this->input->post("accnumber");
		$accname		= $this->input->post("accname");

		$this->db->trans_begin();
		if ($id != "") {
			$data = array(
				'tgl_doc' => $tgl_doc,
				'departement' => $departement,
				'nama' => $nama,
				'date1' => $date1,
				'date2' => $date2,
				'bank_id' => $bank_id,
				'accnumber' => $accnumber,
				'status' => 0,
				'accname' => $accname,
				'jumlah_expense' => ($jumlah_expense),
				'modified_by' => $this->auth->user_name(),
				'modified_on' => date("Y-m-d h:i:s")
			);
			$result = $this->All_model->dataUpdate('tr_transport_req', $data, array('id' => $id));
			$result = $this->All_model->dataUpdate('tr_transport', array('no_req' => '', 'status' => '0'), array('no_req' => $no_doc));
			if (!empty($id_transport)) {
				foreach ($id_transport as $keys => $val) {
					$result = $this->All_model->dataUpdate('tr_transport', array('no_req' => $no_doc, 'status' => '1'), array('id' => $val));
				}
			}
			if ($this->db->trans_status() === FALSE) {
				$this->db->trans_rollback();
			} else {
				$this->db->trans_commit();
			}
		} else {
			$no_doc = $this->All_model->GetAutoGenerate('format_transport_req');
			$data =  array(
				'no_doc' => $no_doc,
				'tgl_doc' => $tgl_doc,
				'departement' => $departement,
				'nama' => $nama,
				'date1' => $date1,
				'date2' => $date2,
				'jumlah_expense' => ($jumlah_expense),
				'status' => 0,
				'bank_id' => $bank_id,
				'accnumber' => $accnumber,
				'accname' => $accname,
				'created_by' => $this->auth->user_name(),
				'created_on' => date("Y-m-d h:i:s"),
			);
			$id = $this->All_model->dataSave('tr_transport_req', $data);
			if (!empty($id_transport)) {
				foreach ($id_transport as $keys => $val) {
					$result = $this->All_model->dataUpdate('tr_transport', array('no_req' => $no_doc, 'status' => '1'), array('id' => $val));
				}
			}
			if (is_numeric($id)) {
				$result         = TRUE;
			} else {
				$result = FALSE;
			}
			if ($this->db->trans_status() === FALSE) {
				$this->db->trans_rollback();
			} else {
				$this->db->trans_commit();
			}
		}
		$param = array(
			'save' => $result,
			'id' => $id
		);
		echo json_encode($param);
	}

	// transport req edit
	public function transport_req_edit($id, $mod = '')
	{
		$data = $this->Expense_model->GetDataTransportReq($id);
		$data_detail = $this->Expense_model->GetDataTransportInReq($data->no_doc);

		$this->template->set('data_detail', $data_detail);
		$this->template->set('status', $this->status);
		$this->template->set('data', $data);
		$this->template->set('mod', $mod);
		$this->template->set('stsview', '');
		$this->template->page_icon('fa fa-list');
		$this->template->title('Pengajuan Transport');
		$this->template->render('transport_req_form');
	}
	public function transport_req_print($id)
	{
		$results = $this->Expense_model->GetDataTransportReq($id);
		$data_detail = $this->Expense_model->GetDataTransportInReq($results->no_doc);
		$data = array(
			'title'			=> 'Print Transportasi Request',
			'stsview'		=> 'print',
			'data_detail'	=> $data_detail,
			'data'			=> $results
		);
		$this->load->view('transport_req_print', $data);
	}
	// transport req view
	public function transport_req_view($id, $mod = '')
	{
		$data = $this->Expense_model->GetDataTransportReq($id);
		$data_detail = $this->Expense_model->GetDataTransportInReq($data->no_doc);
		$this->template->set('data_detail', $data_detail);
		$this->template->set('status', $this->status);
		$this->template->set('data', $data);
		$this->template->set('mod', $mod);
		$this->template->set('stsview', 'view');
		$this->template->page_icon('fa fa-list');
		$this->template->title('Pengajuan Transport');
		$this->template->render('transport_req_form');
	}

	// list transport
	public function transport()
	{
		$this->template->page_icon('fa fa-list');
		$this->template->title('Transportasi');
		$this->template->render('transport_list');
	}

	// transport create
	public function transport_create()
	{
		// $data_departement = $this->All_model->GetDeptCombo();
		// $this->template->title('Pengajuan Transport');
		// $this->template->set('data_departement', $data_departement);
		$this->template->render('transport_form');
	}

	// transport save
	public function transport_save()
	{
		$id             = $this->input->post("id");
		$tgl_doc  		= date('Y-m-d', strtotime($this->input->post("tgl_doc")));
		$no_doc		    = $this->input->post("no_doc");
		$departement	= $this->input->post("departement");
		$nama			= $this->input->post("nama");
		$keperluan		= $this->input->post("keperluan");
		$rute			= $this->input->post("rute");
		$nopol			= $this->input->post("nopol");
		$km_awal		= $this->input->post("km_awal");
		if ($km_awal == '') {
			$km_awal = 0;
		}
		$km_akhir		= $this->input->post("km_akhir");
		if ($km_akhir == '') {
			$km_akhir = 0;
		}
		$bensin			= $this->input->post("bensin");
		$tol			= $this->input->post("tol");
		$parkir			= $this->input->post("parkir");
		$filename		= $this->input->post("filename");
		$lainnya		= $this->input->post("lainnya");
		$keterangan		= $this->input->post("keterangan");

		// print_r($tgl_doc);

		$valid_photo = 1;
		$msg = '';

		$this->db->trans_begin();
		$upload_dir = './uploads/expense/';
		if (!is_dir($upload_dir)) {
			mkdir($upload_dir, 0777, true);
		}
		@chmod($upload_dir, 0777);

		$config['upload_path'] = $upload_dir;
		$config['allowed_types'] = 'jpg|jpeg|png|pdf';
		// $config['max_size'] = 5120000;
		$config['remove_spaces'] = TRUE;
		$config['encrypt_name'] = TRUE;
		$filenames = $filename;
		if (!empty($_FILES['doc_file']['name'])) {
			$_FILES['file']['name'] = $_FILES['doc_file']['name'];
			$_FILES['file']['type'] = $_FILES['doc_file']['type'];
			$_FILES['file']['tmp_name'] = $_FILES['doc_file']['tmp_name'];
			$_FILES['file']['error'] = $_FILES['doc_file']['error'];
			$_FILES['file']['size'] = $_FILES['doc_file']['size'];
			$this->load->library('upload', $config);
			$this->upload->initialize($config);
			if ($this->upload->do_upload('file')) {
				$uploadData = $this->upload->data();
				$filenames = $uploadData['file_name'];
			} else {
				$valid_photo = 0;
				$msg = $this->upload->display_errors();
			}
			// else {
			// 	print_r($this->upload->display_errors());
			// 	exit;
			// }
		}

		if ($valid_photo == 1) {
			if ($id !== "") {
				$result = $this->db->update('tr_transport', [
					'tgl_doc' => $tgl_doc,
					'departement' => $departement,
					'keperluan' => $keperluan,
					'nama' => $nama,
					'rute' => $rute,
					'km_awal' => $km_awal,
					'km_akhir' => $km_akhir,
					'nopol' => $nopol,
					'bensin' => $bensin,
					'tol' => $tol,
					'lainnya' => $lainnya,
					'keterangan' => $keterangan,
					'parkir' => $parkir,
					'jumlah_kasbon' => ($bensin + $tol + $parkir + $lainnya),
					'doc_file' => $filenames,
					'modified_by' => $this->auth->user_name(),
					'modified_on' => date("Y-m-d h:i:s")
				], ['id' => $id]);
			} else {
				$no_doc = $this->All_model->GetAutoGenerate('format_transport');
				$data =  array(
					'no_doc' => $no_doc,
					'tgl_doc' => $tgl_doc,
					'departement' => $departement,
					'keperluan' => $keperluan,
					'nama' => $nama,
					'rute' => $rute,
					'km_awal' => $km_awal,
					'km_akhir' => $km_akhir,
					'nopol' => $nopol,
					'bensin' => $bensin,
					'tol' => $tol,
					'parkir' => $parkir,
					'lainnya' => $lainnya,
					'keterangan' => $keterangan,
					'jumlah_kasbon' => ($bensin + $tol + $parkir + $lainnya),
					'doc_file' => $filenames,
					'status' => 0,
					'created_by' => $this->auth->user_name(),
					'created_on' => date("Y-m-d h:i:s"),
				);
				$id = $this->All_model->dataSave('tr_transport', $data);
			}

			if ($this->db->trans_status() === FALSE) {
				$this->db->trans_rollback();
				$result = FALSE;

				$msg = 'Data gagal di simpan !';
			} else {
				$this->db->trans_commit();
				$result = TRUE;

				$msg = 'Data berhasil di simpan !';
			}
		} else {
			$this->db->trans_rollback();
			$result = FALSE;
		}


		$param = array(
			'save' => $result,
			'id' => $id,
			'msg' => $msg
		);
		echo json_encode($param);
	}

	public function get_list_req_transport($nama, $departement, $date1, $date2)
	{
		$data	= $this->db->query("SELECT * FROM tr_transport WHERE nama='" . $nama . "' and tgl_doc between '" . $date1 . "' and '" . $date2 . "' and (no_req ='' or no_req is null) order by tgl_doc")->result();

		// print_r("SELECT * FROM tr_transport WHERE nama='" . $nama . "' and departement='" . $departement . "' and tgl_doc between '" . $date1 . "' and '" . $date2 . "' and (no_req ='' or no_req is null) order by tgl_doc");
		echo json_encode($data);
		die();
	}
	public function get_transport($nama, $departement)
	{
		$data = $this->All_model->GetOneTable('tr_transport', array('nama' => $nama, 'departement' => $departement, 'status' => '1'), 'tgl_doc');
		echo json_encode($data);
		die();
	}

	// transport edit
	public function transport_edit($id)
	{
		$data = $this->Expense_model->GetDataTransport($id);
		$this->template->set('status', $this->status);
		$this->template->set('data', $data);
		$this->template->set('stsview', '');
		$this->template->page_icon('fa fa-list');
		$this->template->render('transport_form');
	}

	// transport view
	public function transport_view($id)
	{
		$data = $this->Expense_model->GetDataTransport($id);
		$this->template->set('status', $this->status);
		$this->template->set('data', $data);
		$this->template->set('stsview', 'view');
		$this->template->page_icon('fa fa-list');
		$this->template->render('transport_form');
	}

	// transport fin approve
	public function transport_req_approve($id = '', $status)
	{
		$result = false;
		if ($id != "") {
			$data = array(
				'id' => $id,
				'status' => $status,
				'st_reject' => '',
			);
			if ($status == 1) {
				$data['fin_check_by'] = $this->auth->user_name();
				$data['fin_check_on'] = date("Y-m-d h:i:s");
				$data['approved_by'] = $this->auth->user_name();
				$data['approved_on'] = date("Y-m-d h:i:s");
			}
			if ($status == 2) {
				$data['management_by'] = $this->auth->user_name();
				$data['management_on'] = date("Y-m-d h:i:s");
			}
			$result = $this->All_model->dataUpdate('tr_transport_req', $data, array('id' => $id));
			$keterangan     = "SUKSES, Update data " . $id;
			$status         = 1;
			$nm_hak_akses   = $this->managePermission;
			$kode_universal = $id;
			$jumlah = 1;
			$sql            = $this->db->last_query();
			simpan_aktifitas($nm_hak_akses, $kode_universal, $keterangan, $jumlah, $sql, $status);
		} else {
			$result = false;
			$id = 0;
		}
		$param = array(
			'save' => $result,
			'id' => $id
		);
		echo json_encode($param);
	}

	// transport approve
	public function transport_approve($id = '')
	{
		$result = false;
		if ($id != "") {
			$data = array(
				'id' => $id,
				'status' => 1,
			);
			$result = $this->All_model->dataUpdate('tr_transport', $data, array('id' => $id));
			$keterangan     = "SUKSES, Update data " . $id;
			$status         = 1;
			$nm_hak_akses   = $this->managePermission;
			$kode_universal = $id;
			$jumlah = 1;
			$sql            = $this->db->last_query();
			simpan_aktifitas($nm_hak_akses, $kode_universal, $keterangan, $jumlah, $sql, $status);
		}
		$param = array(
			'save' => $result,
			'id' => $id
		);
		echo json_encode($param);
	}

	// transport delete
	public function transport_delete($id)
	{
		$this->db->trans_begin();
		$result = $this->All_model->dataDelete('tr_transport', array('id' => $id));
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
		} else {
			$this->db->trans_commit();
		}
		$param = array('delete' => $result);
		echo json_encode($param);
	}

	// transport delete
	public function transport_req_delete($id)
	{
		$this->db->trans_begin();
		$data = $this->Expense_model->GetDataTransportReq($id);
		$this->All_model->dataUpdate('tr_transport', array('status' => 0, 'no_req' => ''), array('no_req' => $data->no_doc));
		$result = $this->All_model->dataDelete('tr_transport_req', array('id' => $id));
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
		} else {
			$this->db->trans_commit();
		}
		$param = array('delete' => $result);
		echo json_encode($param);
	}

	// list petty_cash
	public function petty_cash()
	{
		$data = $this->Expense_model->GetListData(array('nama' => $this->auth->user_name(), 'pettycash != ' => ''));
		// print_r($data);
		// exit;

		$this->db->select('a.*, IF(SUM(b.total_harga) IS NULL, 0, SUM(b.total_harga)) as nominal, c.username as nmuser, d.username as nmapproval');
		$this->db->from('tr_expense a');
		$this->db->join('tr_expense_detail b', 'b.no_doc = a.no_doc', 'left');
		$this->db->join('users c', 'a.nama=c.username', 'left');
		$this->db->join('users d', 'a.approval=d.username', 'left');
		$this->db->where('a.nama', $this->auth->user_name());
		$this->db->where('a.pettycash !=', '');
		$this->db->group_by('a.no_doc');
		$data = $this->db->get()->result();

		$this->template->set('results', $data);
		$this->template->set('status', $this->status);
		$this->template->page_icon('fa fa-list');
		$this->template->title('Petty Cash');
		$this->template->render('index_pc');
	}

	// create petty_cash
	public function create_pc()
	{
		$data_budget = $this->All_model->GetComboBudget('', 'EXPENSE', date('Y'));
		$data_pc = $this->All_model->GetOneTable('ms_petty_cash', '', 'nama');
		$data_kasbon_pr_pet = $this->db->get_where('tr_kasbon', ['metode_pembayaran' => 2, 'id_expense_pett_pr_non_po' => null])->result();

		$data_penggantian_kasbon = $this->db->query("
			SELECT
				a.*
			FROM
				tr_expense a
			WHERE
				a.status = '1' AND
				a.jumlah <> 0 AND
				(a.tipe_penggantian = 1 OR a.tipe_pengembalian = 1) AND
				a.pettycash IS NULL AND
				a.expense_id_kembalian IS NULL AND
				(SELECT COUNT(aa.id) FROM tr_expense_detail aa WHERE aa.id_expense_bayar_sisa = a.no_doc) < 1
			ORDER BY a.id ASC
		")->result();

		$data_detail	= $this->Expense_model->GetDataDetail($this->auth->user_id());

		$this->template->set('data_pc', $data_pc);
		$this->template->set('data_budget', $data_budget);
		$this->template->set('data_kasbon_pr_pet', $data_kasbon_pr_pet);
		$this->template->set('data_penggantian_kasbon', $data_penggantian_kasbon);
		$this->template->set('data_detail', $data_detail);
		$this->template->render('form_pc');
	}

	// edit petty_cash
	public function edit_pc($id)
	{
		$data = $this->Expense_model->GetDataHeader($id);
		$data_detail	= $this->Expense_model->GetDataDetail($data->no_doc);
		$data_budget = $this->All_model->GetPettyCashComboCoa($data->pettycash);
		$data_pc = $this->All_model->GetOneTable('ms_petty_cash', '', 'nama');
		$data_kasbon_pr_pet = $this->db->get_where('tr_kasbon', ['metode_pembayaran' => 2, 'id_expense_pett_pr_non_po' => null])->result();

		$data_penggantian_kasbon = $this->db->query("
			SELECT
				a.*
			FROM
				tr_expense a
			WHERE
				a.status = '1' AND
				a.jumlah <> 0 AND
				(a.tipe_penggantian = 1 OR a.tipe_pengembalian = 1) AND
				a.pettycash IS NULL AND
				a.expense_id_kembalian IS NULL
			ORDER BY a.id ASC
		")->result();

		$this->template->set('data_pc', $data_pc);
		$this->template->set('data_budget', $data_budget);
		$this->template->set('data_detail', $data_detail);
		$this->template->set('status', $this->status);
		$this->template->set('data', $data);
		$this->template->set('stsview', '');
		$this->template->set('data_kasbon_pr_pet', $data_kasbon_pr_pet);
		$this->template->set('data_penggantian_kasbon', $data_penggantian_kasbon);
		$this->template->page_icon('fa fa-list');
		$this->template->render('form_pc');
	}

	// view petty_cash
	public function view_pc($id)
	{
		$data = $this->Expense_model->GetDataHeader($id);
		$data_detail	= $this->Expense_model->GetDataDetail($data->no_doc);
		$data_budget = $this->All_model->GetPettyCashComboCoa($data->pettycash);
		$data_pc = $this->All_model->GetOneTable('ms_petty_cash', '', 'nama');
		$data_kasbon_pr_pet = $this->db->get_where('tr_kasbon', ['metode_pembayaran' => 2, 'id_expense_pett_pr_non_po' => null])->result();

		$data_penggantian_kasbon = $this->db->query("
			SELECT
				a.*
			FROM
				tr_expense a
			WHERE
				a.status = '1' AND
				a.jumlah <> 0 AND
				(a.tipe_penggantian = 1 OR a.tipe_pengembalian = 1) AND
				a.pettycash IS NULL AND
				a.expense_id_kembalian IS NULL
			ORDER BY a.id ASC
		")->result();
		$this->template->set('data_pc', $data_pc);
		$this->template->set('data_budget', $data_budget);
		$this->template->set('data_detail', $data_detail);
		$this->template->set('status', $this->status);
		$this->template->set('data', $data);
		$this->template->set('data_kasbon_pr_pet', $data_kasbon_pr_pet);
		$this->template->set('data_penggantian_kasbon', $data_penggantian_kasbon);
		$this->template->set('stsview', 'view');
		$this->template->page_icon('fa fa-list');
		$this->template->render('form_pc');
	}
	function getcoabudget()
	{
		$coa = $this->input->post("coa");
		$coabudget = str_ireplace(";", "','", $coa);
		$datacombocoa = "";
		$data_budget = $this->db->query("select * from " . DBACC . ".coa_master where no_perkiraan in ('" . $coabudget . "')")->result();
		foreach ($data_budget as $keys) {
			$datacombocoa .= "<option value='" . $keys->no_perkiraan . "'>" . $keys->no_perkiraan . " - " . $keys->nama . "</option>";
		}
		echo $datacombocoa;
		die();
	}
	public function reject()
	{
		$result = false;
		$id		= $this->input->post("id");
		$reason	= $this->input->post("reason");
		$table	= $this->input->post("table");
		if ($id != "") {
			$data = array(
				'status' => 9,
				'st_reject' => $reason,
				'approved_by' => $this->auth->user_name(),
				'approved_on' => date("Y-m-d h:i:s")
			);
			$result = $this->All_model->dataUpdate($table, $data, array('id' => $id));
			$keterangan     = "SUKSES, Reject data " . $id;
			$status         = 1;
			$nm_hak_akses   = $this->managePermission;
			$kode_universal = $id;
			$jumlah = 1;
			$sql            = $this->db->last_query();
			simpan_aktifitas($nm_hak_akses, $kode_universal, $keterangan, $jumlah, $sql, $status);
		}
		$param = array(
			'save' => $result,
			'id' => $id
		);
		echo json_encode($param);
	}

	public function review($id)
	{
		// $controller			= ucfirst(strtolower($this->uri->segment(1)));
		// $Arr_Akses			= getAcccesmenu($controller);
		$data = $this->Expense_model->GetDataHeader($id);
		$data_detail	= $this->Expense_model->GetDataDetail($data->no_doc);
		// $data_departement = $this->All_model->GetDeptCombo();
		$data_budget = $this->All_model->GetCoaCombo('5');
		$data_user = $this->All_model->GetUserCombo();
		$combodept	= $this->Expense_model->getArray('department', array(), 'id', 'nm_dept');
		// $data_coa = $this->All_model->GetCoaCombo('5', "a.no_perkiraan like '1101%'");

		$this->db->select('a.no_perkiraan, a.nama');
		$this->db->from(DBACC . '.coa_master a');
		$this->db->like('a.nama', 'bank');
		$data_coa = $this->db->get()->result();

		$data_departement = $this->db->get('ms_department')->result();

		// $so_number = $this->db->select('a.so_number, b.project')
		// 	->from('so_number a')
		// 	->join('production b', "REPLACE(a.id_bq,'BQ-','') = b.no_ipp", 'left')
		// 	->where('a.id_bq <>', 'x')
		// 	->get()
		// 	->result_array();
		// $combo_coa_pph = $this->All_model->Getcomboparamcoa('pph_pembelian');
		$data = array(
			'title'			=> 'View Expense Report',
			'action'		=> 'index',
			'data_user'	    => $data_user,
			'data_coa'		=> $data_coa,
			'data_budget'	=> $data_budget,
			'data_departement'	=> $data_departement,
			'data_detail'	=> $data_detail,
			'data'	    	=> $data,
			'stsview'	    => 'review',
			'combodept'		=> $combodept,
			'status'	    => $this->status,
			// 'combo_so'		=> $so_number,
			// 'combo_coa_pph'	=> $combo_coa_pph,
			// 'akses_menu'	=> $Arr_Akses
		);
		$this->template->set($data);
		$this->template->page_icon('fa fa-list');
		$this->template->render('expense_review');
		// $this->template('expense_review', $data);
	}

	public function return_confirm($id = '')
	{
		$result = false;
		$valid = 0;
		$data_session	= $this->session->userdata;
		$dateTime = date('Y-m-d H:i:s');
		$UserName = $data_session['app_session']['username'];
		if ($id != "") {
			$transfer_coa_bank	= $this->input->post("transfer_coa_bank");
			$transfer_tanggal	= $this->input->post("transfer_tanggal");
			$transfer_jumlah	= floatval(str_replace(',', '', $this->input->post("transfer_jumlah")));

			$get_expense = $this->db->get_where('tr_expense', ['id' => $id])->row();
			$get_pengembalian_expense = $this->db->get_where('tr_pengembalian_expense', ['no_doc' => $get_expense->no_doc, 'status' => 1])->result();

			$nilai_on_kembali = 0;
			foreach ($get_pengembalian_expense as $item) {
				$nilai_on_kembali += floatval($item->transfer_jumlah);
			}

			$sisa_expense = 0;
			if (!empty($get_expense->lebih_bayar) && $get_expense->lebih_bayar > 0) {
				$sisa_expense = floatval($get_expense->lebih_bayar);
			} elseif ($get_expense->jumlah < 0) {
				$sisa_expense = abs(floatval($get_expense->jumlah));
			} else {
				$calc = $this->db->select('IFNULL(SUM(kasbon), 0) - IFNULL(SUM(expense), 0) as diff')->get_where('tr_expense_detail', ['no_doc' => $get_expense->no_doc])->row();
				if (!empty($calc) && $calc->diff > 0) {
					$sisa_expense = floatval($calc->diff);
				} else {
					$sisa_expense = floatval($get_expense->jumlah);
				}
			}

			$total_nilai = ($transfer_jumlah + $nilai_on_kembali);
			$valid = 1;

			// Cek apakah ada pengembalian yang masih berstatus pending / waiting approval
			$check_pending = $this->db->where('no_doc', $get_expense->no_doc)
				->where('(status = 0 OR status IS NULL)')
				->count_all_results('tr_pengembalian_expense');

			if ($check_pending > 0) {
				$valid = 3; // Sedang menunggu approval
			} elseif ($total_nilai > $sisa_expense) {
				$valid = 2; // Melebihi sisa
			}

			if ($valid == 1) {
				$filenames = '';
				if (!empty($_FILES['transfer_file']['name'])) {
					$upload_dir = './uploads/expense/';
					if (!is_dir($upload_dir)) {
						mkdir($upload_dir, 0777, true);
					}
					@chmod($upload_dir, 0777);

					$config['upload_path']   = $upload_dir;
					$config['allowed_types'] = '*';
					$config['remove_spaces'] = TRUE;
					$config['encrypt_name']  = TRUE;
					$this->load->library('upload', $config);
					$this->upload->initialize($config);
					if ($this->upload->do_upload('transfer_file')) {
						$uploadData = $this->upload->data();
						$filenames  = $uploadData['file_name'];
					}
				}

				// Pastikan kolom transfer_file & status tersedia di tabel
				$this->load->dbforge();
				if (!$this->db->field_exists('transfer_file', 'tr_pengembalian_expense')) {
					$this->dbforge->add_column('tr_pengembalian_expense', [
						'transfer_file' => [
							'type' => 'VARCHAR',
							'constraint' => '255',
							'null' => TRUE,
							'default' => NULL
						]
					]);
				}
				if (!$this->db->field_exists('status', 'tr_pengembalian_expense')) {
					$this->dbforge->add_column('tr_pengembalian_expense', [
						'status' => [
							'type' => 'INT',
							'constraint' => 11,
							'null' => TRUE,
							'default' => 0
						]
					]);
				}
				if (!$this->db->field_exists('app_by', 'tr_pengembalian_expense')) {
					$this->dbforge->add_column('tr_pengembalian_expense', [
						'app_by' => [
							'type' => 'VARCHAR',
							'constraint' => '100',
							'null' => TRUE,
							'default' => NULL
						],
						'app_date' => [
							'type' => 'DATETIME',
							'null' => TRUE,
							'default' => NULL
						],
						'reject_by' => [
							'type' => 'VARCHAR',
							'constraint' => '100',
							'null' => TRUE,
							'default' => NULL
						],
						'reject_date' => [
							'type' => 'DATETIME',
							'null' => TRUE,
							'default' => NULL
						]
					]);
				}

				$insert_data = [
					'no_doc'            => $get_expense->no_doc,
					'transfer_coa_bank' => $transfer_coa_bank,
					'transfer_tanggal'  => $transfer_tanggal,
					'transfer_jumlah'   => $transfer_jumlah,
					'status'            => 0,
					'created_by'        => $this->auth->user_id() ? $this->auth->user_id() : $UserName,
					'created_date'      => date('Y-m-d H:i:s')
				];

				if ($this->db->field_exists('transfer_file', 'tr_pengembalian_expense')) {
					$insert_data['transfer_file'] = $filenames;
				}

				$this->db->trans_begin();
				$this->db->insert('tr_pengembalian_expense', $insert_data);
				// $recpc = $this->All_model->GetOneData('tr_expense', array('id' => $id, 'status' => '3'));
				// $exjumlah = $recpc->jumlah;
				// if ($exjumlah == 0) {
				// 	$Nomor_JV = $this->Jurnal_model->get_Nomor_Jurnal_Sales('101');
				// 	$jenis_jurnal = "JV";
				// 	$payment_date = date("Y-m-d");
				// } else {
				// 	$Nomor_JV = $this->Jurnal_model->get_Nomor_Jurnal_BUM('101');
				// 	$jenis_jurnal = "BUM";
				// 	$payment_date = $recpc->transfer_tanggal;
				// }
				// $det_Jurnaltes1 = array();
				// $ix = 0;
				// $ketpetty = '';
				// $ketpetty = $recpc->pettycash . ' ';
				// $this->db->update('tr_expense_detail', ['status' => '2'], ['no_doc' => $recpc->no_doc, 'status' => '1']);
				// $Bln 			= substr($payment_date, 5, 2);
				// $Thn 			= substr($payment_date, 0, 4);

				// $session = $this->session->userdata('app_session');
				// $rec = $this->db->query("select * from tr_expense_detail where no_doc='" . $recpc->no_doc . "'")->result();
				// $total = 0;
				// $nomor_jurnal = $jenis_jurnal . date("ymd") . rand(1000, 9999) . $ix;
				// foreach ($rec as $record) {
				// 	if ($record->id_kasbon != '') {
				// 		$det_Jurnaltes1[] = array(
				// 			'nomor' => $nomor_jurnal, 'tanggal' => $payment_date, 'tipe' => 'BUM', 'no_perkiraan' => $record->coa, 'keterangan' => $ketpetty . $record->deskripsi, 'no_request' => $recpc->no_doc, 'debet' => 0, 'kredit' => $record->kasbon, 'no_reff' =>  $recpc->no_doc, 'jenis_jurnal' => $jenis_jurnal, 'nocust' => $recpc->nama, 'stspos' => '1'
				// 		);
				// 		$datadetail = array(
				// 			'tipe'        	=> $jenis_jurnal,
				// 			'nomor'       	=> $Nomor_JV,
				// 			'tanggal'     	=> $payment_date,
				// 			'no_reff'     	=> $recpc->no_doc,
				// 			'no_perkiraan'	=> $record->coa,
				// 			'keterangan' 	=> $ketpetty . $record->deskripsi,
				// 			'debet' 		=> 0,
				// 			'kredit' 		=> $record->kasbon
				// 		);
				// 	} else {
				// 		//expense
				// 		$det_Jurnaltes1[] = array(
				// 			'nomor' => $nomor_jurnal, 'tanggal' => $payment_date, 'tipe' => 'BUM', 'no_perkiraan' => $record->coa, 'keterangan' => $ketpetty . $record->deskripsi, 'no_request' => $recpc->no_doc, 'debet' => $record->expense, 'kredit' => 0, 'no_reff' =>  $recpc->no_doc, 'jenis_jurnal' => $jenis_jurnal, 'nocust' => $recpc->nama, 'stspos' => '1'
				// 		);
				// 		$datadetail = array(
				// 			'tipe'        	=> $jenis_jurnal,
				// 			'nomor'       	=> $Nomor_JV,
				// 			'tanggal'     	=> $payment_date,
				// 			'no_reff'     	=> $recpc->no_doc,
				// 			'no_perkiraan'	=> $record->coa,
				// 			'keterangan' 	=> $ketpetty . $record->deskripsi,
				// 			'debet' 		=> $record->expense,
				// 			'kredit' 		=> 0
				// 		);
				// 		$total = $total + $record->expense;
				// 		if ($recpc->no_so != "") {
				// 			$datadeferred = array(
				// 				'no_so'        	=> $recpc->no_so,
				// 				'tanggal'     	=> $payment_date,
				// 				//							'no_reff'     	=> $recpc->no_doc,
				// 				'tipe'		 	=> 'expense',
				// 				'qty'	 		=> 1,
				// 				'amount' 		=> $record->expense,
				// 				'id_material'	=> "",
				// 				'nm_material'	=> "",
				// 				'keterangan'	=> $ketpetty,
				// 				'kode_trans'	=> $recpc->no_doc
				// 			);
				// 			$this->db->insert('tr_deferred', $datadeferred);
				// 		}
				// 	}
				// 	$this->db->insert(DBACC . '.jurnal', $datadetail);
				// }
				// if ($recpc->transfer_jumlah > 0) {
				// 	//bank coa
				// 	$det_Jurnaltes1[] = array(
				// 		'nomor' => $nomor_jurnal, 'tanggal' => $payment_date, 'tipe' => 'BUM', 'no_perkiraan' => $recpc->transfer_coa_bank, 'keterangan' => $ketpetty, 'no_request' => $recpc->no_doc, 'debet' =>  $recpc->transfer_jumlah, 'kredit' => 0, 'no_reff' =>  $recpc->no_doc, 'jenis_jurnal' => $jenis_jurnal, 'nocust' => $recpc->nama, 'stspos' => '1'
				// 	);
				// 	$datadetail = array(
				// 		'tipe'        	=> $jenis_jurnal,
				// 		'nomor'       	=> $Nomor_JV,
				// 		'tanggal'     	=> $payment_date,
				// 		'no_reff'     	=> $recpc->no_doc,
				// 		'no_perkiraan'	=> $recpc->transfer_coa_bank,
				// 		'keterangan' 	=> $recpc->informasi,
				// 		'debet' 		=> $recpc->transfer_jumlah,
				// 		'kredit' 		=> 0
				// 	);
				// 	$this->db->insert(DBACC . '.jurnal', $datadetail);
				// 	$total = $total + $recpc->transfer_jumlah;
				// }
				// if ($recpc->add_ppn_nilai > 0) {
				// 	//ppn coa
				// 	$det_Jurnaltes1[] = array(
				// 		'nomor' => $nomor_jurnal, 'tanggal' => $payment_date, 'tipe' => 'BUM', 'no_perkiraan' => $recpc->add_ppn_coa, 'keterangan' => $ketpetty, 'no_request' => $recpc->no_doc, 'debet' =>  $recpc->add_ppn_nilai, 'kredit' => 0, 'no_reff' =>  $recpc->no_doc, 'jenis_jurnal' => $jenis_jurnal, 'nocust' => $recpc->nama, 'stspos' => '1'
				// 	);
				// 	$datadetail = array(
				// 		'tipe'        	=> $jenis_jurnal,
				// 		'nomor'       	=> $Nomor_JV,
				// 		'tanggal'     	=> $payment_date,
				// 		'no_reff'     	=> $recpc->no_doc,
				// 		'no_perkiraan'	=> $recpc->add_ppn_coa,
				// 		'keterangan' 	=> $ketpetty,
				// 		'debet' 		=> $recpc->add_ppn_nilai,
				// 		'kredit' 		=> 0
				// 	);
				// 	$this->db->insert(DBACC . '.jurnal', $datadetail);
				// }
				// if ($recpc->add_pph_nilai > 0) {
				// 	//pph coa
				// 	$det_Jurnaltes1[] = array(
				// 		'nomor' => $nomor_jurnal, 'tanggal' => $payment_date, 'tipe' => 'BUM', 'no_perkiraan' => $recpc->add_pph_coa, 'keterangan' => $ketpetty, 'no_request' => $recpc->no_doc, 'debet' =>  0, 'kredit' => $recpc->add_pph_nilai, 'no_reff' =>  $recpc->no_doc, 'jenis_jurnal' => $jenis_jurnal, 'nocust' => $recpc->nama, 'stspos' => '1'
				// 	);
				// 	$datadetail = array(
				// 		'tipe'        	=> $jenis_jurnal,
				// 		'nomor'       	=> $Nomor_JV,
				// 		'tanggal'     	=> $payment_date,
				// 		'no_reff'     	=> $recpc->no_doc,
				// 		'no_perkiraan'	=> $recpc->add_pph_coa,
				// 		'keterangan' 	=> $ketpetty,
				// 		'debet' 		=> 0,
				// 		'kredit' 		=> $recpc->add_pph_nilai
				// 	);
				// 	$this->db->insert(DBACC . '.jurnal', $datadetail);
				// }
				// $this->db->insert_batch('jurnaltras', $det_Jurnaltes1);
				// $keterangan	= 'Penerimaan Expense ' . $recpc->no_doc;
				// $dataJVhead = array(
				// 	'nomor' 	    	=> $Nomor_JV,
				// 	'tgl'	         	=> $payment_date,
				// 	'jml'	            => $total,
				// 	'kdcab'				=> '101',
				// 	'jenis_reff'	    => $jenis_jurnal,
				// 	'no_reff' 		    => $recpc->no_doc,
				// 	'jenis_ar'			=> $jenis_jurnal,
				// 	'note'				=> $keterangan,
				// 	'terima_dari'		=> $recpc->nama,
				// 	'user_id'			=> $UserName,
				// 	'ho_valid'			=> '',
				// 	'batal'			    => '0'
				// );
				// if ($exjumlah == 0) {
				// 	$dataJVhead = array('nomor' => $Nomor_JV, 'tgl' => $payment_date, 'jml' => $total, 'koreksi_no' => '-', 'kdcab' => '101', 'jenis' => $jenis_jurnal, 'keterangan' => $keterangan, 'bulan' => $Bln, 'tahun' => $Thn, 'user_id' => $UserName, 'memo' => $recpc->no_doc, 'tgl_jvkoreksi' => $payment_date, 'ho_valid' => '');
				// 	$this->db->insert(DBACC . '.javh', $dataJVhead);
				// } else {
				// 	$this->db->insert(DBACC . '.jarh', $dataJVhead);
				// 	$Qry_Update_Cabang_acc	 = "UPDATE " . DBACC . ".pastibisa_tb_cabang SET nobum=nobum + 1 WHERE nocab='101'";
				// 	$this->db->query($Qry_Update_Cabang_acc);
				// }
				// if (is_numeric($results)) {
				// 	$result	= TRUE;
				// } else {
				// 	$result = FALSE;
				// }
				if ($this->db->trans_status() === FALSE) {
					$result = FALSE;
					$this->db->trans_rollback();
				} else {
					$result = TRUE;
					$this->db->trans_commit();
				}
				// history('Approve data expense : ' . $id);
			}
		}
		$param = array(
			'save' => $result,
			'id' => $id,
			'valid' => $valid
		);
		echo json_encode($param);
	}

	public function get_pr_non_po()
	{
		$no_pr = $this->input->post('no_pr');

		$this->db->select('if(c.nama IS NULL, e.stock_name, c.nama) as material_name, a.propose_purchase as qty, if(d.code IS NULL, f.code, d.code) as unit, b.category as tipe_pr, a.id, a.price_ref')
			->from('material_planning_base_on_produksi_detail a')
			->join('material_planning_base_on_produksi b', 'b.so_number = a.so_number')
			->join('new_inventory_4 c', 'c.code_lv4 = a.id_material', 'left')
			->join('ms_satuan d', 'd.id = c.id_unit', 'left')
			->join('accessories e', 'e.id = a.id_material', 'left')
			->join('ms_satuan f', 'f.id = e.id_unit', 'left')
			->where('b.no_pr', $no_pr)
			->where('b.metode_pembelian', '2')
			->where('a.kasbon_created', null);
		$get_detail_pr_stok_material = $this->db->get()->result_array();

		$this->db->select('a.id, a.nm_barang as material_name, a.qty, c.code as unit, a.harga as price, (a.qty * a.harga) as total_price,"pr departemen" as tipe_pr, 0 as price_ref')
			->from('rutin_non_planning_detail a')
			->join('rutin_non_planning_header b', 'b.no_pr = a.no_pr', 'left')
			->join('ms_satuan c', 'c.id = a.satuan', 'left')
			->where('a.no_pr', $no_pr)
			->where('b.metode_pembelian', '2')
			->where('a.sts_app', 'Y')
			->where('a.kasbon_created', null);
		$get_detail_pr_departemen = $this->db->get()->result_array();

		$this->db->select('a.id, b.nama_asset as material_name, b.qty, "Pcs" as unit, b.budget as price, (b.budget * b.qty) as total_price, "pr asset" as tipe_pr, 0 as price_ref');
		$this->db->from('tran_pr_header a');
		$this->db->join('asset_planning b', 'b.no_pr = a.no_pr', 'left');
		$this->db->where('a.no_pr', $no_pr);
		$this->db->where('a.metode_pembelian', '2');
		$this->db->where('a.kasbon_created', null);
		$get_detail_pr_asset = $this->db->get()->result_array();

		$tipe_pr = '';

		// print_r(count($get_detail_pr_stok_material));
		// print_r(count($get_detail_pr_departemen));
		// exit;
		$valid = 1;
		$hasil = '';
		$grand_total = 0;
		if (count($get_detail_pr_stok_material) < 1 && count($get_detail_pr_departemen) < 1 && count($get_detail_pr_asset) < 1) {
			$valid = 0;
		} else {
			$no = 1;
			if (count($get_detail_pr_stok_material) > 0) {
				foreach ($get_detail_pr_stok_material as $detail_pr) :
					if ($tipe_pr == '') {
						$tipe_pr = $detail_pr['tipe_pr'];
					}

					$price_ref = $detail_pr['price_ref'];

					$hasil .= '<tr class="detail_pr_' . $detail_pr['id'] . '">';
					$hasil .= '<td class="text-center">' . $no . '</td>';
					$hasil .= '<td class="text-center">' . $detail_pr['material_name'] . '</td>';
					$hasil .= '<td class="text-center">' . number_format($detail_pr['qty']) . ' <input type="hidden" class="qty_' . $detail_pr['id'] . '" value="' . $detail_pr['qty'] . '"></td>';
					$hasil .= '<td class="text-center">' . $detail_pr['unit'] . '</td>';
					$hasil .= '<td class="text-center"><input type="text" name="price_input_' . $detail_pr['id'] . '" class="form-control form-control-sm text-right price_input price_input_' . $detail_pr['id'] . ' autonum" data-no="' . $detail_pr['id'] . '" value="' . $price_ref . '"></td>';
					$hasil .= '<td class="text-center"><input type="text" name="grand_total_' . $detail_pr['id'] . '" class="form-control form-control-sm text-right grand_total_' . $detail_pr['id'] . ' autonum" value="' . ($price_ref * $detail_pr['qty']) . '" readonly></td>';
					$hasil .= '<td class="text-center"><button type="button" class="btn btn-sm btn-danger del_detail" data-no="' . $detail_pr['id'] . '"><i class="fa fa-trash"></i></button></td>';
					$hasil .= '</tr>';
					$no++;

					$grand_total += ($price_ref * $detail_pr['qty']);
				endforeach;
			}

			if (count($get_detail_pr_departemen) > 0) {
				foreach ($get_detail_pr_departemen as $detail_pr) :
					if ($tipe_pr == '') {
						$tipe_pr = $detail_pr['tipe_pr'];
					}

					$hasil .= '<tr class="detail_pr_' . $detail_pr['id'] . '">';
					$hasil .= '<td class="text-center">' . $no . '</td>';
					$hasil .= '<td class="text-center">' . $detail_pr['material_name'] . '</td>';
					$hasil .= '<td class="text-center">' . number_format($detail_pr['qty']) . ' <input type="hidden" class="qty_' . $detail_pr['id'] . '" value="' . $detail_pr['qty'] . '"></td>';
					$hasil .= '<td class="text-center">' . $detail_pr['unit'] . '</td>';
					$hasil .= '<td class="text-center"><input type="text" name="price_input_' . $detail_pr['id'] . '" class="form-control form-control-sm text-right price_input price_input_' . $detail_pr['id'] . ' autonum" data-no="' . $detail_pr['id'] . '" value="' . $detail_pr['price'] . '"></td>';
					$hasil .= '<td class="text-center"><input type="text" name="grand_total_' . $detail_pr['id'] . '" class="form-control form-control-sm text-right grand_total_' . $detail_pr['id'] . ' autonum" value="' . $detail_pr['total_price'] . '" readonly></td>';
					$hasil .= '<td class="text-center"><button type="button" class="btn btn-sm btn-danger del_detail" data-no="' . $detail_pr['id'] . '"><i class="fa fa-trash"></i></button></td>';
					$hasil .= '</tr>';

					$grand_total += ($detail_pr['total_price']);
					$no++;
				endforeach;
			}

			if (count($get_detail_pr_asset)) {
				foreach ($get_detail_pr_asset as $detail_pr) :
					if ($tipe_pr == '') {
						$tipe_pr = $detail_pr['tipe_pr'];
					}

					$hasil .= '<tr class="detail_pr_' . $detail_pr['id'] . '">';
					$hasil .= '<td class="text-center">' . $no . '</td>';
					$hasil .= '<td class="text-center">' . $detail_pr['material_name'] . '</td>';
					$hasil .= '<td class="text-center">' . number_format($detail_pr['qty']) . ' <input type="hidden" class="qty_' . $detail_pr['id'] . '" value="' . $detail_pr['qty'] . '"></td>';
					$hasil .= '<td class="text-center">' . $detail_pr['unit'] . '</td>';
					$hasil .= '<td class="text-center"><input type="text" name="price_input_' . $detail_pr['id'] . '" class="form-control form-control-sm text-right price_input price_input_' . $detail_pr['id'] . ' autonum" data-no="' . $detail_pr['id'] . '" value="' . $detail_pr['price'] . '"></td>';
					$hasil .= '<td class="text-center"><input type="text" name="grand_total_' . $detail_pr['id'] . '" class="form-control form-control-sm text-right grand_total_' . $detail_pr['id'] . ' autonum" value="' . $detail_pr['total_price'] . '" readonly></td>';
					$hasil .= '<td class="text-center"><button type="button" class="btn btn-sm btn-danger del_detail" data-no="' . $detail_pr['id'] . '"><i class="fa fa-trash"></i></button></td>';
					$hasil .= '</tr>';

					$grand_total += ($detail_pr['total_price']);
					$no++;
				endforeach;
			}
		}

		$pesan = '';
		if ($valid == '0') {
			$pesan = 'Sorry, PR not found !';
		}

		echo json_encode([
			'sts' => $valid,
			'hasil' => $hasil,
			'pesan' => $pesan,
			'tipe_pr' => $tipe_pr,
			'grand_total' => $grand_total
		]);
	}

	public function del_detail()
	{
		$id_detail = $this->input->post('id_detail');

		$this->db->trans_begin();

		$this->db->delete('tr_expense_detail', ['id' => $id_detail]);

		$this->db->trans_commit();
	}

	public function del_detail_kasbon_non_po()
	{
		$id_detail = $this->input->post('id_detail');
		$id_kasbon_non_po = $this->input->post('id_kasbon_non_po');

		$this->db->trans_begin();

		$this->db->update('tr_kasbon', ['id_expense_pett_pr_non_po' => null], ['no_doc' => $id_kasbon_non_po]);
		$this->db->delete('tr_expense_detail', ['id' => $id_detail]);

		$this->db->trans_commit();
	}

	public function add_kasbon_pr()
	{
		$post = $this->input->post();

		$get_kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $post['no_doc']])->row();

		echo json_encode([
			'no_doc' => $get_kasbon->no_doc,
			'keperluan' => $get_kasbon->keperluan,
			'jumlah_kasbon' => $get_kasbon->jumlah_kasbon,
		]);
	}

	public function add_ganti_expense()
	{
		$post = $this->input->post();

		$get_expense = $this->db->get_where('tr_expense', ['no_doc' => $post['no_doc']])->row();

		$this->db->trans_start();

		$this->db->insert('tr_expense_detail', [
			'tanggal' => $post['tgl'],
			'no_doc' => $this->auth->user_id(),
			'qty' => 1,
			'harga' => $get_expense->jumlah,
			'total_harga' => $get_expense->jumlah,
			'status' => 0,
			'expense' => $get_expense->jumlah,
			'created_by' => $this->auth->user_name(),
			'created_on' => date('Y-m-d H:i:s'),
			'id_expense_bayar_sisa' => $post['no_doc']
		]);

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
		} else {
			$this->db->trans_commit();
		}

		$get_expensed_bayar = $this->db->get_where('tr_expense_detail', ['id_expense_bayar_sisa' => $post['no_doc']])->row();


		echo json_encode([
			'no_doc' => $get_expense->no_doc,
			'informasi' => $get_expense->informasi,
			'jumlah' => $get_expense->jumlah,
			'id_detail' => $get_expensed_bayar->id,
			'no_doc2' => $get_expensed_bayar->no_doc
		]);
	}

	public function refresh_list_kasbon_non_pr()
	{
		$post = $this->input->post();

		if ($post['no_doc'] !== '' && $post['no_doc'] !== null) {
			$data_kasbon_pr_pet = $this->db->get_where('tr_kasbon', ['no_doc !=' => $post['no_doc'], 'metode_pembayaran' => 2, 'id_expense_pett_pr_non_po' => null])->result();
		} else {
			$data_kasbon_pr_pet = $this->db->get_where('tr_kasbon', ['metode_pembayaran' => 2, 'id_expense_pett_pr_non_po' => null])->result();
		}

		$hasil = '';
		foreach ($data_kasbon_pr_pet as $item) {
			$hasil .= '<tr>';
			$hasil .= '<td class="text-center">' . $item->created_by . '</td>';
			$hasil .= '<td class="text-left">' . $item->no_doc . '</td>';
			$hasil .= '<td class="text-left">' . $item->keperluan . '</td>';
			$hasil .= '<td class="text-center">' . number_format($item->jumlah_kasbon) . '</td>';
			$hasil .= '<td class="text-center">
									<button type="button" class="btn btn-sm btn-success add_kasbon_pr" data-no_doc="' . $item->no_doc . '">Bayar</button>
								</td>';
			$hasil .= '</tr>';
		}

		echo $hasil;
	}

	public function refresh_list_expense_kembalian()
	{
		$post = $this->input->post();

		// if ($post['no_doc'] !== '' && $post['no_doc'] !== null) {
		// 	$this->db->select('a.*');
		// 	$this->db->from('tr_expense a');
		// 	$this->db->where('(a.tipe_pengembalian = 1 OR a.tipe_penggantian = 1)');
		// 	$this->db->where('a.status', 1);
		// 	$this->db->where('a.jumlah <>', 0);
		// 	$this->db->where('a.exp_pib', null);
		// 	$this->db->where('a.exp_inv_po', null);
		// 	$this->db->where('a.pettycash', null);
		// 	$this->db->where('a.expense_id_kembalian', null);
		// 	$this->db->where('a.no_doc <>', $post['no_doc']);
		// 	$data_expense_kembalian = $this->db->get()->result();
		// } else {
		// 	$this->db->select('a.*');
		// 	$this->db->from('tr_expense a');
		// 	$this->db->where('(a.tipe_pengembalian = 1 OR a.tipe_penggantian = 1)');
		// 	$this->db->where('a.status', 1);
		// 	$this->db->where('a.jumlah <>', 0);
		// 	$this->db->where('a.exp_pib', null);
		// 	$this->db->where('a.exp_inv_po', null);
		// 	$this->db->where('a.pettycash', null);
		// 	$this->db->where('a.expense_id_kembalian', null);
		// 	$data_expense_kembalian = $this->db->get()->result();
		// }

		$this->db->select('a.*');
		$this->db->from('tr_expense a');
		$this->db->where('(a.tipe_pengembalian = 1 OR a.tipe_penggantian = 1)');
		$this->db->where('a.status', 1);
		$this->db->where('a.jumlah <>', 0);
		$this->db->where('a.exp_pib', null);
		$this->db->where('a.exp_inv_po', null);
		$this->db->where('a.pettycash', null);
		$this->db->where('a.expense_id_kembalian', null);
		$this->db->where('(SELECT COUNT(aa.id) FROM tr_expense_detail aa WHERE aa.id_expense_bayar_sisa = a.no_doc) <', 1);
		$data_expense_kembalian = $this->db->get()->result();

		$hasil = '';
		foreach ($data_expense_kembalian as $item) {
			$hasil .= '<tr>';
			$hasil .= '<td class="text-center">' . $item->created_by . '</td>';
			$hasil .= '<td class="text-left">' . $item->no_doc . '</td>';
			$hasil .= '<td class="text-left">' . $item->informasi . '</td>';
			$hasil .= '<td class="text-center">' . number_format($item->jumlah) . '</td>';
			$hasil .= '<td class="text-center">
									<button type="button" class="btn btn-sm btn-success add_ganti_expense" data-no_doc="' . $item->no_doc . '">Bayar</button>
								</td>';
			$hasil .= '</tr>';
		}

		echo $hasil;
	}

	public function del_detail_kembalian_expense()
	{
		$id_detail = $this->input->post('id_detail');
		$id_expense_kembalian = $this->input->post('id_expense_kembalian');

		$this->db->trans_begin();

		$this->db->update('tr_expense', ['expense_id_kembalian' => null], ['no_doc' => $id_expense_kembalian]);
		$this->db->delete('tr_expense_detail', ['id' => $id_detail]);

		$this->db->trans_commit();
	}

	public function copy_pr_doc()
	{
		$post = $this->input->post();

		$no_pr = $post['no_pr'];

		$this->db->select('a.id, a.no_pr, a.document');
		$this->db->from('rutin_non_planning_header a');
		$this->db->where('a.no_pr', $no_pr);
		$get_pr_dept = $this->db->get()->row();

		// kolom dokumen_pendukung belum tentu ada di semua database
		$get_pr_asset = null;
		if ($this->db->field_exists('dokumen_pendukung', 'tran_pr_header')) {
			$this->db->select('a.no_pr, a.dokumen_pendukung');
			$this->db->from('tran_pr_header a');
			$this->db->where('a.no_pr', $no_pr);
			$query_pr_asset = $this->db->get();
			if ($query_pr_asset) {
				$get_pr_asset = $query_pr_asset->row();
			}
		}

		$file_name = '';
		$doc_file = '';
		$to_doc_file = '';
		if (!empty($get_pr_dept)) {
			if (!empty($get_pr_dept->document)) {
				// default uploads/pr, fallback ke assets/pr untuk file lama
				$doc_file = 'uploads/pr/' . $get_pr_dept->document;
				if (!file_exists(FCPATH . $doc_file) && file_exists(FCPATH . 'assets/pr/' . $get_pr_dept->document)) {
					$doc_file = 'assets/pr/' . $get_pr_dept->document;
				}
				$to_doc_file = 'uploads/expense/' . $get_pr_dept->document;
				$file_name = $get_pr_dept->document;
			}
		}
		if (!empty($get_pr_asset)) {
			if (!empty($get_pr_asset->dokumen_pendukung)) {
				// default uploads/pr, fallback ke assets/pr bila file hanya ada di sana
				$doc_file = 'uploads/pr/' . $get_pr_asset->dokumen_pendukung;
				if (!file_exists(FCPATH . $doc_file) && file_exists(FCPATH . 'assets/pr/' . $get_pr_asset->dokumen_pendukung)) {
					$doc_file = 'assets/pr/' . $get_pr_asset->dokumen_pendukung;
				}
				$to_doc_file = 'uploads/expense/' . $get_pr_asset->dokumen_pendukung;
				$file_name = $get_pr_asset->dokumen_pendukung;
			}
		}

		echo json_encode([
			'file_name' => $file_name,
			'doc_file' => $doc_file,
			'to_doc_file' => $to_doc_file
		]);
	}

	public function get_data_transport_input()
	{
		$this->Expense_model->get_data_transport_input();
	}
	public function get_data_transport_req_fin_list()
	{
		$this->Expense_model->get_data_transport_req_fin_list();
	}
	public function get_data_transport_req()
	{
		$this->Expense_model->get_data_transport_req();
	}

	public function get_data_transport_req_all()
	{
		$this->Expense_model->get_data_transport_req_all();
	}

	// export excel list expense
	public function download_excel($mode = '')
	{
		set_time_limit(0);
		ini_set('memory_limit', '1024M');
		$this->load->library("PHPExcel");

		$objPHPExcel = new PHPExcel();

		$whiteCenterBold = whiteCenterBold();
		$mainTitle       = mainTitle();
		$tableBodyCenter = tableBodyCenter();
		$tableBodyLeft   = tableBodyLeft();

		$sheet = $objPHPExcel->getActiveSheet();

		$headers   = array('#', 'NO DOKUMEN', 'TANGGAL', 'NAMA', 'JENIS', 'APPROVAL', 'APPROVAL DATE', 'KETERANGAN', 'STATUS');
		$Col_Akhir = getColsChar(count($headers));

		$sheet->setCellValue('A1', 'EXPENSE REPORT');
		$sheet->getStyle('A1:' . $Col_Akhir . '2')->applyFromArray($mainTitle);
		$sheet->mergeCells('A1:' . $Col_Akhir . '2');

		$headRow = 4;
		foreach ($headers as $i => $title) {
			$Cols = getColsChar($i + 1);
			$sheet->getColumnDimension($Cols)->setAutoSize(true);
			$sheet->setCellValue($Cols . $headRow, $title);
			$sheet->getStyle($Cols . $headRow)->applyFromArray($whiteCenterBold);
		}

		if ($mode === 'all') {
			// sama dengan halaman Expense Report List (semua user)
			$dataResult = $this->Expense_model->GetListData();
		} else {
			// sama dengan halaman index (milik user login)
			$dataResult = $this->Expense_model->GetListData(array('nama' => $this->auth->user_name(), 'pettycash' => null, 'exp_pib' => null));
		}
		$row = $headRow;
		$no  = 0;
		if (!empty($dataResult)) {
			foreach ($dataResult as $record) {
				$no++;
				$row++;
				$tgl_doc  = (!empty($record->tgl_doc) && $record->tgl_doc != '0000-00-00') ? date('d M Y', strtotime($record->tgl_doc)) : '-';
				$app_date = (!empty($record->approved_on) && $record->approved_on != '0000-00-00 00:00:00') ? date('d M Y H:i', strtotime($record->approved_on)) : '-';
				$values = array(
					$no,
					$record->no_doc,
					$tgl_doc,
					($record->nmuser ?: $record->nama),
					(($record->pettycash != null) ? 'Pettycash' : 'Expense'),
					($record->nmapproval ?: '-'),
					$app_date,
					$record->informasi,
					(isset($this->status[$record->status]) ? $this->status[$record->status] : $record->status),
				);
				foreach ($values as $i => $val) {
					$Cols = getColsChar($i + 1);
					$sheet->setCellValueExplicit($Cols . $row, $val, PHPExcel_Cell_DataType::TYPE_STRING);
					$sheet->getStyle($Cols . $row)->applyFromArray(in_array($i, array(0, 2, 4, 6, 8)) ? $tableBodyCenter : $tableBodyLeft);
				}
			}
		}

		$sheet->setTitle('Expense Report');
		$objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel5');
		ob_end_clean();
		header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
		header("Cache-Control: no-store, no-cache, must-revalidate");
		header("Cache-Control: post-check=0, pre-check=0", false);
		header("Pragma: no-cache");
		header('Content-Type: application/vnd.ms-excel');
		header('Content-Disposition: attachment;filename="expense-report-' . date('YmdHis') . '.xls"');
		$objWriter->save("php://output");
		exit;
	}
}
