<?php

use FontLib\Table\Type\post;

if (!defined('BASEPATH')) exit('No direct script access allowed');

/*
 * @author Harboens
 * @copyright Copyright (c) 2022
 *
 * This is controller for Request Payment
 */

$status = array();
class Request_payment extends Admin_Controller
{

	//Permission
	protected $viewPermission   = "Request_Payment.View";
	protected $addPermission    = "Request_Payment.Add";
	protected $managePermission = "Request_Payment.Manage";
	protected $deletePermission = "Request_Payment.Delete";

	protected $status;

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('Request_payment/Request_payment_model', 'All/All_model', 'Jurnal_nomor/Jurnal_model'));
		$this->load->helper('periodik'); // tautan lampiran periodik di detail_approve dan detail_approve_checker
		$this->template->title('Manage Request Payment');
		$this->template->page_icon('fa fa-table');
		$this->status = array("0" => "Baru", "1" => "Disetujui", "2" => "Selesai");
		date_default_timezone_set("Asia/Bangkok");
	}

	public function index()
	{
		$this->template->title('Request Payment');
		$this->template->render('index');
	}

	public function payment_list()
	{
		$data = $this->Request_payment_model->GetListDataPaymentList();
		$list_tgl_pengajuan_pembayaran = $this->Request_payment_model->get_payment_paid();

		$this->template->set('data', $data);
		$this->template->set('list_tgl_pengajuan_pembayaran', $list_tgl_pengajuan_pembayaran);
		$this->template->title('Payment List');
		$this->template->render('payment_list');
	}

	public function save_request()
	{
		$status	= $this->input->post("status");

		$this->db->trans_begin();
		if (!empty($status)) {
			foreach ($status as $val) {
				// print_r($this->input->post("tanggal_" . $val));
				// exit;

				$config['upload_path'] = './uploads/expense/';
				$config['allowed_types'] = '*';
				$config['remove_spaces'] = TRUE;
				$config['encrypt_name'] = TRUE;

				$filenames = '';
				$this->upload->initialize($config);
				if ($this->upload->do_upload('upload_doc_' . $val)) {
					$uploadData = $this->upload->data();
					$filenames = $uploadData['file_name'];
				}

				$tipe = $this->input->post("tipe_" . $val);
				$no_doc = $this->input->post("no_doc_" . $val);
				$data =  array(
					'no_doc' => $no_doc,
					'nama' => $this->input->post("nama_" . $val),
					'tgl_doc' => $this->input->post("tgl_doc_" . $val),
					'tanggal' => date('Y-m-d', strtotime($this->input->post("tanggal_" . $val))),
					'keperluan' => $this->input->post("keperluan_" . $val),
					'tipe' => $tipe,
					'jumlah' => $this->input->post("jumlah_" . $val),
					'ids' => $this->input->post("ids_" . $val),
					'status' => 0,
					'bank_id' => $this->input->post("bank_id_" . $val),
					'accnumber' => $this->input->post("accnumber_" . $val),
					'accname' => $this->input->post("accname_" . $val),
					'created_by' => $this->auth->user_name(),
					'created_on' => date("Y-m-d h:i:s"),
					'currency' => $this->input->post('currency_' . $val),
					'bank_name' => $this->input->post('bank_' . $val),
					'admin_bank' => str_replace(',', '', $this->input->post('admin_charge_' . $val)),
					'tipe_pph' => $this->input->post('tipe_pph_' . $val),
					'total_pph' => str_replace(',', '', $this->input->post('nilai_pph_' . $val)),
					'link_doc' => $filenames
				);
				$idreq = $this->All_model->dataSave('request_payment', $data);
				if ($tipe == 'transportasi') {
					$this->All_model->dataUpdate('tr_transport_req', array('status' => 2), array('no_doc' => $no_doc));
				}
				if ($tipe == 'kasbon') {
					$get_kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $no_doc])->row();
					if ($get_kasbon->status = 4) {
						$this->All_model->dataUpdate('tr_kasbon', array('status' => 2), array('no_doc' => $no_doc));
					} else {
						$this->All_model->dataUpdate('tr_kasbon', array('status' => 2), array('no_doc' => $no_doc));
					}
				}
				if ($tipe == 'expense') {
					$this->All_model->dataUpdate('tr_expense', array('status' => 2), array('no_doc' => $no_doc));
				}
				if ($tipe == 'nonpo') {
					$this->All_model->dataUpdate('tr_non_po_header', array('status' => 4), array('no_doc' => $no_doc));
				}
				if ($tipe == 'periodik') {
					$this->All_model->dataUpdate('tr_pengajuan_rutin_detail', array('id_payment' => $idreq), array('no_doc' => $no_doc, 'id' => $this->input->post("ids_" . $val)));
				}
				if ($tipe == 'direct_payment') {
					$this->db->update('tr_direct_payment', ['sts' => 2], ['no_doc' => $this->input->post('no_doc_' . $val)]);
				}
			}
		}
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = false;
		} else {
			$this->db->trans_commit();
			$result = true;
		}
		$param = array(
			'save' => $result
		);
		echo json_encode($param);
	}

	public function list_approve()
	{
		$data = $this->Request_payment_model->GetListDataApproval('status <> 2');

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$this->template->set('data', $data);
		$this->template->set('list_no_invoice', $list_no_invoice);
		$this->template->title('Request Payment Approval');
		$this->template->render('list_approve');
	}

	public function list_approve_checker()
	{
		$data = $this->Request_payment_model->GetListDataApproval('a.status <> 2 AND a.app_checker IS NULL');

		$data_kasbon = $this->Request_payment_model->GetListDataApproval('1 = 1');
		$data_expense = $this->Request_payment_model->GetListDataApproval('1 = 1');

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$this->template->set('tingkat_approval', 1);
		$this->template->set('data', $data);
		$this->template->set('data_kasbon', $data_kasbon);
		$this->template->set('data_expense', $data_expense);
		$this->template->set('list_no_invoice', $list_no_invoice);
		$this->template->title('Request Payment Approval Checker');
		$this->template->render('list_approve_checker');
	}

	public function list_approve_management()
	{
		$data = $this->Request_payment_model->GetListDataApproval('a.status <> 2 AND a.app_checker = 1');
		// echo '<pre>';
		// print_r($data);
		// echo '</pre>';
		// die();

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$this->template->set('tingkat_approval', 2);
		$this->template->set('data', $data);
		$this->template->set('list_no_invoice', $list_no_invoice);
		$this->template->title('Request Payment Approval Management');
		$this->template->render('list_approve_management');
	}

	/* 
	##########
	# Updated by Hikmat A.R 15-08-2022
	##########
	*/

	public function approval_payment($type = null, $id = null)
	{
		$type 		= $_GET['type'];
		$id_exp 	= $_GET['id'];

		$get_id = $this->db->get_where('request_payment', ['id' => $id_exp])->row();

		$id = $get_id->ids;

		$this->template->title('Approval Payment');

		/* Expense */
		if (isset($type) && $type == 'expense') {
			$data 			= $this->db->get_where('tr_expense', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_expense_detail', ['no_doc' => $data->no_doc, 'req_payment' => 1])->result();
		}

		/* Kasbon */
		$kasbon_pr = 0;
		$data_detail_pr_kasbon = '';
		if (isset($type) && $type == 'kasbon') {
			$data 			= $this->db->get_where('tr_kasbon', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_kasbon', ['id' => $id])->result();
			if (!empty($data->id_pr)) {
				$kasbon_pr = 1;
				$data_detail_pr_kasbon = $this->db->get_where('tr_pr_detail_kasbon', ['id_kasbon' => $data->no_doc])->result();
			}
		}

		/* Transportasi */
		if (isset($type) && $type == 'transport') {
			$data 			= $this->db->get_where('tr_transport_req', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_transport', ['no_req' => $data->no_doc])->result();
		}

		/* NON PO */
		if (isset($type) && $type == 'nonpo') {
			$data 			= $this->db->get_where('tr_non_po_header', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_non_po_detail', ['no_doc' => $data->no_doc])->result();
		}

		/* Periodik/Rutin */
		if (isset($type) && $type == 'periodik') {
			$data 			= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $id])->result();
		}

		// Direct Payment
		if (isset($type) && $type == 'direct_payment') {
			$data 			= $this->db->get_where('tr_direct_payment', ['no_doc' => $get_id->no_doc])->row();
			$data_detail	= $this->db->get_where('tr_direct_payment', ['no_doc' => $get_id->no_doc])->result();
		}

		// Cash (PR Cash / tr_pr_non_po)
		if (isset($type) && $type == 'cash') {
			$data 			= $this->db->get_where('tr_pr_non_po', ['no_non_po' => $get_id->no_doc])->row();
			// Detail per item PR (bukan satu baris per dokumen)
			$data_detail	= $this->Request_payment_model->get_cash_items($get_id->no_doc, $get_id->jumlah);
		}

		// $data_budget 	= $this->All_model->GetComboBudget('', 'EXPENSE', date('Y'));
		// $data_pc 		= $this->All_model->GetPettyCashCombo();

		// $this->template->set('data_pc', $data_pc);
		// $this->template->set('data_budget', $data_budget);
		// $this->template->set('data_detail', $data_detail);
		// $this->template->set('status', $this->status);
		// $this->template->set('data', $data);
		// $this->template->set('stsview', 'view');

		$get_req_payment = $this->db->get_where('request_payment', ['id' => $id_exp])->row_array();

		$list_coa = [];
		$get_coa = $this->db->get(DBACC . '.coa_master')->result();
		foreach ($get_coa as $item_coa) {
			$list_coa[$item_coa->no_perkiraan] = $item_coa->nama;
		}

		$this->template->set([
			'type'		 => $type,
			'header'	 => $data,
			'details' 	=> $data_detail,
			'kasbon_pr' => $kasbon_pr,
			'data_detail_pr_kasbon' => $data_detail_pr_kasbon,
			'data_req_payment' => $get_req_payment,
			'list_coa' => $list_coa
		]);
		$this->template->render('detail_approve');
	}

	public function approval_payment_checker($type = null, $id = null)
	{
		$type 		= $_GET['type'];
		$id_exp 	= $_GET['id'];

		$get_id = $this->db->get_where('request_payment', ['id' => $id_exp])->row();

		$id = $get_id->ids;

		$this->template->title('Approval Payment');

		/* Expense */
		if (isset($type) && $type == 'expense') {
			$data 			= $this->db->get_where('tr_expense', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_expense_detail', ['no_doc' => $data->no_doc, 'id_kasbon' => null])->result();
		}

		/* Kasbon */
		$kasbon_pr = 0;
		$data_detail_pr_kasbon = '';
		if (isset($type) && $type == 'kasbon') {
			$data 			= $this->db->get_where('tr_kasbon', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_kasbon', ['id' => $id])->result();
			if (!empty($data->id_pr)) {
				$kasbon_pr = 1;
				$data_detail_pr_kasbon = $this->db->get_where('tr_pr_detail_kasbon', ['id_kasbon' => $data->no_doc])->result();
			}
		}

		/* Transportasi */
		if (isset($type) && $type == 'transport') {
			$data 			= $this->db->get_where('tr_transport_req', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_transport', ['no_req' => $data->no_doc])->result();
		}

		/* NON PO */
		if (isset($type) && $type == 'nonpo') {
			$data 			= $this->db->get_where('tr_non_po_header', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_non_po_detail', ['no_doc' => $data->no_doc])->result();
		}

		/* Periodik/Rutin */
		if (isset($type) && $type == 'periodik') {
			$data 			= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $id])->row();
			$data_detail	= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $id])->result();
		}

		// Direct Payment
		if (isset($type) && $type == 'direct_payment') {
			$data 			= $this->db->get_where('tr_direct_payment', ['no_doc' => $get_id->no_doc])->row();
			$data_detail	= $this->db->get_where('tr_direct_payment', ['no_doc' => $get_id->no_doc])->result();
		}

		// Cash (PR Cash / tr_pr_non_po)
		if (isset($type) && $type == 'cash') {
			$data 			= $this->db->get_where('tr_pr_non_po', ['no_non_po' => $get_id->no_doc])->row();
			// Detail per item PR (bukan satu baris per dokumen)
			$data_detail	= $this->Request_payment_model->get_cash_items($get_id->no_doc, $get_id->jumlah);
		}

		// $data_budget 	= $this->All_model->GetComboBudget('', 'EXPENSE', date('Y'));
		// $data_pc 		= $this->All_model->GetPettyCashCombo();

		// $this->template->set('data_pc', $data_pc);
		// $this->template->set('data_budget', $data_budget);
		// $this->template->set('data_detail', $data_detail);
		// $this->template->set('status', $this->status);
		// $this->template->set('data', $data);
		// $this->template->set('stsview', 'view');

		$get_req_payment = $this->db->get_where('request_payment', ['id' => $id_exp])->row_array();

		$list_coa = [];
		$get_coa = $this->db->get(DBACC . '.coa_master')->result();
		foreach ($get_coa as $item_coa) {
			$list_coa[$item_coa->no_perkiraan] = $item_coa->nama;
		}

		$this->template->set([
			'type'		 			=> $type,
			'header'	 			=> $data,
			'details' 				=> $data_detail,
			'kasbon_pr' 			=> $kasbon_pr,
			'data_detail_pr_kasbon' => $data_detail_pr_kasbon,
			'data_req_payment' 		=> $get_req_payment,
			'list_coa' 				=> $list_coa
		]);
		$this->template->render('detail_approve_checker');
	}


	/* public function save_approval()
	{
		$status	= $this->input->post("status");
		$this->db->trans_begin();
		if (!empty($status)) {
			foreach ($status as $val) {
				$data =  array(
					'status' => 1,
					'approved_by' => $this->auth->user_name(),
					'approved_on' => date("Y-m-d h:i:s"),
				);
				$this->All_model->dataUpdate('request_payment', $data, array('id' => $val));
			}
		}
		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = false;
		} else {
			$this->db->trans_commit();
			$result = true;
		}
		$param = array(
			'save' => $result
		);
		echo json_encode($param);
	} */


	/* 
	Update by Hikmat A.R (16/08)
	*/
	private function _getIdPayment($date)
	{
		$count 		= 1;
		//		$m 			= date_format(date_create($date), 'm');
		$y 			= date_format(date_create($date), 'Y');

		$sql 		= "SELECT count(id) as max_id FROM payment_approve where YEAR(tgl_doc) = '$y'";
		$max_id 	= $this->db->query($sql)->row()->max_id;

		if ($max_id > 0) {
			$max_id = (int)$max_id;
			$count 	= $max_id + 1;
		}
		$new_id  	= 'PAY' . $y . str_pad($count, 5, '0', STR_PAD_LEFT);
		return  $new_id;
	}


	private function _getIdDetail($payment_id)
	{
		$count 		= 1;
		$sql 		= "SELECT MAX(RIGHT(id,2)) as max_id FROM payment_approve_details where payment_id = '$payment_id'";
		$max_id 	= $this->db->query($sql)->row()->max_id;

		if ($max_id > 0) {
			$count 	= $max_id + 1;
		}

		// $new_id  	= 'PAY' . date('ym') . '-' . str_pad($count, 3, '0', STR_PAD_LEFT);
		return  $count;
	}

	public function save_approval_cons()
	{
		$id = $this->input->post('id');
		$no_doc_sendigs = $this->input->post('no_doc_sendigs');
		$id_expense = $this->input->post('id_expense');

		$get_request_payment = $this->db->get_where('request_payment', array('no_doc' => $no_doc_sendigs))->row();

		$get_user = $this->db->get_where('users', array('id_user' => $this->auth->user_id()))->row();

		if (!empty($get_request_payment)) {
			$get_kasbon = $this->db->get_where('tr_kasbon', array('no_doc' => $no_doc_sendigs))->row();

			$no_coa_bank = explode(' - ', $get_request_payment->bank_name);
			$no_coa_bank = $no_coa_bank[0];

			$kode_bank = '';
			$get_kode_bank = $this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $no_coa_bank])->row();
			if (!empty($get_kode_bank)) {
				$kode_bank = $get_kode_bank->kode_bank;
			}

			$Id = $this->Request_payment_model->generate_id_payment($kode_bank);

			$header = [
				'id' => $Id,
				'no_doc' => $no_doc_sendigs,
				'nama' => $get_user->nm_lengkap,
				'tgl_doc' => $get_kasbon->tgl_doc,
				'keperluan' => $get_kasbon->keperluan,
				'tipe' => 'kasbon',
				'jumlah' => $get_kasbon->jumlah_kasbon,
				'status' => '1',
				'tanggal' => date('Y-m-d'),
				'created_by' => $get_user->nm_lengkap,
				'created_on' => date('Y-m-d H:i:s'),
				'bank_id' => $get_kasbon->bank_id,
				'accnumber' => $get_kasbon->accnumber,
				'accname' => $get_kasbon->accname,
				'ids' => $get_kasbon->id,
				'currency' => $get_request_payment->currency,
				'bank_name' => $get_request_payment->bank_name,
				'link_doc' => $get_request_payment->link_doc
			];

			$id_detail = $this->Request_payment_model->generate_id_detail(1);

			$detail = [
				'id' => $id_detail,
				'payment_id' => $Id,
				'no_doc' => $no_doc_sendigs,
				'tgl_doc' => $get_kasbon->tgl_doc,
				'deskripsi' => $get_kasbon->keterangan,
				'qty' => 1,
				'harga' => $get_kasbon->jumlah_kasbon,
				'total' => $get_kasbon->jumlah_kasbon,
				'keterangan' => $get_kasbon->keterangan,
				'created_by' => $get_user->nm_lengkap,
				'created_on' => date('Y-m-d H:i:s')
			];
		} else {
			$get_request_payment = $this->db->get_where('request_payment', array('no_doc' => $id_expense))->row();

			$get_expense = $this->db->get_where('tr_expense', array('no_doc' => $id_expense))->row();

			$no_coa_bank = explode(' - ', $get_request_payment->bank_name);
			$no_coa_bank = $no_coa_bank[0];

			$kode_bank = '';
			$get_kode_bank = $this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $no_coa_bank])->row();
			if (!empty($get_kode_bank)) {
				$kode_bank = $get_kode_bank->kode_bank;
			}

			$Id = $this->Request_payment_model->generate_id_payment($kode_bank);

			$header = [
				'id' => $Id,
				'no_doc' => $id_expense,
				'nama' => $get_user->nm_lengkap,
				'tgl_doc' => $get_expense->tgl_doc,
				'keperluan' => $get_expense->informasi,
				'tipe' => 'expense',
				'jumlah' => $get_expense->jumlah,
				'status' => '1',
				'tanggal' => date('Y-m-d'),
				'created_by' => $get_user->nm_lengkap,
				'created_on' => date('Y-m-d H:i:s'),
				'bank_id' => $get_expense->bank_id,
				'accnumber' => $get_expense->accnumber,
				'accname' => $get_expense->accname,
				'ids' => $get_expense->id,
				'currency' => $get_request_payment->currency,
				'bank_name' => $get_request_payment->bank_name,
				'link_doc' => $get_request_payment->link_doc
			];

			$id_detail = $this->Request_payment_model->generate_id_detail(1);

			$detail = [
				'id' => $id_detail,
				'payment_id' => $Id,
				'no_doc' => $id_expense,
				'tgl_doc' => $get_expense->tgl_doc,
				'deskripsi' => $get_expense->informasi,
				'qty' => 1,
				'harga' => $get_expense->jumlah,
				'total' => $get_expense->jumlah,
				'keterangan' => $get_expense->informasi,
				'created_by' => $get_user->nm_lengkap,
				'created_on' => date('Y-m-d H:i:s')
			];
		}

		$this->db->trans_begin();

		$insert_payment = $this->db->insert('payment_approve', $header);
		if (!$insert_payment) {
			$this->db->trans_rollback();

			print_r($this->db->last_query());
			exit;
		}

		$insert_payment_detail = $this->db->insert('payment_approve_details', $detail);
		if (!$insert_payment_detail) {
			$this->db->trans_rollback();

			print_r($this->db->last_query());
			exit;
		}

		if ($get_request_payment->tipe == 'kasbon') {
			$arr_update_kasbon = [
				'status' => 3
			];

			$update_kasbon = $this->db->update('tr_kasbon', $arr_update_kasbon, array('no_doc' => $no_doc_sendigs));
		} else {
			$arr_update_expense = [
				'status' => 3
			];

			$update_expense = $this->db->update('tr_expense', $arr_update_expense, array('no_doc' => $id_expense));
		}

		$update_request_payment = $this->db->update('request_payment', ['status' => 2], ['no_doc' => $no_doc_sendigs]);
		$update_request_payment = $this->db->update('request_payment', ['status' => 2], ['no_doc' => $id_expense]);

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();

			$valid = 0;
			$msg = 'Please, try again later !';
		} else {
			$this->db->trans_commit();

			$valid = 1;
			$msg = 'Data has been approved !';
		}

		$hasil = [
			'status' => $valid,
			'msg' => $msg
		];

		echo json_encode($hasil);
	}

	public function save_approval()
	{
		$Data		= $this->input->post();
		$header 	= $this->db->get_where('request_payment', ['no_doc' => $Data['no_doc'], 'tipe' => $Data['tipe'], 'ids' => $Data['id']])->row_array();
		if ($Data['tipe'] == 'direct_payment') {
			$header 	= $this->db->get_where('request_payment', ['no_doc' => $Data['no_doc'], 'tipe' => $Data['tipe']])->row_array();
		}

		$no_coa_bank = explode(' - ', $header['bank_name']);
		$no_coa_bank = $no_coa_bank[0];

		$kode_bank = '';
		$get_kode_bank = $this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $no_coa_bank])->row();
		if (!empty($get_kode_bank)) {
			$kode_bank = $get_kode_bank->kode_bank;
		}

		$Id = $this->Request_payment_model->generate_id_payment($kode_bank);

		$ArrDetail 			= [];
		$kasbon_counted 	= false;

		$n = 0;
		foreach ($Data['item'] as $detail) {
			$n++;
			$id_detail = $this->Request_payment_model->generate_id_detail($n);

			if ($Data['tipe'] == 'expense') {
				$dtl 				= $this->db->get_where('tr_expense_detail', ['id' => $detail['id']])->row();
				$expense			= $this->db->get_where('tr_expense', ['id' => $Data['id']])->row();

				// Expense dari kasbon dibayar sebesar kurang_bayar SATU kali per dokumen.
				// Baris item ke-2 dst hanya diupdate statusnya (tidak menambah nilai pembayaran).
				$kasbon_line_extra = ($expense->id_kasbon != null && !empty($kasbon_counted));

				if ($expense->id_kasbon != null) {
					$harga = $expense->kurang_bayar;
					$total = $expense->kurang_bayar;
					$kasbon_counted = true;
				} else {
					$harga = $dtl->harga;
					$total = $dtl->total_harga;
					if ($dtl->kasbon > 0) {
						$harga = ($dtl->kasbon * -1);
						$total = ($dtl->kasbon * -1);
					}
				}

				if ($kasbon_line_extra) {
					$updateDetail[] = [
						'id' 			=> $dtl->id,
						'status' 		=> '2',
						'modified_by' 	=> $this->auth->user_name(),
						'modified_on' 	=> date("Y-m-d h:i:s"),
					];
					continue;
				}

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tanggal,
					'deskripsi' 	=> $dtl->deskripsi,
					'qty' 			=> $dtl->qty,
					'harga' 		=> $harga,
					'total' 		=> $total,
					'keterangan' 	=> $dtl->keterangan,
					'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> $dtl->coa,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];

				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '2',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];

				$updateExpense[] = [
					'id' 			=> $expense->id,
					'status' 		=> '3',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];

				if ($expense->id_kasbon != null) {
					$Harga[]			= $expense->kurang_bayar;
				} else {
					if ($dtl->id_kasbon == '') {
						$Harga[] 		= ($dtl->harga * $dtl->qty);
					} else {
						$Harga[] 		= ($dtl->kasbon * -1);
					}
				}
			}

			if ($Data['tipe'] == 'kasbon') {
				$dtl 				= $this->db->get_where('tr_kasbon', ['id' => $detail['id']])->row();

				if ($dtl->kurang_bayar != null) {
					$nilai = $dtl->kurang_bayar;
				} else {
					$nilai = $dtl->jumlah_kasbon;
				}

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tgl_doc,
					'deskripsi' 	=> $dtl->keperluan,
					'qty' 			=> '1',
					'harga' 		=> $nilai,
					'total' 		=> $nilai,
					'keterangan' 	=> $dtl->keperluan,
					'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> $dtl->coa,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];
				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '3',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];
				$Harga[] 		= $nilai;
			}

			if ($Data['tipe'] == 'transport') {
				$dtl 				= $this->db->get_where('tr_transport', ['id' => $detail['id']])->row();
				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_req,
					'tgl_doc' 		=> $dtl->tgl_doc,
					'deskripsi' 	=> $dtl->keperluan,
					'qty' 			=> '1',
					'harga' 		=> $dtl->jumlah_kasbon,
					'total' 		=> $dtl->jumlah_kasbon,
					'keterangan' 	=> $dtl->keperluan,
					'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> null,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];
				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '2',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];
				$Harga[] 		= $dtl->jumlah_kasbon;
			}

			if ($Data['tipe'] == 'nonpo') {
				$dtl 				= $this->db->get_where('tr_non_po_detail', ['id' => $detail['id']])->row();

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tgl_pr,
					'deskripsi' 	=> $dtl->deskripsi,
					'qty' 			=> '1',
					'harga' 		=> $dtl->nilai_satuan_request,
					'total' 		=> $dtl->total_request,
					'keterangan' 	=> $dtl->keterangan,
					// 'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> null,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];

				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '1',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];
				$Harga[] 		= $dtl->total_request;
			}

			if ($Data['tipe'] == 'periodik') {
				$dtl 				= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $detail['id']])->row();

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tanggal,
					'deskripsi' 	=> $dtl->keterangan,
					'qty' 			=> '1',
					'harga' 		=> $dtl->nilai,
					'total' 		=> $dtl->nilai,
					'keterangan' 	=> $dtl->keterangan,
					'doc_file' 		=> $dtl->doc_file,
					'coa' 			=> $dtl->coa,
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];

				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'status' 		=> '1',
					'modified_by' 	=> $this->auth->user_name(),
					'modified_on' 	=> date("Y-m-d h:i:s"),
				];
				$Harga[] 		= $dtl->nilai;
			}

			if ($Data['tipe'] == 'direct_payment') {
				$dtl = $this->db->get_where('tr_direct_payment', ['id' => $detail['id']])->row();
				$data_request_payment = $this->db->get_where('request_payment', ['no_doc' => $dtl->no_doc])->row();

				$nilai = $dtl->grand_total;

				$ArrDetail[] 		= [
					'id' 			=> $id_detail,
					'payment_id' 	=> $Id,
					'no_doc' 		=> $dtl->no_doc,
					'tgl_doc' 		=> $dtl->tgl_doc,
					'deskripsi' 	=> $dtl->deskripsi,
					'qty' 			=> '1',
					'harga' 		=> $nilai,
					'total' 		=> $nilai,
					'keterangan' 	=> $dtl->deskripsi,
					'doc_file' 		=> $data_request_payment->link_doc,
					'coa' 			=> '',
					'created_by' 	=> $this->auth->user_name(),
					'created_on' 	=> date("Y-m-d h:i:s"),
				];
				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'sts' 		=> '3'
				];
				$Harga[] 		= $nilai;
			}

			if ($Data['tipe'] == 'cash') {
				// Cash diproses utuh (semua item PR): rincian dibangun dari data PR di server,
				// bukan dari input form. Baris form ke-2 dst diabaikan.
				if ($n > 1) {
					continue;
				}

				$dtl = $this->db->get_where('tr_pr_non_po', ['id' => $detail['id'], 'no_non_po' => $Data['no_doc']])->row();
				if (empty($dtl)) {
					continue;
				}
				$data_request_payment = $this->db->get_where('request_payment', ['no_doc' => $dtl->no_non_po])->row();
				$jumlah_cash = (!empty($data_request_payment->jumlah)) ? $data_request_payment->jumlah : $dtl->total_pr;

				$items_cash = $this->Request_payment_model->get_cash_items($dtl->no_non_po, $jumlah_cash);
				$k = 0;
				foreach ($items_cash as $item_cash) {
					$k++;
					$ArrDetail[] 		= [
						'id' 			=> $this->Request_payment_model->generate_id_detail($k),
						'payment_id' 	=> $Id,
						'no_doc' 		=> $dtl->no_non_po,
						'tgl_doc' 		=> $item_cash->tgl_doc,
						'deskripsi' 	=> $item_cash->deskripsi,
						'qty' 			=> '1',
						'harga' 		=> $item_cash->nilai,
						'total' 		=> $item_cash->nilai,
						'keterangan' 	=> $item_cash->deskripsi,
						'doc_file' 		=> (!empty($data_request_payment->link_doc)) ? $data_request_payment->link_doc : '',
						'coa' 			=> $item_cash->coa,
						'created_by' 	=> $this->auth->user_name(),
						'created_on' 	=> date("Y-m-d h:i:s"),
					];
					$Harga[] 		= $item_cash->nilai;
				}

				$updateDetail[] = [
					'id' 			=> $dtl->id,
					'sts' 			=> '3'
				];
			}

			$id_detail++;
		}

		$header['jumlah'] 	= array_sum($Harga);
		$header['status'] 	= '1';
		// $header['tgl_bayar'] = $header['tanggal'];

		$this->db->trans_rollback();
		$this->db->trans_begin();

		if (($header)) {
			$header['id'] = $Id;
			$header['approved_by'] = $this->auth->user_name();
			$header['approved_on'] = date("Y-m-d h:i:s");
			$exist_data = $this->db->get_where('payment_approve', ['id' => $Data['id'], 'tipe' => $Data['tipe']])->num_rows();

			if ($exist_data == '0') {
				$insert_payment_approve = $this->db->insert('payment_approve', $header);
				if (!$insert_payment_approve) {
					print_r($this->db->error()['message']);
					exit;
				}
			}
		}

		/* Details */
		if ($ArrDetail) {
			if ($Data['tipe'] == 'expense') {

				$this->db->insert_batch('payment_approve_details', $ArrDetail);
				// print_r($this->db->last_query());
				// exit;
				$this->db->update_batch('tr_expense', $updateExpense, 'id');
				$this->db->update_batch('tr_expense_detail', $updateDetail, 'id');

				// Update request_payment
				$no_doc = '';
				$get_no_doc = $this->db->select('no_doc')->get_where('tr_expense', ['id' => $Data['id']])->row_array();
				$no_doc = $get_no_doc['no_doc'];

				$countData 		= $this->db->get_where('tr_expense_detail', ['no_doc' => $Data['no_doc']])->num_rows();
				$actualPayment 	= $this->db->get_where('tr_expense_detail', ['no_doc' => $Data['no_doc'], 'status >=' => '1'])->num_rows();

				// $get_expense_detail = $this->db->get_where('tr_expense_detail', ['id' => $Data['id']])->row_array();

				// $data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_expense_detail['no_doc']])->row_array();

				// if ($countData > $actualPayment) {
				// 	$this->db->update('request_payment', ['status' => '1'], ['no_doc' => $get_expense_detail['no_doc']]);
				// } elseif (($countData == $actualPayment)) {

				// print_r($no_doc);
				// exit;
				$this->db->update('request_payment', ['status' => '2'], ['no_doc' => $no_doc]);
				// }

			}

			if ($Data['tipe'] == 'kasbon') {
				$this->db->insert_batch('payment_approve_details', $ArrDetail);
				$this->db->update_batch('tr_kasbon', $updateDetail, 'id');

				// Update request_payment
				$countData 		= $this->db->get_where('tr_kasbon', ['id' => $Data['id']])->num_rows();
				$actualPayment 	= $this->db->get_where('tr_kasbon', ['id' => $Data['id'], 'status >=' => '3'])->num_rows();

				$get_kasbon = $this->db->get_where('tr_kasbon', ['id' => $Data['id']])->row_array();

				$data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_kasbon['no_doc'], 'status' => 0])->row_array();

				if ($countData > $actualPayment) {
					$this->db->update('request_payment', ['status' => '1'], ['id' => $data_request_payment['id']]);
				} elseif (($countData == $actualPayment)) {
					$this->db->update('request_payment', ['status' => '2'], ['id' => $data_request_payment['id']]);
				}
			}

			if ($Data['tipe'] == 'transport') {
				$this->db->insert_batch('payment_approve_details', $ArrDetail);
				$this->db->update_batch('tr_transport', $updateDetail, 'id');

				// Update request_payment
				$countData 		= $this->db->get_where('tr_transport', ['id' => $Data['id']])->num_rows();
				$actualPayment 	= $this->db->get_where('tr_transport', ['id' => $Data['id'], 'status >=' => '2'])->num_rows();

				$get_transport = $this->db->get_where('tr_transport_req', ['id' => $Data['id']])->row_array();

				$data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_transport['no_doc']])->row_array();

				if ($countData > $actualPayment) {
					$this->db->update('request_payment', ['status' => '1'], ['id' => $data_request_payment['id']]);
				} elseif (($countData == $actualPayment)) {
					$this->db->update('request_payment', ['status' => '2'], ['id' => $data_request_payment['id']]);
				}
			}

			if ($Data['tipe'] == 'nonpo') {
				$this->db->insert_batch('payment_approve_details', $ArrDetail);
				$this->db->update_batch('tr_non_po_detail', $updateDetail, 'id');

				// Update request_payment
				$countData 		= $this->db->get_where('tr_non_po_detail', ['id' => $Data['id']])->num_rows();
				$actualPayment 	= $this->db->get_where('tr_non_po_detail', ['id' => $Data['id'], 'status >=' => '1'])->num_rows();

				$get_nonpo = $this->db->get_where('tr_non_po_detail', ['id' => $Data['id']])->row_array();

				$data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_nonpo['no_doc']])->row_array();

				if ($countData > $actualPayment) {
					$this->db->update('request_payment', ['status' => '1'], ['id' => $data_request_payment['id']]);
				} elseif (($countData == $actualPayment)) {
					$this->db->update('request_payment', ['status' => '2'], ['id' => $data_request_payment['id']]);
				}
			}

			if ($Data['tipe'] == 'periodik') {
				$this->db->insert_batch('payment_approve_details', $ArrDetail);
				$this->db->update_batch('tr_pengajuan_rutin_detail', $updateDetail, 'id');

				// Update request_payment
				$countData 		= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $Data['id']])->num_rows();
				$actualPayment 	= $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $Data['id'], 'status >=' => '1'])->num_rows();

				$get_nonpo = $this->db->get_where('tr_pengajuan_rutin_detail', ['id' => $Data['id']])->row_array();

				$data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_nonpo['no_doc']])->row_array();

				// if ($countData > $actualPayment) {
				// 	$this->db->update('request_payment', ['status' => '1'], ['id' => $data_request_payment['id']]);
				// } elseif (($countData == $actualPayment)) {
				// 	$this->db->update('request_payment', ['status' => '2'], ['id' => $data_request_payment['id']]);
				// }
				$update_request_payment = $this->db->update('request_payment', ['status' => '2'], ['no_doc' => $get_nonpo['no_doc'], 'ids' => $get_nonpo['id']]);
				// if(!$update_request_payment){
				// 	print_r($this->db->error()['message']);
				// 	exit;
				// }
			}

			if ($Data['tipe'] == 'direct_payment') {
				$this->db->insert_batch('payment_approve_details', $ArrDetail);
				$this->db->update_batch('tr_direct_payment', $updateDetail, 'id');

				// Update request_payment
				$get_kasbon = $this->db->get_where('tr_direct_payment', ['id' => $Data['id']])->row_array();

				$data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_kasbon['no_doc']])->row_array();

				$this->db->update('request_payment', ['status' => '2'], ['id' => $data_request_payment['id']]);
			}

			if ($Data['tipe'] == 'cash') {
				$this->db->insert_batch('payment_approve_details', $ArrDetail);
				$this->db->update_batch('tr_pr_non_po', $updateDetail, 'id');

				// Update request_payment
				$get_cash = $this->db->get_where('tr_pr_non_po', ['id' => $Data['id']])->row_array();

				$this->db->update('request_payment', ['status' => '2'], ['no_doc' => $get_cash['no_non_po'], 'tipe' => 'cash']);
			}
		}

		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = false;
		} else {
			$this->db->trans_commit();
			$result = true;
		}
		$param = array(
			'save' => $result
		);

		echo json_encode($param);
	}

	public function save_approval_checker()
	{
		$post = $this->input->post();

		$this->db->trans_begin();

		foreach ($post['item'] as $item) :
			if (isset($item['id'])) {
				if ($post['tipe'] == "periodik") {
					$this->db->update('request_payment', [
						'app_checker' => 1,
						'app_checker_by' => $this->auth->user_id(),
						'app_checker_date' => date('Y-m-d H:i:s')
					], [
						'no_doc' => $post['no_doc'],
						'ids' => $item['id']
					]);

					$this->db->update('tr_pengajuan_rutin_detail', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['no_doc'], 'id' => $item['id']]);
				} else {
					$this->db->update('request_payment', [
						'app_checker' => 1,
						'app_checker_by' => $this->auth->user_id(),
						'app_checker_date' => date('Y-m-d H:i:s')
					], [
						'no_doc' => $post['no_doc'],
						'app_checker' => null
					]);

					if ($post['tipe'] == "transport") {
						$this->db->update('tr_transport_req', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['no_doc']]);
						$this->db->update('tr_transport', ['req_payment' => 1], ['id' => $item['id']]);
					}
					if ($post['tipe'] == "expense") {
						$this->db->update('tr_expense', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['no_doc']]);
						$this->db->update('tr_expense_detail', ['req_payment' => 1], ['id' => $item['id']]);
					}
					if ($post['tipe'] == "kasbon") {
						$this->db->update('tr_kasbon', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['no_doc']]);
					}
				}
			}
		endforeach;

		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = false;
		} else {
			$this->db->trans_commit();
			$result = true;
		}
		$param = array(
			'save' => $result
		);

		echo json_encode($param);
	}

	public function list_payment()
	{
		$data_coa = $this->All_model->GetCoaCombo(5, 'a.no_perkiraan LIKE "%1101-02%" AND (a.kode_bank IS NOT NULL AND a.kode_bank <> "")');
		$results = $this->Request_payment_model->GetListDataPayment('status IS NOT NULL');
		$this->template->set('data_coa', $data_coa);
		$this->template->set('results', $results);
		$this->template->title('Payment');
		$this->template->render('list_payment');
	}

	public function save_payment()
	{
		$bank_coa		= $this->input->post("bank_coa");
		$keterangan		= $this->input->post("keterangan");
		$bank_nilai		= $this->input->post("bank_nilai");
		$bank_admin		= $this->input->post("bank_admin");
		$status			= $this->input->post("status");
		$no_doc			= $this->input->post("no_doc");
		$keperluan		= $this->input->post("keperluan");
		$tipe			= $this->input->post("tipe");
		$nama			= $this->input->post("nama");
		$ids			= $this->input->post("ids");
		$this->db->trans_begin();
		$jenis_jurnal = 'BUK030';
		$payment_date = date("Y-m-d");
		$det_Jurnaltes1 = array();
		$ix = 0;
		$config['upload_path'] = './uploads/expense/';
		$config['allowed_types'] = '*';
		$config['remove_spaces'] = TRUE;
		$config['encrypt_name'] = TRUE;



		if (!empty($status)) {
			foreach ($status as $keys => $val) {
				if ($bank_nilai[$keys] <> 0) {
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

					$ix++;
					$nomor_jurnal = $jenis_jurnal . date("ymd") . rand(1000, 9999) . $ix;
					$data =  array(
						'keterangan' => $keterangan[$keys],
						'bank_nilai' => $bank_nilai[$keys],
						'bank_admin' => $bank_admin[$keys],
						'bank_coa' => $bank_coa,
						'doc_file' => $filenames,
						'status' => 2,
						'pay_by' => $this->auth->user_name(),
						'pay_on' => date("Y-m-d h:i:s")
					);

					$this->All_model->dataUpdate('payment_approve', $data, array('id' => $val));

					if ($tipe[$keys] == 'transport') {
						$coa = '';
						$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='" . $tipe[$keys] . "'")->row();
						if (!empty($rec)) {
							$coa = $rec->no_perkiraan;
						}
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => $bank_nilai[$keys],
							'kredit' => 0,
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
						if ($bank_admin[$keys] > 0) {
							$coa = '';
							$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							if (!empty($rec)) {
								$coa = $rec->no_perkiraan;
							}
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $rec->no_perkiraan,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}
					if ($tipe[$keys] == 'kasbon') {
						$coa = '';
						$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='" . $tipe[$keys] . "'")->row();
						if (!empty($rec)) {
							$coa = $rec->no_perkiraan;
						}
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => $bank_nilai[$keys],
							'kredit' => 0,
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
						if ($bank_admin[$keys] > 0) {
							$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $rec->no_perkiraan,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}

					if ($tipe[$keys] == 'expense') {
						$rec = $this->db->query("select * from tr_expense_detail where no_doc='" . $no_doc[$keys] . "' and status = '1'")->result();
						// $rec = $this->db->get_where('payment_approve_details', ['payment_id' => $val])->result();
						$this->db->update('tr_expense_detail', ['status' => '2'], ['no_doc' => $no_doc[$keys], 'status' => '1']);
						foreach ($rec as $record) {
							$coa = $record->coa;
							if ($record->id_kasbon != '') {
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $record->coa,
									'keterangan' => $keterangan[$keys],
									'no_request' => $no_doc[$keys],
									'debet' => 0,
									'kredit' => $record->kasbon,
									'no_reff' =>  $no_doc[$keys],
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $nama[$keys]
								);
							} else {
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $record->coa,
									'keterangan' => $keterangan[$keys],
									'no_request' => $no_doc[$keys],
									'debet' => $record->expense,
									'kredit' => 0,
									'no_reff' =>  $no_doc[$keys],
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $nama[$keys]
								);
							}
						}
						// Expense petty cash: Biaya D / Petty Cash K, lalu Petty Cash D / Bank K
						$exp_pc = $this->db->select('pettycash')->get_where('tr_expense', ['no_doc' => $no_doc[$keys]])->row();
						if (!empty($exp_pc) && $exp_pc->pettycash !== null && $exp_pc->pettycash !== '') {
							$master_pc = $this->db->get_where('ms_petty_cash', ['id' => $exp_pc->pettycash])->row();
							if (empty($master_pc)) {
								$master_pc = $this->db->get_where('ms_petty_cash', ['nama' => $exp_pc->pettycash])->row();
							}
							$nama_pc = (!empty($master_pc->nama)) ? $master_pc->nama : $exp_pc->pettycash;

							if (empty($master_pc) || empty($master_pc->coa_pettycash)) {
								$this->db->trans_rollback();
								echo json_encode([
									'hasil' => 0,
									'pesan' => 'COA Petty Cash untuk "' . $nama_pc . '" belum diisi di master Petty Cash (dokumen ' . $no_doc[$keys] . ').'
								]);
								return;
							}

							$biaya_pc = 0;
							foreach ($rec as $record) {
								$biaya_pc += ($record->id_kasbon != '') ? -1 * $record->kasbon : $record->expense;
							}

							if ($biaya_pc > 0) {
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $master_pc->coa_pettycash,
									'keterangan' => 'Pemakaian Petty Cash ' . $nama_pc . ' - ' . $no_doc[$keys],
									'no_request' => $no_doc[$keys],
									'debet' => 0,
									'kredit' => $biaya_pc,
									'no_reff' =>  $no_doc[$keys],
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $nama[$keys]
								);
							}
							if ($bank_nilai[$keys] > 0) {
								$det_Jurnaltes1[] = array(
									'nomor' => $nomor_jurnal,
									'tanggal' => $payment_date,
									'tipe' => 'BUK',
									'no_perkiraan' => $master_pc->coa_pettycash,
									'keterangan' => 'Pengisian Petty Cash ' . $nama_pc . ' - ' . $no_doc[$keys],
									'no_request' => $no_doc[$keys],
									'debet' => $bank_nilai[$keys],
									'kredit' => 0,
									'no_reff' =>  $no_doc[$keys],
									'jenis_jurnal' => $jenis_jurnal,
									'nocust' => $nama[$keys]
								);
							}
						}
						if ($bank_admin[$keys] > 0) {
							$coa = '';
							$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							if (!empty($rec)) {
								$coa = $rec->no_perkiraan;
							}
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $coa,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}

					if ($tipe[$keys] == 'nonpo') {
						$coa = '';
						$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='" . $tipe[$keys] . "'")->row();
						if (!empty($rec)) {
							$coa = $rec->no_perkiraan;
						}
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => $bank_nilai[$keys],
							'kredit' => 0,
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
						if ($bank_admin[$keys] > 0) {
							$coa = '';
							$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							if (!empty($rec)) {
								$coa = $rec->no_perkiraan;
							}
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $coa,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}

					if ($tipe[$keys] == 'periodik') {
						$coa = '';
						$rec = $this->db->query("select coa from tr_pengajuan_rutin_detail where id='" . $ids[$keys] . "' and no_doc='" . $no_doc[$keys] . "'")->row();
						if (!empty($rec)) {
							$coa = $rec->coa;
						}
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $rec->coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => $bank_nilai[$keys],
							'kredit' => 0,
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
						if ($bank_admin[$keys] > 0) {
							$coa = '';
							$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
							if (!empty($rec)) {
								$coa = $rec->no_perkiraan;
							}
							$det_Jurnaltes1[] = array(
								'nomor' => $nomor_jurnal,
								'tanggal' => $payment_date,
								'tipe' => 'BUK',
								'no_perkiraan' => $coa,
								'keterangan' => $keterangan[$keys],
								'no_request' => $no_doc[$keys],
								'debet' =>  $bank_admin[$keys],
								'kredit' => 0,
								'no_reff' =>  $no_doc[$keys],
								'jenis_jurnal' => $jenis_jurnal,
								'nocust' => $nama[$keys]
							);
						}
					}


					//bank coa
					$det_Jurnaltes1[] = array(
						'nomor' => $nomor_jurnal,
						'tanggal' => $payment_date,
						'tipe' => 'BUK',
						'no_perkiraan' => $bank_coa,
						'keterangan' => $keterangan[$keys],
						'no_request' => $no_doc[$keys],
						'debet' => ($bank_nilai[$keys] < 0 ? ($bank_nilai[$keys] * -1) : 0),
						'kredit' => ($bank_nilai[$keys] >= 0 ? $bank_nilai[$keys] : 0),
						'no_reff' =>  $no_doc[$keys],
						'jenis_jurnal' => $jenis_jurnal,
						'nocust' => $nama[$keys]
					);
					if ($bank_admin[$keys] > 0) {
						$rec = $this->db->query("select * from " . DBACC . ".master_oto_jurnal_detail where kode_master_jurnal='" . $jenis_jurnal . "' and menu='admin'")->row();
						$det_Jurnaltes1[] = array(
							'nomor' => $nomor_jurnal,
							'tanggal' => $payment_date,
							'tipe' => 'BUK',
							'no_perkiraan' => $bank_coa,
							'keterangan' => $keterangan[$keys],
							'no_request' => $no_doc[$keys],
							'debet' => 0,
							'kredit' => $bank_admin[$keys],
							'no_reff' =>  $no_doc[$keys],
							'jenis_jurnal' => $jenis_jurnal,
							'nocust' => $nama[$keys]
						);
					}
				}
			}

			// print_r($det_Jurnaltes1);
			$this->db->insert_batch('jurnal', $det_Jurnaltes1);
		}

		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = 0;
		} else {
			$this->db->trans_commit();
			$result = 1;
		}
		$param = array(
			'hasil' => $result
		);
		echo json_encode($param);
	}

	public function payment_jurnal_list()
	{
		$tgl_from = $this->input->get('tgl_from') ? $this->input->get('tgl_from') : '';
		$tgl_to = $this->input->get('tgl_to') ? $this->input->get('tgl_to') : '';

		$results = $this->Request_payment_model->GetListDataJurnal($tgl_from, $tgl_to);

		$this->template->set('results', $results);
		$this->template->set('tgl_from', $tgl_from);
		$this->template->set('tgl_to', $tgl_to);
		$this->template->title('Payment Jurnal');
		$this->template->render('list_jurnal');
	}

	public function excel_jurnal_list()
	{
		$tgl_from = $this->input->get('tgl_from') ? $this->input->get('tgl_from') : '';
		$tgl_to = $this->input->get('tgl_to') ? $this->input->get('tgl_to') : '';

		$results = $this->Request_payment_model->GetListDataJurnal($tgl_from, $tgl_to);

		$data = array(
			'results' => $results,
			'tgl_from' => $tgl_from,
			'tgl_to' => $tgl_to
		);
		$this->load->view('excel_jurnal_list', $data);
	}
	public function view_jurnal($id)
	{
		$data = $this->db->query("select * from tr_jurnal where no_transaksi='" . $id . "' order by no_jurnal")->result();
		$data_coa = $this->All_model->GetCoaCombo();
		$no_transaksi = $id;
		// $results = $this->Request_payment_model->GetListDataPayment('status=1');
		$this->template->set('data', $data);
		$this->template->set('datacoa', $data_coa);
		$this->template->set('no_transaksi', $no_transaksi);

		// $this->template->set('results', $results);
		$this->template->set('status', 'view');
		$this->template->title('Payment Jurnal');
		$this->template->render('form_jurnal');
	}
	public function edit_jurnal($id)
	{
		$data = $this->db->query("select * from tr_jurnal where no_transaksi='" . $id . "' order by no_jurnal")->result();
		$data_coa = $this->All_model->GetCoaCombo();
		$no_transaksi = $id;
		// $results = $this->Request_payment_model->GetListDataPayment('status=1');
		$this->template->set('data', $data);
		$this->template->set('datacoa', $data_coa);
		$this->template->set('no_transaksi', $no_transaksi);
		$this->template->set('status', 'edit');
		$this->template->title('Payment Jurnal');
		$this->template->render('form_jurnal');
	}
	public function jurnal_save()
	{
		// CATATAN: Posting jurnal (tr_jurnal + GL japh/jurnal + tr_kartu_hutang) kini
		// dibuat otomatis saat Save Payment (modul pembayaran_material). Method ini
		// berfungsi sebagai KOREKSI jurnal yang sudah ada -> tidak membuat nomor JV
		// baru dan tidak menaikkan counter nomor bukti, agar tidak terjadi double posting.
		$id 			= $this->input->post("id");
		$no_perkiraan 	= $this->input->post("no_perkiraan");
		$keterangan 	= $this->input->post("keterangan");
		$debit 			= $this->input->post("debit");
		$kredit 		= $this->input->post("kredit");
		$tanggal		= $this->input->post('tgl_jurnal');
		$tipe			= $this->input->post('tipe');

		$total			= 0;
		$no_transaksi 	= $this->input->post("no_transaksi");
		$tgl_jurnal  	= date('Y-m-d');

		// COA yang dianggap Hutang Dagang -> harus ikut tercatat di tr_kartu_hutang
		$coa_hutang_dagang = array('2101-01-01', '2101-01-02', '2101-01-04');

		// Ambil data supplier dari header pembayaran (tr_payment_paid) berdasarkan no_transaksi
		$header_payment = $this->db->get_where('tr_payment_paid', array('id' => $no_transaksi))->row();
		$id_supplier    = isset($header_payment->supplier) ? $header_payment->supplier : null;
		$nama_supplier  = isset($header_payment->nm_supplier) ? $header_payment->nm_supplier : null;

		// Ambil nomor JV GL yang SUDAH ADA untuk transaksi ini (dibuat saat Save Payment).
		$japh_existing = $this->db->get_where(DBACC . '.japh', array('no_reff' => $no_transaksi))->row();
		$is_koreksi    = !empty($japh_existing);
		$Nomor_JV      = $is_koreksi ? $japh_existing->nomor : $this->Jurnal_model->get_no_buk('101');

		$this->db->trans_begin();

		// Bersihkan jurnal GL & kartu hutang lama untuk transaksi ini, lalu tulis ulang
		// dari data form (idempotent -> aman untuk koreksi berulang, tanpa double).
		$this->db->delete(DBACC . '.jurnal', array('no_reff' => $no_transaksi));
		$this->db->delete('tr_kartu_hutang', array('no_reff' => $no_transaksi));

		for ($i = 0; $i < count($id); $i++) {
			$dataheader =  array(
				'sts' => "1",
				'coa' => $no_perkiraan[$i],
				'keterangan' => $keterangan[$i],
				'debit' => $debit[$i],
				'kredit' => $kredit[$i]
			);
			$total = ($total + $debit[$i]);

			$this->All_model->DataUpdate('tr_jurnal', $dataheader, array('id' => $id[$i]));

			$datadetail = array(
				'tipe'        	=> $tipe[$i],
				'nomor'       	=> $Nomor_JV,
				'tanggal'     	=> $tanggal[$i],
				'no_reff'     	=> $no_transaksi,
				'no_perkiraan'	=> $no_perkiraan[$i],
				'keterangan' 	=> $keterangan[$i],
				'debet' 		=> $debit[$i],
				'kredit' 		=> $kredit[$i],
				'created_on'	=> date('Y-m-d H:i:s'),
				'created_by'	=> $this->auth->user_id()
			);

			$this->db->insert(DBACC . '.jurnal', $datadetail);

			// Jika baris jurnal ini menggunakan COA Hutang Dagang, catat ke tr_kartu_hutang.
			// Pada pembayaran, hutang berkurang => nilai masuk sebagai debet.
			if (in_array($no_perkiraan[$i], $coa_hutang_dagang) && ((float)$debit[$i] > 0 || (float)$kredit[$i] > 0)) {
				$datahutang = array(
					'tipe'          => $tipe[$i],
					'nomor'         => $Nomor_JV,
					'tanggal'       => $tanggal[$i],
					'no_perkiraan'  => $no_perkiraan[$i],
					'keterangan'    => $keterangan[$i],
					'no_reff'       => $no_transaksi,
					'debet'         => (float)$debit[$i],
					'kredit'        => (float)$kredit[$i],
					'id_supplier'   => $id_supplier,
					'nama_supplier' => $nama_supplier,
					'no_request'    => $no_transaksi,
				);

				$this->db->insert('tr_kartu_hutang', $datahutang);
			}
		}

		if ($is_koreksi) {
			// Koreksi: cukup update header JV yang sudah ada (tanpa nomor baru / counter).
			$this->db->update(DBACC . '.japh', array(
				'tgl' => $tgl_jurnal,
				'jml' => $total,
			), array('no_reff' => $no_transaksi));
		} else {
			// Fallback (data lama belum terposting): buat header JV baru + naikkan counter.
			$keterangan = 'Payment ' . $no_transaksi;
			$dataJVhead = array(
				'nomor' 	    	=> $Nomor_JV,
				'tgl'	         	=> $tgl_jurnal,
				'jml'	            => $total,
				'kdcab'				=> '101',
				'jenis_reff'	    => 'BUK',
				'no_reff' 		    => $no_transaksi,
				'jenis_ap'			=> 'V',
				'note'				=> $keterangan,
				'user_id'			=> $this->auth->user_name(),
				'ho_valid'			=> '',
				'batal'			    => '0'
			);
			$this->db->insert(DBACC . '.japh', $dataJVhead);
			$Qry_Update_Cabang_acc	 = "UPDATE " . DBACC . ".pastibisa_tb_cabang SET nobuk=nobuk + 1 WHERE nocab='101'";
			$this->db->query($Qry_Update_Cabang_acc);
		}

		$this->db->trans_complete();
		if ($this->db->trans_status()) {
			$this->db->trans_commit();
			$result         = TRUE;
		} else {
			$this->db->trans_rollback();
			$result = FALSE;
		}
		$param = array(
			'save' => $result
		);
		echo json_encode($param);
	}

	public function list_return()
	{
		$this->template->page_icon('fa fa-reply');
		$this->template->title('Pengembalian Expense');
		$this->template->render('list_return');
	}

	public function get_data_list_return()
	{
		$this->Request_payment_model->get_data_list_return();
	}

	public function list_return_approval()
	{
		$this->db->select('a.*, b.nama as nama_bank');
		$this->db->from('tr_pengembalian_expense a');
		$this->db->join(DBACC . '.coa_master b', 'b.no_perkiraan = a.transfer_coa_bank', 'left');
		$this->db->where('(a.status IS NULL OR a.status = 0 OR a.status = 2)');
		$this->db->order_by('a.id', 'desc');
		$data_pengembalian_expense = $this->db->get()->result();

		$this->template->set('data_pengembalian', $data_pengembalian_expense);
		$this->template->page_icon('fa fa-check-square-o');
		$this->template->title('Approval Pengembalian Expense');
		$this->template->render('list_return_approval');
	}

	// Halaman review pengembalian expense (lihat data + informasi jurnal sebelum approve / reject)
	public function view_return_approval($id = '')
	{
		$this->db->select('a.*, b.nama as nama_bank');
		$this->db->from('tr_pengembalian_expense a');
		$this->db->join(DBACC . '.coa_master b', 'b.no_perkiraan = a.transfer_coa_bank', 'left');
		$this->db->where('a.id', $id);
		$return = $this->db->get()->row();
		if (empty($return)) {
			show_404();
		}

		$expense = $this->db->get_where('tr_expense', ['no_doc' => $return->no_doc])->row();
		$details = !empty($expense) ? $this->db->get_where('tr_expense_detail', ['no_doc' => $expense->no_doc])->result() : [];

		$total_kasbon = 0;
		$total_expense = 0;
		foreach ($details as $detail) {
			$total_kasbon += (float) $detail->kasbon;
			$total_expense += (float) $detail->expense;
		}
		$lebih = round($total_kasbon - $total_expense, 2);
		if ($lebih <= 0 && !empty($expense) && (float) $expense->lebih_bayar > 0) {
			$lebih = (float) $expense->lebih_bayar;
		}
		$lebih = max($lebih, 0);

		$nama_pelapor = '-';
		$dept_name = '-';
		if (!empty($expense)) {
			$user = $this->db->get_where('users', ['username' => $expense->nama])->row();
			$nama_pelapor = !empty($user) && !empty($user->nm_lengkap) ? $user->nm_lengkap : $expense->nama;
			$dept = $this->db->get_where('ms_department', ['id' => $expense->departement])->row();
			$dept_name = !empty($dept) ? strtoupper($dept->nama) : (string) $expense->departement;
		}

		// Informasi jurnal: hanya Expense Report kasbon (dokumen lama dan jalur petty cash tidak dijurnal)
		$this->load->library('expense_jurnal');
		$jurnal_lines = [];
		$jurnal_error = '';
		$jurnal_applicable = (empty($return->jalur_pettycash) && !empty($expense) && $this->expense_jurnal->is_report_expense($expense));
		if ($jurnal_applicable) {
			try {
				$jurnal_lines = $this->expense_jurnal->build_return_lines($expense, $return);
				foreach ($jurnal_lines as $key => $line) {
					$jurnal_lines[$key]['nama'] = $this->expense_jurnal->coa_name($line['coa'], ($line['coa'] === Expense_jurnal::COA_PIUTANG_LEBIH_KASBON) ? Expense_jurnal::NM_PIUTANG_LEBIH_KASBON : '');
				}
			} catch (Exception $e) {
				$jurnal_error = $e->getMessage();
			}
		}

		$this->template->set([
			'return' => $return,
			'expense' => $expense,
			'total_kasbon' => $total_kasbon,
			'total_expense' => $total_expense,
			'lebih' => $lebih,
			'nama_pelapor' => $nama_pelapor,
			'dept_name' => $dept_name,
			'jurnal_applicable' => $jurnal_applicable,
			'jurnal_lines' => $jurnal_lines,
			'jurnal_error' => $jurnal_error
		]);
		$this->template->page_icon('fa fa-check-square-o');
		$this->template->title('Review Pengembalian Expense');
		$this->template->render('detail_return_approval');
	}

	public function reject_approval()
	{
		$post = $this->input->post();

		$this->db->trans_begin();

		$get_req_payment = $this->db->get_where('request_payment', ['no_doc' => $post['no_doc']])->row_array();

		// Cash: dokumen dikembalikan ke daftar Request Payment (sts 1)
		if ($get_req_payment['tipe'] == 'cash') {
			$this->db->update('tr_pr_non_po', ['sts' => '1'], ['no_non_po' => $post['no_doc']]);
		}

		if ($post['tingkat_approval'] == '1') {
			if ($get_req_payment['tipe'] == 'transportasi') {
				$this->db->update('tr_transport_req', ['status' => 1, 'sts_reject' => 1, 'sts_reject_manage' => 0, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc']]);

				$this->db->update('tr_transport', ['req_payment' => 0], ['no_req' => $post['no_doc']]);
			}
			if ($get_req_payment['tipe'] == 'kasbon') {
				$this->db->update('tr_kasbon', ['status' => 1, 'sts_reject' => 1, 'sts_reject_manage' => 0, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc']]);
			}
			if ($get_req_payment['tipe'] == 'expense') {
				$this->db->update('tr_expense', ['status' => 1, 'sts_reject' => 1, 'sts_reject_manage' => 0, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc']]);

				$this->db->update('tr_expense_detail', ['req_payment' => 0], ['no_doc' => $post['no_doc']]);
			}
			if ($get_req_payment['tipe'] == 'periodik') {
				foreach ($post['item'] as $item) {
					$this->db->update('tr_pengajuan_rutin_detail', ['id_payment' => null, 'sts_reject' => 1, 'sts_reject_manage' => 0, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc'], 'id' => $item['id']]);
				}
			}
		} else {
			if ($get_req_payment['tipe'] == 'transportasi') {
				$this->db->update('tr_transport_req', ['status' => 1, 'sts_reject_manage' => 1, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc']]);

				$this->db->update('tr_transport', ['req_payment' => 0], ['no_req' => $post['no_doc']]);
			}
			if ($get_req_payment['tipe'] == 'kasbon') {
				$this->db->update('tr_kasbon', ['status' => 1, 'sts_reject_manage' => 1, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc']]);
			}
			if ($get_req_payment['tipe'] == 'expense') {
				$this->db->update('tr_expense', ['status' => 1, 'sts_reject_manage' => 1, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc']]);

				$this->db->update('tr_expense_detail', ['req_payment' => 0], ['no_doc' => $post['no_doc']]);
			}
			if ($get_req_payment['tipe'] == 'periodik') {
				foreach ($post['item'] as $item) {
					$this->db->update('tr_pengajuan_rutin_detail', ['id_payment' => null, 'sts_reject' => 1, 'reject_reason' => $post['reject_reason']], ['no_doc' => $post['no_doc'], 'id' => $item['id']]);
				}
			}
		}

		// $this->db->update('request_payment', ['status' => '9'], ['no_doc' => $post['no_doc']]);
		if ($post['tipe'] == "periodik") {
			foreach ($post['item'] as $item) {
				$this->db->delete('request_payment', ['no_doc' => $post['no_doc'], 'ids' => $item['id']]);
			}
		} else {
			$this->db->delete('request_payment', ['no_doc' => $post['no_doc']]);
		}

		if ($this->db->trans_status() == FALSE) {
			$this->db->trans_rollback();
			$valid = 0;
		} else {
			$this->db->trans_commit();
			$valid = 1;
		}

		echo json_encode([
			'save' => $valid
		]);
	}

	public function approve_pengembalian_expense()
	{
		$id = $this->input->post('id');

		$return = $this->db->get_where('tr_pengembalian_expense', ['id' => $id])->row();
		$was_approved = (!empty($return) && (string) $return->status === '1');

		$this->db->trans_begin();

		$this->db->update('tr_pengembalian_expense', ['status' => 1, 'app_by' => $this->auth->user_id(), 'app_date' => date('Y-m-d H:i:s')], ['id' => $id]);

		// Pengembalian lebih kasbon dari Expense Report kasbon: jurnal Dr Bank / Cr Piutang Kelebihan Kasbon.
		// Dokumen lama dan jalur petty cash tidak dijurnal di sini.
		$pesan = '';
		if (!empty($return) && !$was_approved && empty($return->jalur_pettycash)) {
			$this->load->library('expense_jurnal');
			$expense = $this->db->get_where('tr_expense', ['no_doc' => $return->no_doc])->row();
			if ($this->expense_jurnal->is_report_expense($expense)) {
				try {
					$kasbon = $this->db->get_where('tr_kasbon', ['no_doc' => $expense->id_kasbon])->row();
					$this->expense_jurnal->post_return($expense, $kasbon, $return);
				} catch (Exception $e) {
					$this->db->trans_rollback();
					echo json_encode([
						'status' => 0,
						'pesan' => $e->getMessage()
					]);
					return;
				}
			}
		}

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
			$valid = 0;
		} else {
			$this->db->trans_commit();
			$valid = 1;
		}

		echo json_encode([
			'status' => $valid,
			'pesan' => $pesan
		]);
	}

	public function reject_pengembalian_expense()
	{
		$id = $this->input->post('id');

		$this->db->trans_begin();

		$this->db->update('tr_pengembalian_expense', ['status' => 2, 'reject_by' => $this->auth->user_id(), 'reject_date' => date('Y-m-d H:i:s')], ['id' => $id]);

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

	public function search_payment_list()
	{
		$tgl_from = $this->input->post('tgl_from');
		$tgl_to = $this->input->post('tgl_to');
		$bank = $this->input->post('bank');

		$this->Request_payment_model->search_payment_list($tgl_from, $tgl_to, $bank);
	}

	public function search_req_payment()
	{
		$ENABLE_ADD     = has_permission('Request_Payment.Add');
		$ENABLE_MANAGE  = has_permission('Request_Payment.Manage');
		$ENABLE_DELETE  = has_permission('Request_Payment.Delete');
		$ENABLE_VIEW    = has_permission('Request_Payment.View');

		$from_date = $this->input->post('from_date');
		$to_date = $this->input->post('to_date');
		$vendor = $this->input->post('vendor');
		$actived_tab = $this->input->post('actived_tab');

		$nm_vendor = '';
		if ($vendor !== '') {
			$get_nm_vendor = $this->db->get_where('new_supplier', ['kode_supplier' => $vendor])->row();
			$nm_vendor = $get_nm_vendor->nama;
		}

		$data = $this->Request_payment_model->GetListDataRequest($actived_tab, $from_date, $to_date);

		$list_curr = $this->db->get('mata_uang')->result();

		$this->db->select('a.*');
		$this->db->from(DBACC . '.coa_master a');
		$this->db->where('a.no_perkiraan LIKE', '%1101%');
		$list_coa = $this->db->get()->result();

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$hasil = '';

		$numb = 1;
		foreach ($data as $record) {

			$sts = '<div class="badge bg-blue">Open</div>';
			if ($record->sts_reject == '1') {
				$sts = '<div class="badge bg-red">Rejected by Checker</div>';
			}
			if ($record->sts_reject_manage == '1') {
				$sts = '<div class="badge bg-red">Rejected by Management</div>';
			}

			$reject_reason = '';
			if ($record->sts_reject == '1' || $record->sts_reject_manage == '1') {
				$reject_reason = $record->reject_reason;
			}

			$no_invoice = (isset($list_no_invoice[$record->no_doc])) ? $list_no_invoice[$record->no_doc] : '';

			$tipe = $record->tipe;

			$currency = '';
			if ($record->tipe == 'expense') {
				$get_expense = $this->db->get_where('tr_expense', ['no_doc' => $record->no_doc])->row_array();
				if ($get_expense['exp_inv_po'] == '1') {
					$tipe = 'Pembayaran PO';

					$get_inv = $this->db->get_where('tr_invoice_po', ['id' => $record->no_doc])->row_array();
					$currency = $get_inv['curr'];
				}
			}

			$nm_supplier = '';

			$get_ros = $this->db->select('a.nm_supplier')->get_where('tr_ros a', ['a.id' => $record->no_doc])->row();
			if (!empty($get_ros)) {
				$nm_supplier = $get_ros->nm_supplier;
			}

			$get_invoice = $this->db->select('a.no_po')
				->from('tr_invoice_po a')
				->where('a.id', $record->no_doc)
				->get()
				->row();
			if ($nm_supplier == '' && !empty($get_invoice)) {
				$nm_supplier = [];
				$no_po = str_replace(', ', ',', $get_invoice->no_po);

				if (strpos($no_po, 'TR') !== false) {
					$get_supplier = $this->db->query("
						SELECT
							c.nama as nm_supplier
						FROM
							tr_incoming_check a 
							LEFT JOIN tr_purchase_order b ON b.no_po = a.no_ipp
							LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
						WHERE
							a.kode_trans IN ('" . str_replace(",", "','", $no_po) . "')
						GROUP BY c.nama
						
						UNION ALL

						SELECT
							c.nama as nm_supplier
						FROM
							warehouse_adjustment a
							LEFT JOIN tr_purchase_order b ON b.no_po = a.no_ipp
							LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
						WHERE
							a.kode_trans IN ('" . str_replace(",", "','", $no_po) . "')
						GROUP BY c.nama
					")->result();
					foreach ($get_supplier as $item_supplier) {
						$nm_supplier[] = $item_supplier->nm_supplier;
					}
				} else {
					$get_supplier = $this->db->query("
						SELECT
							b.nama as nm_supplier
						FROM
							tr_purchase_order a
							LEFT JOIN new_supplier b ON b.kode_supplier = a.id_suplier
						WHERE
							a.no_surat IN ('" . str_replace(",", "','", $no_po) . "') GROUP BY b.nama
						UNION ALL
						SELECT b.nama as nm_supplier FROM tr_purchase_order_non_product a LEFT JOIN new_supplier b ON b.kode_supplier = a.id_suplier
						WHERE a.no_po IN ('" . str_replace(",", "','", $no_po) . "')
						GROUP BY b.nama
					")->result();
					foreach ($get_supplier as $item_supplier) {
						$nm_supplier[] = $item_supplier->nm_supplier;
					}
				}
				$nm_supplier = implode(',', $nm_supplier);
			}

			if ($actived_tab == 'pembayaran_po') {
				if ($tipe == 'Pembayaran PO') {
					$valid = 1;
				} else {
					$valid = 0;
				}
			} else if ($actived_tab == 'expense') {
				if (strpos($record->no_doc, 'ER-') !== false) {
					$valid = 1;
				} else {
					$valid = 0;
				}
			} else {
				$valid = 1;
			}

			if ($vendor !== '') {
				if ($nm_supplier !== $nm_vendor) {
					$valid = 0;
				} else {
					$valid = 1;
				}
			}

			// expense dari kasbon: yang diajukan hanya selisih lebih expense (kurang_bayar)
			$nilai_pengajuan = ($record->tipe == 'expense' && !empty($record->id_kasbon) && $record->kurang_bayar > 0) ? $record->kurang_bayar : $record->jumlah;

			if ($valid == 1) {
				$hasil .= '<tr>';
				$hasil .= '<td class="exclass">';
				if ($ENABLE_MANAGE) {
					$hasil .= '<input type="hidden" name="no_doc_' . $numb . '" id="no_doc_' . $numb . '" value="' . $record->no_doc . '">';
					$hasil .= '<input type="hidden" name="nama_' . $numb . '" id="nama_' . $numb . '" value="' . $record->nama . '">';
					$hasil .= '<input type="hidden" name="tgl_doc_' . $numb . '" id="tgl_doc_' . $numb . '" value="' . $record->tgl_doc . '">';
					$hasil .= '<input type="hidden" name="keperluan_' . $numb . '" id="keperluan_' . $numb . '" value="' . $record->keperluan . '">';
					$hasil .= '<input type="hidden" name="tipe_' . $numb . '" id="tipe_' . $numb . '" value="' . $record->tipe . '">';
					$hasil .= '<input type="hidden" name="jumlah_' . $numb . '" id="jumlah_' . $numb . '" value="' . $nilai_pengajuan . '">';
					$hasil .= '<input type="hidden" name="bank_id_' . $numb . '" id="bank_id_' . $numb . '" value="' . $record->bank_id . '">';
					$hasil .= '<input type="hidden" name="accnumber_' . $numb . '" id="accnumber_' . $numb . '" value="' . $record->accnumber . '">';
					$hasil .= '<input type="hidden" name="accname_' . $numb . '" id="accname_' . $numb . '" value="' . $record->accname . '">';
					$hasil .= '<input type="hidden" name="ids_' . $numb . '" id="ids_' . $numb . '" value="' . $record->ids . '">';
					$hasil .= '<input type="checkbox" name="status[]" id="status_' . $numb . '" value="' . $numb . '" class="dtlloop" onclick="cektotal()">';
				}
				if ($record->tipe == 'kasbon') {
					$hasil .= '<a href="' . base_url("expense/kasbon_view/" . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'transportasi') {
					$hasil .= '<a href="' . base_url('expense/transport_req_view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'expense') {
					$get_expense = $this->db->get_where('tr_expense', ['id' => $record->ids])->row_array();
					if ($get_expense['exp_pib'] == '1') {
						$hasil .= '<a href="' . base_url('ros/view/' . $record->no_doc) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
					} else if ($get_expense['exp_inv_po'] == '1') {
						$hasil .= '';
					} else {
						$hasil .= '<a href="' . base_url('expense/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
					}
				}
				if ($record->tipe == 'nonpo') {
					$hasil .= '<a href="' . base_url('purchase_order/non_po/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'periodiks') {
					$hasil .= '<a href="' . base_url('pembayaran_rutin/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				$hasil .= '</td>';
				$hasil .= '<td class="">' . $numb . '</td>';
				if ($actived_tab == 'pembayaran_po') {
					$hasil .= '<td>' . $no_invoice . '</td>';
				} else {
					$hasil .= '<td>' . $record->no_doc . '</td>';
				}
				$hasil .= '<td>' . $nm_supplier . '</td>';
				$hasil .= '<td>' . $record->tgl_doc . '</td>';
				$hasil .= '<td>' . $record->keperluan . '</td>';
				$hasil .= '<td>';
				$hasil .= '<select name="currency_' . $numb . '" id="" class="form-control form-control-sm select2">';
				$hasil .= '<option value="">- Currency -</option>';
				foreach ($list_curr as $item_curr) {
					$hasil .= '<option value="' . $item_curr->kode . '">' . $item_curr->kode . '</option>';
				}
				$hasil .= '</select>';
				$hasil .= '</td>';
				$hasil .= '<td>' . number_format($nilai_pengajuan) . '</td>';
				$hasil .= '<td>' . $sts . '</td>';
				$hasil .= '<td>';
				$hasil .= '
				<table class="w-100" border="0" style="border: 0 !important;">
					<tr>
						<td>Nilai Pengajuan</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="" id="" class="form-control form-control-sm text-right nilai_pengajuan_' . $numb . '" value="' . number_format($nilai_pengajuan) . '" readonly>
						</td>
					</tr>
					<tr>
						<td>
							<select name="tipe_pph_' . $numb . '" id="" class="form-control form-control-sm select_pph_' . $numb . '">
								<option value="">- Select PPh -</option>
								<option value="1">PPh 21</option>
							</select>
						</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="nilai_pph_' . $numb . '" id="" class="form-control form-control-sm text-right divide nilai_pph_' . $numb . '">
						</td>
					</tr>
					<tr>
						<td>Admin Charge</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="admin_charge_' . $numb . '" id="" class="form-control form-control-sm text-right admin_charge_' . $numb . ' divide" onchange="hitung_net_payment(' . $numb . ')">
						</td>
					</tr>
					<tr>
						<td>Net Payment</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="" id="" class="form-control form-control-sm text-right net_payment_' . $numb . '" onchange="hitung_net_payment(' . $numb . ')" readonly>
						</td>
					</tr>
				
					<tr>
						<td>Bank Pengirim</td>
						<td>:</td>
						<td>
							<select name="bank_' . $numb . '" id="" class="form-control form-control-sm select2">
								<option value="">- Bank -</option>
							';

				foreach ($list_coa as $item_coa) {
					$hasil .= '<option value="' . $item_coa->no_perkiraan . ' - ' . $item_coa->nama . '">' . $item_coa->no_perkiraan . ' - ' . $item_coa->nama . '</option>';
				}

				$hasil .= '
							</select>
						</td>
					</tr>
					<tr>
						<td>Tanggal Rencana Pembayaran</td>
						<td>:</td>
						<td>
							<input type="text" class="form-control tanggal" id="tanggal_' . $numb . '" name="tanggal_' . $numb . '" value="" placeholder="Tanggal">
						</td>
					</tr>
					<tr>
						<td>Upload Dokumen</td>
						<td>:</td>
						<td>
							<input type="file" name="upload_doc_' . $numb . '" id="" class="form-control form-control-sm">
						</td>
					</tr>
				</table>
				';
				$hasil .= '</td>';
				$hasil .= '</tr>';

				$numb++;
			}
		}

		echo json_encode([
			'hasil' => $hasil
		]);
	}

	public function change_tab()
	{
		$ENABLE_ADD     = has_permission('Request_Payment.Add');
		$ENABLE_MANAGE  = has_permission('Request_Payment.Manage');
		$ENABLE_DELETE  = has_permission('Request_Payment.Delete');
		$ENABLE_VIEW    = has_permission('Request_Payment.View');

		$tab = $this->input->post('tab');
		$data = $this->Request_payment_model->GetListDataRequest($tab);

		$list_curr = $this->db->get_where('mata_uang', ['deleted' => null])->result();
		$list_coa = $this->db->get_where(DBACC . '.coa_master', ['kode_bank <>' => null])->result();

		$list_no_invoice = [];
		$this->db->select('id, invoice_no');
		$this->db->from('tr_invoice_po');
		$get_invoice_no = $this->db->get()->result();
		foreach ($get_invoice_no as $item_no_invoice) {
			$list_no_invoice[$item_no_invoice->id] = $item_no_invoice->invoice_no;
		}

		$numb = 1;

		$hasil = '';
		foreach ($data as $record) {

			$sts = '<div class="badge bg-blue">Open</div>';
			if ($record->sts_reject == '1') {
				$sts = '<div class="badge bg-red">Rejected by Checker</div>';
			}
			if ($record->sts_reject_manage == '1') {
				$sts = '<div class="badge bg-red">Rejected by Management</div>';
			}

			$reject_reason = '';
			if ($record->sts_reject == '1' || $record->sts_reject_manage == '1') {
				$reject_reason = $record->reject_reason;
			}

			$no_invoice = (isset($list_no_invoice[$record->no_doc])) ? $list_no_invoice[$record->no_doc] : '';

			$tipe = $record->tipe;

			$currency = '';
			if ($record->tipe == 'expense') {
				$get_expense = $this->db->get_where('tr_expense', ['no_doc' => $record->no_doc])->row_array();
				if ($get_expense['exp_inv_po'] == '1') {
					$tipe = 'Pembayaran PO';

					$get_inv = $this->db->get_where('tr_invoice_po', ['id' => $record->no_doc])->row_array();
					$currency = $get_inv['curr'];
				}
			}

			$nm_supplier = '';

			$get_ros = $this->db->select('a.nm_supplier')->get_where('tr_ros a', ['a.id' => $record->no_doc])->row();
			if (!empty($get_ros)) {
				$nm_supplier = $get_ros->nm_supplier;
			}

			$get_invoice = $this->db->select('a.no_po')
				->from('tr_invoice_po a')
				->where('a.id', $record->no_doc)
				->get()
				->row();
			if ($nm_supplier == '' && !empty($get_invoice)) {
				$nm_supplier = [];
				$no_po = str_replace(', ', ',', $get_invoice->no_po);

				if (strpos($no_po, 'TR') !== false) {
					$get_supplier = $this->db->query("
						SELECT
							c.nama as nm_supplier
						FROM
							tr_incoming_check a 
							LEFT JOIN tr_purchase_order b ON b.no_po = a.no_ipp
							LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
						WHERE
							a.kode_trans IN ('" . str_replace(",", "','", $no_po) . "')
						GROUP BY c.nama
						
						UNION ALL

						SELECT
							c.nama as nm_supplier
						FROM
							warehouse_adjustment a
							LEFT JOIN tr_purchase_order b ON b.no_po = a.no_ipp
							LEFT JOIN new_supplier c ON c.kode_supplier = b.id_suplier
						WHERE
							a.kode_trans IN ('" . str_replace(",", "','", $no_po) . "')
						GROUP BY c.nama
					")->result();
					foreach ($get_supplier as $item_supplier) {
						$nm_supplier[] = $item_supplier->nm_supplier;
					}
				} else {
					$get_supplier = $this->db->query("
						SELECT
							b.nama as nm_supplier
						FROM
							tr_purchase_order a
							LEFT JOIN new_supplier b ON b.kode_supplier = a.id_suplier
						WHERE
							a.no_surat IN ('" . str_replace(",", "','", $no_po) . "') GROUP BY b.nama
						UNION ALL
						SELECT b.nama as nm_supplier FROM tr_purchase_order_non_product a LEFT JOIN new_supplier b ON b.kode_supplier = a.id_suplier
						WHERE a.no_po IN ('" . str_replace(",", "','", $no_po) . "')
						GROUP BY b.nama
					")->result();
					foreach ($get_supplier as $item_supplier) {
						$nm_supplier[] = $item_supplier->nm_supplier;
					}
				}
				$nm_supplier = implode(',', $nm_supplier);
			}

			if ($tab == 'pembayaran_po') {
				if ($tipe == 'Pembayaran PO') {
					$valid = 1;
				} else {
					$valid = 0;
				}
			} else if ($tab == 'expense') {
				if (strpos($record->no_doc, 'ER-') !== false || strpos($record->no_doc, 'ROS') !== false) {
					$valid = 1;
				} else {
					$valid = 0;
				}
			} else {
				$valid = 1;
			}

			if ($valid == 1) {
				$hasil .= '<tr>';
				$hasil .= '<td class="exclass">';
				if ($ENABLE_MANAGE) {
					$hasil .= '<input type="hidden" name="no_doc_' . $numb . '" id="no_doc_' . $numb . '" value="' . $record->no_doc . '">';
					$hasil .= '<input type="hidden" name="nama_' . $numb . '" id="nama_' . $numb . '" value="' . $record->nama . '">';
					$hasil .= '<input type="hidden" name="tgl_doc_' . $numb . '" id="tgl_doc_' . $numb . '" value="' . $record->tgl_doc . '">';
					$hasil .= '<input type="hidden" name="keperluan_' . $numb . '" id="keperluan_' . $numb . '" value="' . $record->keperluan . '">';
					$hasil .= '<input type="hidden" name="tipe_' . $numb . '" id="tipe_' . $numb . '" value="' . $record->tipe . '">';
					$hasil .= '<input type="hidden" name="jumlah_' . $numb . '" id="jumlah_' . $numb . '" value="' . (($record->tipe == 'expense' and $record->id_kasbon != null and $record->kurang_bayar > 0) ? $record->kurang_bayar : $record->jumlah) . '">';
					$hasil .= '<input type="hidden" name="bank_id_' . $numb . '" id="bank_id_' . $numb . '" value="' . $record->bank_id . '">';
					$hasil .= '<input type="hidden" name="accnumber_' . $numb . '" id="accnumber_' . $numb . '" value="' . $record->accnumber . '">';
					$hasil .= '<input type="hidden" name="accname_' . $numb . '" id="accname_' . $numb . '" value="' . $record->accname . '">';
					$hasil .= '<input type="hidden" name="ids_' . $numb . '" id="ids_' . $numb . '" value="' . $record->ids . '">';
					$hasil .= '<input type="checkbox" name="status[]" id="status_' . $numb . '" value="' . $numb . '" class="dtlloop" onclick="cektotal()">';
				}
				if ($record->tipe == 'kasbon') {
					$hasil .= '<a href="' . base_url("expense/kasbon_view/" . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'transportasi') {
					$hasil .= '<a href="' . base_url('expense/transport_req_view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'expense') {
					$get_expense = $this->db->get_where('tr_expense', ['id' => $record->ids])->row_array();
					if ($get_expense['exp_pib'] == '1') {
						$hasil .= '<a href="' . base_url('ros/view/' . $record->no_doc) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
					} else if ($get_expense['exp_inv_po'] == '1') {
						$hasil .= '';
					} else {
						$hasil .= '<a href="' . base_url('expense/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
					}
				}
				if ($record->tipe == 'nonpo') {
					$hasil .= '<a href="' . base_url('purchase_order/non_po/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}
				if ($record->tipe == 'periodiks') {
					$hasil .= '<a href="' . base_url('pembayaran_rutin/view/' . $record->ids) . '" target="_blank"><i class="fa fa-search pull-right"></i></a>';
				}

				$curr = '';
				$get_curr = $this->db->get_where('tr_invoice_po', ['id' => $record->no_doc])->row();
				if (!empty($get_curr)) {
					$curr = $get_curr->curr;
				}

				$hasil .= '</td>';
				$hasil .= '<td class="">' . $numb . '</td>';
				if ($tab == 'pembayaran_po') {
					$hasil .= '<td>' . $no_invoice . '</td>';
				} else {
					$hasil .= '<td>' . $record->no_doc . '</td>';
				}
				$hasil .= '<td>' . $nm_supplier . '</td>';
				$hasil .= '<td>' . $record->tgl_doc . '</td>';
				$hasil .= '<td>' . $record->keperluan . '</td>';
				$hasil .= '<td>';
				$hasil .= '<select name="currency_' . $numb . '" id="" class="form-control form-control-sm select2">';
				$hasil .= '<option value="IDR"> IDR </option>';
				foreach ($list_curr as $item_curr) {
					$selected = '';
					if ($item_curr->kode == $curr) {
						$selected = 'selected';
					}
					$hasil .= '<option value="' . $item_curr->kode . '" ' . $selected . '>' . $item_curr->kode . '</option>';
				}
				$hasil .= '</select>';
				$hasil .= '</td>';
				$hasil .= '<td>' . (($record->tipe == 'expense' and $record->kurang_bayar > 0) ? number_format($record->kurang_bayar) : number_format($record->jumlah))  . '</td>';
				$hasil .= '<td>' . $sts . '</td>';
				$hasil .= '<td>';
				$hasil .= '
				<table class="w-100" border="0" style="border: 0px !important;">
					<tr>
						<td>Nilai Pengajuan</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="" id="" class="form-control form-control-sm text-right nilai_pengajuan_' . $numb . '" value="' . (($record->tipe == 'expense' and $record->kurang_bayar > 0) ? number_format($record->kurang_bayar) : number_format($record->jumlah)) . '" readonly>
						</td>
					</tr>
					<tr>
						<td>
							<select name="tipe_pph_' . $numb . '" id="" class="form-control form-control-sm select_pph_' . $numb . '">
								<option value="">- Select PPh -</option>
								<option value="1">PPh 21</option>
							</select>
						</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="nilai_pph_' . $numb . '" id="" class="form-control form-control-sm text-right divide nilai_pph_' . $numb . '">
						</td>
					</tr>
					<tr>
						<td>Admin Charge</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="admin_charge_' . $numb . '" id="" class="form-control form-control-sm text-right admin_charge_' . $numb . ' divide" onchange="hitung_net_payment(' . $numb . ')">
						</td>
					</tr>
					<tr>
						<td>Net Payment</td>
						<td class="text-center">:</td>
						<td>
							<input type="text" name="" id="" class="form-control form-control-sm text-right net_payment_' . $numb . '" onchange="hitung_net_payment(' . $numb . ')" readonly>
						</td>
					</tr>
				
					<tr>
						<td>Bank Pengirim</td>
						<td>:</td>
						<td>
							<select name="bank_' . $numb . '" id="" class="form-control form-control-sm select2">
								<option value="">- Bank -</option>
							';

				foreach ($list_coa as $item_coa) {
					$hasil .= '<option value="' . $item_coa->no_perkiraan . ' - ' . $item_coa->nama . '">' . $item_coa->no_perkiraan . ' - ' . $item_coa->nama . '</option>';
				}

				$hasil .= '
							</select>
						</td>
					</tr>
					<tr>
						<td>Tanggal Rencana Pembayaran</td>
						<td>:</td>
						<td>
							<input type="text" class="form-control tanggal" id="tanggal_' . $numb . '" name="tanggal_' . $numb . '" value="" placeholder="Tanggal">
						</td>
					</tr>
					<tr>
						<td>Upload Dokumen</td>
						<td>:</td>
						<td>
							<input type="file" name="upload_doc_' . $numb . '" id="" class="form-control form-control-sm">
						</td>
					</tr>
				</table>
				';
				$hasil .= '</td>';
				$hasil .= '</tr>';

				$numb++;
			}
		}

		echo $hasil;
	}

	public function excel_payment_list()
	{
		$tgl_from = urldecode((string)$this->uri->segment(3));
		$tgl_to   = urldecode((string)$this->uri->segment(4));

		// normalisasi default dari JS (all / undefined)
		if (in_array($tgl_from, ['all', 'undefined', 'null'], true)) {
			$tgl_from = '';
		}
		if (in_array($tgl_to, ['all', 'undefined', 'null'], true)) {
			$tgl_to = '';
		}

		// validasi sederhana format tanggal YYYY-MM-DD
		if ($tgl_from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_from)) {
			$tgl_from = '';
		}
		if ($tgl_to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_to)) {
			$tgl_to = '';
		}

		$this->Request_payment_model->excel_payment_list($tgl_from, $tgl_to);
	}

	public function view_receive_invoice()
	{
		$id_invoice = $this->input->post('id_invoice');

		$get_invoice = $this->db->get_where('tr_invoice_po', ['id' => $id_invoice])->row_array();
		if ($get_invoice['id_top'] !== null) {
			$get_top_invoice = $this->db->get_where('tr_top_po', ['id' => $get_invoice['id_top']])->row_array();

			$this->template->set('data_invoice', $get_invoice);
			$this->template->set('nilai_ppn', $get_invoice['nilai_ppn']);
			$this->template->set('nilai_disc', $get_invoice['nilai_disc']);
			$this->template->set('nilai_top', $get_top_invoice['nilai']);
			if ($get_top_invoice['group_top'] == '76') {
				$this->template->render('view');
			}
			if ($get_top_invoice['group_top'] == '77') {
				$this->template->render('view_pro');
			}
			if ($get_top_invoice['group_top'] == '78') {
				$this->template->render('view_ret');
			}
		} else {
			$id_po = str_replace(', ', ',', $get_invoice['no_po']);
			$no_incoming = explode(',', $id_po);

			$this->template->set('data_invoice', $get_invoice);
			$this->template->set('no_incoming', $no_incoming);
			$this->template->render('view_inc');
		}
	}

	public function save_approval_checker_consultant()
	{
		$post = $this->input->post();

		$this->db->trans_begin();

		$this->db->update('request_payment', [
			'app_checker' => 1,
			'app_checker_by' => $this->auth->user_id(),
			'app_checker_date' => date('Y-m-d H:i:s')
		], [
			'no_doc' => $post['id'],
			'app_checker' => null
		]);

		$check_kasbon = $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', array('id' => $post['id']))->num_rows();

		if ($check_kasbon > 0) {
			$tipe = 'kasbon';
		} else {
			$tipe = 'expense';
		}

		if ($tipe == "expense") {
			$this->db->update('tr_expense', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['id']]);
			$this->db->update('tr_expense_detail', ['req_payment' => 1], ['id' => $post['id']]);

			$this->db->update('request_payment', [
				'app_checker' => 1,
				'app_checker_by' => $this->auth->user_id(),
				'app_checker_date' => date('Y-m-d H:i:s')
			], [
				'no_doc' => $post['id_expense']
			]);
		}
		if ($tipe == "kasbon") {
			$get_kasbon = $this->db->get_where('tr_kasbon', array('no_doc' => $post['id_kasbon']))->row();

			$this->db->update(DBCNL . '.kons_tr_kasbon_project_header a', array('sts_reject' => null, 'sts_reject_manage' => null, 'reject_reason' => null), array('id' => $post['id']));

			$this->db->update('request_payment', [
				'app_checker' => 1,
				'app_checker_by' => $this->auth->user_id(),
				'app_checker_date' => date('Y-m-d H:i:s')
			], [
				'no_doc' => $post['id_kasbon']
			]);

			$this->db->update('tr_kasbon', ['sts_reject' => 0, 'sts_reject_manage' => 0], ['no_doc' => $post['id_kasbon']]);
			// if ($post['tipe'] == "kasbon") {
			// }
		}

		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = false;
		} else {
			$this->db->trans_commit();
			$result = true;
		}
		$param = array(
			'save' => $result
		);

		echo json_encode($param);
	}

	public function save_approval_consultant()
	{

		$id = $this->input->post('id');

		$header 	= $this->db->get_where('request_payment', ['no_doc' => $id])->row_array();
		// $Id 		= $this->_getIdPayment(str_replace('/', '-', $Data['date']));

		$no_coa_bank = explode(' - ', $header['bank_name']);
		$no_coa_bank = $no_coa_bank[0];

		$kode_bank = '';
		$get_kode_bank = $this->db->get_where(DBACC . '.coa_master', ['no_perkiraan' => $no_coa_bank])->row();
		if (count($get_kode_bank) > 0) {
			$kode_bank = $get_kode_bank->kode_bank;
		}

		$Id = $this->Approval_request_payment_model->generate_id_payment($kode_bank);

		$ArrDetail 			= [];

		$check_kasbon = $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', array('id' => $id))->num_rows();

		if ($check_kasbon > 0) {
			$tipe = 'kasbon';
		} else {
			$tipe = 'expense';
		}


		if ($tipe == 'expense') {
			$id_detail = $this->Approval_request_payment_model->generate_id_detail(1);
			$dtl = $this->db->get_where(DBCNL . '.kons_tr_expense_report_project_header', ['id' => $id])->row();

			$harga = $dtl->selisih;
			$total = $dtl->selisih;

			$ArrDetail[] 		= [
				'id' 			=> $id_detail,
				'payment_id' 	=> $Id,
				'no_doc' 		=> $dtl->id,
				'tgl_doc' 		=> date('Y-m-d', strtotime($dtl->created_date)),
				'deskripsi' 	=> $header['keperluan'],
				'qty' 			=> 1,
				'harga' 		=> $harga,
				'total' 		=> $total,
				'keterangan' 	=> $header['keperluan'],
				'doc_file' 		=> $header['link_doc'],
				'coa' 			=> '',
				'created_by' 	=> $this->auth->user_name(),
				'created_on' 	=> date("Y-m-d h:i:s"),
			];
			// $updateExpense[] = [
			// 	'id' 			=> $dtl->id,
			// 	'status' 		=> '1',
			// 	'modified_by' 	=> $this->auth->user_name(),
			// 	'modified_on' 	=> date("Y-m-d h:i:s"),
			// ];
			$Harga[] = ($dtl->selisih);
		}

		if ($tipe == 'kasbon') {
			$id_detail = $this->Approval_request_payment_model->generate_id_detail(1);
			$dtl = $this->db->get_where('tr_kasbon', array('no_doc_consultant' => $id));
			$get_request_payment = $this->db->get_where('request_payment', array('no_doc' => $dtl->id))->row();
			// $dtl 				= $this->db->get_where(DBCNL.'.kons_tr_kasbon_project_header', ['id' => $get_kasbon->id])->row();

			$ArrDetail[] 		= [
				'id' 			=> $id_detail,
				'payment_id' 	=> $Id,
				'no_doc' 		=> $dtl->no_doc,
				'tgl_doc' 		=> $dtl->tgl_doc,
				'deskripsi' 	=> $dtl->deskripsi_keperluan,
				'qty' 			=> '1',
				'total' 		=> $dtl->jumlah_kasbon,
				'harga' 		=> $dtl->jumlah_kasbon,
				'keterangan' 	=> $dtl->keperluan,
				'doc_file' 		=> $dtl->link_doc,
				'coa' 			=> '',
				'created_by' 	=> $this->auth->user_name(),
				'created_on' 	=> date("Y-m-d h:i:s"),
			];
			// $updateDetail[] = [
			// 	'id' 			=> $dtl->id,
			// 	'status' 		=> '3',
			// 	'modified_by' 	=> $this->auth->user_name(),
			// 	'modified_on' 	=> date("Y-m-d h:i:s"),
			// ];
			$Harga[] 		= $dtl->grand_total;
		}



		$header['jumlah'] 	= array_sum($Harga);
		$header['status'] 	= '1';

		$this->db->trans_begin();

		if (($header)) {
			$header['id'] = $Id;
			$header['approved_by'] = $this->auth->user_name();
			$header['approved_on'] = date("Y-m-d h:i:s");
			$exist_data = $this->db->get_where('payment_approve', ['id' => $id, 'tipe' => $tipe])->num_rows();
			if ($exist_data == '0') {
				$insert_payment_approve = $this->db->insert('payment_approve', $header);
				if (!$insert_payment_approve) {
					print_r($this->db->error()['message']);
					exit;
				}
				// print_r($this->db->last_query());
				// exit;
			}
		}

		/* Details */
		if ($ArrDetail) {

			// print_r($ArrDetail);
			// exit;

			if ($tipe == 'expense') {

				$this->db->insert_batch('payment_approve_details', $ArrDetail);
				$this->db->update('request_payment', ['status' => '2'], ['no_doc' => $dtl->id]);
				// }

			}


			if ($tipe == 'kasbon') {
				$this->db->insert_batch('payment_approve_details', $ArrDetail);
				// $this->db->update_batch('tr_kasbon', $updateDetail, 'id');

				// Update request_payment
				$countData 		= $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', ['id' => $id])->num_rows();
				$actualPayment 	= $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', ['id' => $id])->num_rows();

				$get_kasbon = $this->db->get_where(DBCNL . '.kons_tr_kasbon_project_header', ['id' => $id])->row_array();

				$data_request_payment = $this->db->select('id')->get_where('request_payment', ['no_doc' => $get_kasbon['id']])->row_array();

				if ($countData > $actualPayment) {
					$this->db->update('request_payment', ['status' => '1'], ['id' => $data_request_payment['id']]);
				} elseif (($countData == $actualPayment)) {
					$this->db->update('request_payment', ['status' => '2'], ['id' => $data_request_payment['id']]);
				}

				// print_r($countData.' - '.$actualPayment);
				// exit;
			}
		}

		if ($this->db->trans_status() === FALSE) {
			$this->db->trans_rollback();
			$result = false;
		} else {
			$this->db->trans_commit();
			$result = true;
		}
		$param = array(
			'save' => $result
		);

		echo json_encode($param);
	}

	public function get_data_req_payment()
	{
		$this->Request_payment_model->get_data_req_payment();
	}

	public function added_pilih_data()
	{
		$post = $this->input->post();

		$id = $post['id'];
		$kategori = $post['kategori'];
		$wdo = $post['wdo'];

		$this->db->trans_begin();
		if ($wdo == 1) {
			$arr_insert = [
				'no_doc' => $id,
				'tipe' => $kategori,
				'created_by' => $this->auth->user_name(),
				'created_date' => date('Y-m-d H:i:s')
			];
			$this->db->insert('tr_added_req_payment', $arr_insert);
		} else {
			$this->db->delete('tr_added_req_payment', ['no_doc' => $id]);
		}

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
		} else {
			$this->db->trans_commit();
		}
	}

	public function save_request_payment()
	{
		$post = $this->input->post();

		$this->db->trans_begin();

		$arr_insert = [];

		$get_added = $this->db->get('tr_added_req_payment')->result();

		if (!empty($get_added)) {
			foreach ($get_added as $item) {
				$key = preg_replace('/[^A-Za-z0-9_-]/', '_', $item->no_doc);
				$tanggal_pembayaran = $post['tanggal_pembayaran_' . $key] ?? null;
				$kategori           = $post['kategori_' . $key] ?? null;

				if ($item->tipe == 'Kasbon') {

					$this->db->select('a.created_by, a.tgl_doc, a.keperluan, a.jumlah_kasbon, a.bank_id, a.accnumber, a.accname, a.id');
					$this->db->from('tr_kasbon a');
					$this->db->where('a.no_doc', $item->no_doc);
					$get_kasbon = $this->db->get()->row();

					$arr_insert[] = [
						'no_doc' => $item->no_doc,
						'nama' => $get_kasbon->created_by,
						'tgl_doc' => $get_kasbon->tgl_doc,
						'keperluan' => $get_kasbon->keperluan,
						'tipe' => 'kasbon',
						'jumlah' => $get_kasbon->jumlah_kasbon,
						'status' => 0,
						'tanggal' => $tanggal_pembayaran,
						'created_by' => $this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id' => $get_kasbon->bank_id,
						'accnumber' => $get_kasbon->accnumber,
						'accname' => $get_kasbon->accname,
						'ids' => $get_kasbon->id,
						'currency' => 'IDR',
						'admin_bank' => 0,
						'total_pph' => 0
					];

					$this->db->update('tr_kasbon', ['status' => 2], ['no_doc' => $item->no_doc]);
				}

				if ($item->tipe == 'Expense') {
					$this->db->select('a.no_doc, a.tgl_doc, a.nama, a.bank_id, a.accnumber, a.accname, a.id, a.informasi, a.jumlah, a.id_kasbon, a.kurang_bayar');
					$this->db->from('tr_expense a');
					$this->db->where('a.no_doc', $item->no_doc);
					$get_expense = $this->db->get()->row();

					$jumlah_expense = ($get_expense->id_kasbon != null && $get_expense->kurang_bayar > 0) ? $get_expense->kurang_bayar : $get_expense->jumlah;

					$arr_insert[] = [
						'no_doc' => $item->no_doc,
						'nama' => $get_expense->nama,
						'tgl_doc' => $get_expense->tgl_doc,
						'keperluan' => $get_expense->informasi,
						'tipe' => 'expense',
						'jumlah' => $jumlah_expense,
						'status' => 0,
						'tanggal' => $tanggal_pembayaran,
						'created_by' => $this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id' => $get_expense->bank_id,
						'accnumber' => $get_expense->accnumber,
						'accname' => $get_expense->accname,
						'ids' => $get_expense->id,
						'currency' => 'IDR',
						'admin_bank' => 0,
						'total_pph' => 0
					];

					$this->db->update('tr_expense', ['status' => 2], ['no_doc' => $item->no_doc]);
				}

				if ($item->tipe == 'Transport') {
					$this->db->select('a.no_doc, a.tgl_doc, a.nama, a.jumlah_kasbon, a.keterangan, b.bank_id, b.accnumber, b.accname, b.id');
					$this->db->from('tr_transport a');
					$this->db->join('tr_transport_req b', 'b.no_doc = a.no_req', 'left');
					$this->db->where('a.no_req', $item->no_doc);
					$get_transport = $this->db->get()->row();

					$jumlah_transport = $this->db->select_sum('jumlah_kasbon')
						->where('no_req', $item->no_doc)
						->where('req_payment', 0)
						->get('tr_transport')
						->row();
					$jumlah_transport = (!empty($jumlah_transport->jumlah_kasbon)) ? $jumlah_transport->jumlah_kasbon : 0;

					$arr_insert[] = [
						'no_doc' => $item->no_doc,
						'nama' => $get_transport->nama,
						'tgl_doc' => $get_transport->tgl_doc,
						'keperluan' => $get_transport->keterangan,
						'tipe' => 'transport',
						'jumlah' => $jumlah_transport,
						'status' => 0,
						'tanggal' => $tanggal_pembayaran,
						'created_by' => $this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id' => $get_transport->bank_id,
						'accnumber' => $get_transport->accnumber,
						'accname' => $get_transport->accname,
						'ids' => $get_transport->id,
						'currency' => 'IDR',
						'admin_bank' => 0,
						'total_pph' => 0
					];

					$this->db->update('tr_transport_req', ['status' => 2], ['no_doc' => $item->no_doc]);
				}

				if ($item->tipe == 'Periodik') {
					// $item->no_doc di sini nomor item (PI-...) untuk pengajuan baru, atau nomor batch
					// untuk batch lama yang detailnya belum punya no_item -- keduanya dicocokkan sekaligus.
					$key_periodik = $this->db->escape($item->no_doc);
					$this->db->select('b.id, b.no_doc, b.nilai, b.keterangan, b.nama, b.bank_id, b.accnumber, b.accname, a.tanggal_doc, c.nm_lengkap');
					$this->db->from('tr_pengajuan_rutin_detail b');
					$this->db->join('tr_pengajuan_rutin a', 'a.no_doc = b.no_doc');
					$this->db->join('users c', 'c.id_user = a.created_by', 'left');
					$this->db->where('b.item_status', 1);
					$this->db->where('(b.id_payment = "0" OR b.id_payment IS NULL)', null, false);
					$this->db->where('(b.no_item = ' . $key_periodik . ' OR (b.no_item IS NULL AND b.no_doc = ' . $key_periodik . '))', null, false);
					$get_periodik = $this->db->get()->result();

					if (empty($get_periodik)) {
						$this->db->trans_rollback();

						echo json_encode([
							'status' => 0,
							'msg' => 'Dokumen periodik ' . $item->no_doc . ' tidak ditemukan atau sudah diajukan !'
						]);
						return;
					}

					foreach ($get_periodik as $dtl) {
						// Disisipkan satu per satu, bukan lewat $arr_insert, karena id_payment di detail
						// harus diisi dengan id baris request_payment yang baru saja dibuat.
						$this->db->insert('request_payment', [
							// no_doc tetap nomor batch: save_approval dan reject_approval mencocokkan
							// baris ini dengan (no_doc, ids).
							'no_doc' => $dtl->no_doc,
							'nama' => $dtl->nm_lengkap,
							'tgl_doc' => $dtl->tanggal_doc,
							'keperluan' => trim((string) $dtl->keterangan) !== '' ? $dtl->keterangan : $dtl->nama,
							'tipe' => 'periodik',
							'jumlah' => $dtl->nilai,
							'status' => 0,
							'tanggal' => $tanggal_pembayaran,
							'created_by' => $this->auth->user_name(),
							'created_on' => date('Y-m-d H:i:s'),
							'bank_id' => $dtl->bank_id,
							'accnumber' => $dtl->accnumber,
							'accname' => $dtl->accname,
							'ids' => $dtl->id,
							'currency' => 'IDR',
							'admin_bank' => 0,
							'total_pph' => 0
						]);

						$this->db->update('tr_pengajuan_rutin_detail', [
							'id_payment' => $this->db->insert_id(),
							'sts_reject' => 0,
							'sts_reject_manage' => 0
						], ['id' => $dtl->id]);
					}
				}

				if ($item->tipe == 'Cash') {
					$get_cash = $this->db->get_where('tr_pr_non_po', ['no_non_po' => $item->no_doc, 'sts' => '1'])->row();

					if (empty($get_cash)) {
						$this->db->trans_rollback();

						echo json_encode([
							'status' => 0,
							'msg' => 'Dokumen cash ' . $item->no_doc . ' tidak ditemukan atau sudah diajukan !'
						]);
						return;
					}

					$info_cash = $this->Request_payment_model->get_cash_info($get_cash->no_non_po);

					$arr_insert[] = [
						'no_doc' => $get_cash->no_non_po,
						'nama' => (!empty($info_cash->request_by)) ? $info_cash->request_by : $get_cash->nm_pic,
						'tgl_doc' => date('Y-m-d', strtotime($get_cash->created_date)),
						'keperluan' => (!empty($info_cash->keperluan)) ? $info_cash->keperluan : 'PR Cash - ' . $get_cash->no_pr,
						'tipe' => 'cash',
						'jumlah' => $get_cash->total_pr,
						'status' => 0,
						'tanggal' => $tanggal_pembayaran,
						'created_by' => $this->auth->user_name(),
						'created_on' => date('Y-m-d H:i:s'),
						'bank_id' => null,
						'accnumber' => null,
						'accname' => null,
						'ids' => $get_cash->id,
						'currency' => 'IDR',
						'admin_bank' => 0,
						'total_pph' => 0
					];

					$this->db->update('tr_pr_non_po', ['sts' => '2'], ['no_non_po' => $get_cash->no_non_po]);
				}
			}
		}

		if (!empty($arr_insert)) {
			$insert_req_payment = $this->db->insert_batch('request_payment', $arr_insert);
			if (!$insert_req_payment) {
				$this->db->trans_rollback();

				print_r($this->db->error($insert_req_payment));
				exit;
			} else {
				$this->db->from('tr_added_req_payment');
				$this->db->where('no_doc IS NOT NULL');
				$this->db->delete();
			}
		}

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();

			$valid = 0;
			$msg = 'Please try again later !';
		} else {
			$this->db->trans_commit();

			// $this->Request_payment_model->copy_to_payment();

			$valid = 1;
			$msg = 'Data has been processed !';
		}

		echo json_encode([
			'status' => $valid,
			'msg' => $msg
		]);
	}

	public function reset_choosed_req_payment()
	{
		$this->db->trans_begin();

		$this->db->from('tr_added_req_payment');
		$this->db->where('no_doc IS NOT NULL');
		$this->db->delete();

		if ($this->db->trans_status() === false) {
			$this->db->trans_rollback();
		} else {
			$this->db->trans_commit();
		}
	}

	public function copy_to_payment()
	{
		$this->Request_payment_model->copy_to_payment();
	}

	public function reject_req_payment()
	{
		$list_added_req_payment = $this->Request_payment_model->list_added_req_payment();

		$reject_reason = $this->input->post('reject_reason');

		$this->db->trans_begin();

		if (count($list_added_req_payment) > 0) {
			foreach ($list_added_req_payment as $item) {
				if ($item->tipe == 'Kasbon') {
					$data_reject = [
						'status' => '9',
						'st_reject' => $reject_reason
					];

					$update_reject_kasbon = $this->db->update('tr_kasbon', $data_reject, ['no_doc' => $item->no_doc]);
					if (!$update_reject_kasbon) {
						$this->db->trans_rollback();

						print_r($this->db->last_query());
						exit;
					}
				}

				if ($item->tipe == 'Transport') {
					$data_reject = [
						'status' => '9',
						'st_reject' => $reject_reason
					];

					$update_reject_transport = $this->db->update('tr_transport_req', $data_reject, ['no_doc' => $item->no_doc]);
					if (!$update_reject_transport) {
						$this->db->trans_rollback();

						print_r($this->db->last_query());
						exit;
					}
				}

				if ($item->tipe == 'Expense') {
					$data_reject = [
						'status' => '9',
						'st_reject' => $reject_reason
					];

					$update_reject_expense = $this->db->update('tr_expense', $data_reject, ['no_doc' => $item->no_doc]);
					if (!$update_reject_expense) {
						$this->db->trans_rollback();

						print_r($this->db->last_query());
						exit;
					}
				}

				if ($item->tipe == 'Periodik') {
					// Reject Finance sekarang per item, bukan per batch. Sebelumnya header
					// tr_pengajuan_rutin disetel status 9 + sts_reject sehingga SELURUH isi batch ikut
					// ditolak -- tidak benar lagi karena satu batch bisa Partially Approved.
					// item_status dibiarkan 1 (keputusan approver tidak dibatalkan oleh Finance), jadi
					// item kembali muncul di daftar Request Payment dan bisa diajukan ulang.
					$data_reject = [
						'id_payment' => null,
						'sts_reject' => '1',
						'sts_reject_manage' => 0,
						'reject_reason' => $reject_reason
					];

					$key_periodik = $this->db->escape($item->no_doc);
					$this->db->where('(no_item = ' . $key_periodik . ' OR (no_item IS NULL AND no_doc = ' . $key_periodik . '))', null, false);
					$update_reject_periodik = $this->db->update('tr_pengajuan_rutin_detail', $data_reject);
					if (!$update_reject_periodik) {
						$this->db->trans_rollback();

						print_r($this->db->last_query());
						exit;
					}
				}

				if ($this->db->trans_status() === false) {
					$this->db->trans_rollback();

					$valid = 0;
					$msg = 'Please try again later !';
				} else {
					$this->db->trans_commit();

					$valid = 1;
					$msg = 'Data has been rejected !';
				}

				$response = [
					'status' => $valid,
					'msg' => $msg
				];

				echo json_encode($response);
			}
		} else {
			$valid = 0;
			$msg = 'Belum ada data request payment yang dipilih !';

			$response = [
				'status' => $valid,
				'msg' => $msg
			];

			echo json_encode($response);
		}
	}

	public function download_excel_request_payment()
	{
		$list_all_request_payment = $this->Request_payment_model->list_all_request_payment();

		$data = [
			'list_all_request_payment' => $list_all_request_payment
		];

		$this->load->view('download_excel', $data);
	}
}
