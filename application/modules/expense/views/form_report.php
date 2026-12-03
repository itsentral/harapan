<?php
/*
 * Form Expense Report berdasarkan Kasbon (pertanggungjawaban per item).
 * Dipakai untuk: input baru (create_report), edit, view, dan approval.
 */
$stsview = isset($stsview) ? $stsview : '';
$readonly_mode = ($stsview == 'view' || $stsview == 'approval');
$detail_items = isset($detail_items) ? $detail_items : [];
$files_table_ok = isset($files_table_ok) ? $files_table_ok : true;
$option_coa = (isset($option_coa) && is_array($option_coa)) ? $option_coa : [];
$kasbon_mode = isset($kasbon_mode) ? $kasbon_mode : 'verifikasi';
$list_bank = (isset($list_bank) && is_array($list_bank)) ? $list_bank : [];
$transfer_bank = (isset($data->transfer_coa_bank) && $data->transfer_coa_bank !== null) ? (string) $data->transfer_coa_bank : '';

$datauser = $this->db->get_where('users', ['id_user' => $this->auth->user_id()])->row();
$employee = (!empty($datauser) && !empty($datauser->employee_id)) ? $this->db->get_where('employee', ['id' => $datauser->employee_id])->row() : null;

$app = '';
$bank_id = '';
$accnumber = '';
$accname = '';
if (!empty($employee)) {
	$bank_id = $employee->bank_id;
	$accnumber = $employee->accnumber;
	$accname = $employee->accname;
	if (!empty($employee->division_head)) {
		$data_head = $this->db->get_where('divisions_head', ['id' => $employee->division_head])->row();
		$app = !empty($data_head) ? $data_head->employee_id : '';
	}
}

$no_doc_kasbon = isset($data_kasbon->no_doc) ? $data_kasbon->no_doc : '';
$bank_id = (isset($data->bank_id) && $data->bank_id !== '') ? $data->bank_id : ((isset($data_kasbon->bank_id) && $data_kasbon->bank_id !== '') ? $data_kasbon->bank_id : $bank_id);
$accnumber = (isset($data->accnumber) && $data->accnumber !== '') ? $data->accnumber : ((isset($data_kasbon->accnumber) && $data_kasbon->accnumber !== '') ? $data_kasbon->accnumber : $accnumber);
$accname = (isset($data->accname) && $data->accname !== '') ? $data->accname : ((isset($data_kasbon->accname) && $data_kasbon->accname !== '') ? $data_kasbon->accname : $accname);

$total_kasbon = 0;
$total_expense = 0;
foreach ($detail_items as $item) {
	$total_kasbon += $item['total_kasbon'];
	$total_expense += round($item['qty'] * $item['harga'], 2);
}
$selisih = round($total_kasbon - $total_expense, 2);
$tipe_pengembalian = isset($data->tipe_pengembalian) ? (string) $data->tipe_pengembalian : '';
$bukti_pengembalian = (isset($data->bukti_pengembalian) && $data->bukti_pengembalian != '') ? explode(';', $data->bukti_pengembalian) : [];
?>
<style>
	.section-title {
		font-size: 15px;
		font-weight: 600;
		color: #337ab7;
		padding-bottom: 8px;
		margin-bottom: 15px;
		border-bottom: 2px solid #e7eaec;
	}

	/* Jarak antar baris informasi di section 1 */
	#frm_data .form-group {
		margin-bottom: 18px;
	}

	#frm_data .form-group .control-label {
		padding-top: 7px;
	}

	#frm_data .form-group .badge {
		display: inline-block;
		margin-top: 2px;
	}

	.table-report thead th {
		color: #fff;
		text-align: center;
		vertical-align: middle !important;
		font-size: 12px;
		border: 1px solid #367fa9;
	}

	.table-report tbody td {
		vertical-align: middle !important;
	}

	.summary-field {
		font-weight: bold;
		font-size: 14px;
		text-align: right;
	}

	.file-badge-item {
		background: #3c8dbc;
		font-size: 10px;
		font-weight: normal;
		text-align: left;
		padding: 3px 5px;
		display: inline-flex;
		align-items: center;
		justify-content: space-between;
	}

	.file-badge-item a {
		color: #fff;
		max-width: 105px;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
		display: inline-block;
	}
</style>

<form action="" id="frm_data" class="form-horizontal" enctype="multipart/form-data">
	<input type="hidden" id="id" name="id" value="<?= isset($data->id) ? $data->id : '' ?>">
	<input type="hidden" name="report_mode" value="1">
	<input type="hidden" id="no_doc_kasbon" name="no_doc_kasbon" value="<?= htmlspecialchars($no_doc_kasbon) ?>">
	<input type="hidden" id="approval" name="approval" value="<?= isset($data->approval) ? $data->approval : $app ?>">

	<div class="box box-primary">
		<div class="box-header with-border">
			<h3 class="box-title">
				<i class="fa fa-ticket"></i>
				<?= ($stsview == 'approval') ? 'Approval Pertanggungjawaban Kasbon (Expense Report)' : (($stsview == 'view') ? 'Detail Pertanggungjawaban Kasbon (Expense Report)' : 'Form Pertanggungjawaban Kasbon (Expense Report)') ?>
			</h3>
		</div>

		<div class="box-body" style="padding: 20px;">
			<?php if (!$files_table_ok && !$readonly_mode) : ?>
				<div class="alert alert-danger">
					<i class="fa fa-warning"></i> Tabel <b>tr_expense_detail_file</b> belum ada di database, jadi lampiran bon tidak dapat disimpan.
					Jalankan <b>sql/create_tr_expense_detail_file.sql</b> terlebih dahulu.
				</div>
			<?php endif; ?>

			<?php if (isset($data->st_reject) && $data->st_reject != '') : ?>
				<div class="alert alert-danger alert-dismissible">
					<h4><i class="icon fa fa-ban"></i> Alasan Penolakan:</h4>
					<?= htmlspecialchars($data->st_reject) ?>
				</div>
			<?php endif; ?>

			<!-- SECTION 1: INFORMASI -->
			<div class="section-title"><i class="fa fa-file-text-o"></i> 1. Informasi Expense Report</div>
			<div class="row">
				<div class="col-md-6">
					<div class="form-group">
						<label class="col-sm-4 control-label">No. Dokumen</label>
						<div class="col-sm-8">
							<input type="text" class="form-control" id="no_doc" name="no_doc" value="<?= isset($data->no_doc) ? $data->no_doc : '' ?>" placeholder="Automatic" readonly>
						</div>
					</div>
					<div class="form-group">
						<label class="col-sm-4 control-label">No. Kasbon</label>
						<div class="col-sm-8">
							<span class="badge bg-blue" style="font-size:13px; padding:6px 10px;"><i class="fa fa-ticket"></i> <?= htmlspecialchars($no_doc_kasbon) ?></span>
							<?php if (!empty($data_kasbon->keperluan)) : ?>
								<small class="text-muted" style="margin-left:6px;"><b>Keperluan:</b> <?= htmlspecialchars($data_kasbon->keperluan) ?></small>
							<?php endif; ?>
						</div>
					</div>
					<div class="form-group">
						<label class="col-sm-4 control-label">Tanggal <b class="text-red">*</b></label>
						<div class="col-sm-8">
							<div class="input-group">
								<span class="input-group-addon"><i class="fa fa-calendar"></i></span>
								<input type="text" class="form-control tanggal" id="tgl_doc" name="tgl_doc" value="<?= isset($data->tgl_doc) ? $data->tgl_doc : date('Y-m-d') ?>" required>
							</div>
						</div>
					</div>
					<div class="form-group">
						<label class="col-sm-4 control-label">Keterangan <b class="text-red">*</b></label>
						<div class="col-sm-8">
							<textarea class="form-control" id="informasi" name="informasi" rows="2" placeholder="Tuliskan keterangan laporan expense..." required><?= isset($data->informasi) ? htmlspecialchars($data->informasi) : '' ?></textarea>
						</div>
					</div>
				</div>
				<div class="col-md-6">
					<div class="form-group">
						<label class="col-sm-4 control-label">Bank Penerima</label>
						<div class="col-sm-8">
							<input type="text" class="form-control" id="bank_id" name="bank_id" value="<?= htmlspecialchars($bank_id) ?>" placeholder="Nama Bank">
						</div>
					</div>
					<div class="form-group">
						<label class="col-sm-4 control-label">No. Rekening</label>
						<div class="col-sm-8">
							<input type="text" class="form-control" id="accnumber" name="accnumber" value="<?= htmlspecialchars($accnumber) ?>" placeholder="Nomor Rekening">
						</div>
					</div>
					<div class="form-group">
						<label class="col-sm-4 control-label">Atas Nama</label>
						<div class="col-sm-8">
							<input type="text" class="form-control" id="accname" name="accname" value="<?= htmlspecialchars($accname) ?>" placeholder="Nama Pemilik Rekening">
						</div>
					</div>
				</div>
			</div>

			<!-- SECTION 2: RINCIAN KASBON VS REALISASI -->
			<div class="section-title" style="margin-top: 15px;"><i class="fa fa-balance-scale"></i> 2. Rincian Kasbon vs Realisasi Pengeluaran</div>
			<div class="table-responsive">
				<table class="table table-bordered table-report" width="100%">
					<thead>
						<tr>
							<th rowspan="2" width="30" style="background:#3c8dbc;">#</th>
							<th rowspan="2" width="200" style="background:#3c8dbc;">Akun COA</th>
							<th rowspan="2" width="190" style="background:#3c8dbc;">Barang / Jasa</th>
							<th rowspan="2" width="150" style="background:#3c8dbc;">Spesifikasi</th>
							<th rowspan="2" width="95" style="background:#3c8dbc;">Tanggal</th>
							<th colspan="3" style="background:#2e59d9;">Kasbon Awal</th>
							<th colspan="3" style="background:#00a65a;">Realisasi Expense Report</th>
							<th rowspan="2" width="170" style="background:#3c8dbc;">Bon / Bukti</th>
						</tr>
						<tr>
							<th width="55" style="background:#4e73df;">Qty</th>
							<th width="100" style="background:#4e73df;">Harga</th>
							<th width="110" style="background:#4e73df;">Total</th>
							<th width="55" style="background:#28a745;">Qty</th>
							<th width="100" style="background:#28a745;">Harga</th>
							<th width="110" style="background:#28a745;">Total</th>
						</tr>
					</thead>
					<tbody id="detail_report_body">
						<?php
						$idd = 1;
						foreach ($detail_items as $item) :
							$row_total_exp = round($item['qty'] * $item['harga'], 2);
						?>
							<tr id="tr1_<?= $idd ?>" class="delAll">
								<td class="text-center">
									<input type="hidden" name="ref_detail[]" value="<?= htmlspecialchars($item['ref']) ?>">
									<input type="hidden" name="detail_id[]" class="dtlloop" value="<?= $idd ?>">
									<?= $idd ?>
								</td>
								<td>
									<select name="coa[]" id="coa_<?= $idd ?>" class="form-control input-sm" style="width:100%;">
										<option value="">- Pilih COA -</option>
										<?php foreach ($option_coa as $coa_no => $coa_label) : ?>
											<option value="<?= htmlspecialchars($coa_no) ?>" <?= ((string) $item['coa'] === (string) $coa_no) ? 'selected' : '' ?>><?= htmlspecialchars($coa_label) ?></option>
										<?php endforeach; ?>
									</select>
								</td>
								<td>
									<textarea class="form-control input-sm" name="deskripsi[]" id="deskripsi_<?= $idd ?>" rows="2"><?= htmlspecialchars($item['deskripsi']) ?></textarea>
								</td>
								<td>
									<textarea class="form-control input-sm" name="keterangan[]" id="keterangan_<?= $idd ?>" rows="2"><?= htmlspecialchars($item['keterangan']) ?></textarea>
								</td>
								<td>
									<input type="text" class="form-control tanggal input-sm" name="tanggal[]" id="tanggal_<?= $idd ?>" value="<?= htmlspecialchars($item['tanggal']) ?>">
								</td>

								<!-- KASBON AWAL (READONLY) -->
								<td>
									<input type="text" class="form-control input-sm text-right" value="<?= $item['qty_kasbon'] + 0 ?>" readonly tabindex="-1" style="background:#eaf2fd;">
									<small class="text-muted"><?= htmlspecialchars($item['satuan']) ?></small>
								</td>
								<td><input type="text" class="form-control divide input-sm text-right" value="<?= $item['harga_kasbon'] ?>" readonly tabindex="-1" style="background:#eaf2fd;"></td>
								<td><input type="text" class="form-control divide subkasbon input-sm text-right" id="kasbon_<?= $idd ?>" value="<?= $item['total_kasbon'] ?>" readonly tabindex="-1" style="font-weight:bold; color:#2e59d9; background:#eaf2fd;"></td>

								<!-- REALISASI (EDITABLE) -->
								<td><input type="text" class="form-control divide input-sm text-right" name="qty[]" id="qty_<?= $idd ?>" value="<?= $item['qty'] + 0 ?>" onblur="hitung_row(<?= $idd ?>)"></td>
								<td><input type="text" class="form-control divide input-sm text-right" name="harga[]" id="harga_<?= $idd ?>" value="<?= $item['harga'] ?>" onblur="hitung_row(<?= $idd ?>)"></td>
								<td><input type="text" class="form-control divide subtotal input-sm text-right" name="expense[]" id="expense_<?= $idd ?>" value="<?= $row_total_exp ?>" readonly tabindex="-1" style="font-weight:bold; color:#00a65a; background:#e8fadf;"></td>

								<!-- BON / BUKTI -->
								<td class="text-center">
									<label class="btn btn-xs btn-primary stsview" style="cursor:pointer; margin-bottom:2px;" title="Pilih File Bon/Bukti">
										<i class="fa fa-folder-open"></i> Pilih File
										<input type="file" class="temp-detail-file-picker" data-row="<?= $idd ?>" style="display:none;" accept=".jpg,.jpeg,.png,.pdf" multiple>
									</label>
									<input type="file" name="doc_files_<?= $idd ?>[]" id="doc_files_<?= $idd ?>" multiple style="display:none;">
									<div id="new_files_list_<?= $idd ?>" style="display:flex; flex-direction:column; gap:3px; margin-top:3px;"></div>
									<?php if (!empty($item['files'])) : ?>
										<div class="existing-files-row" data-row="<?= $idd ?>" style="margin-top:4px; display:flex; flex-direction:column; gap:3px;">
											<?php foreach ($item['files'] as $file) :
												$is_pdf = (stripos($file->doc_file, '.pdf') !== false);
											?>
												<span class="badge file-badge-item">
													<a href="<?= base_url('uploads/expense/' . $file->doc_file) ?>" target="_blank" title="<?= htmlspecialchars($file->doc_file) ?>">
														<i class="fa <?= $is_pdf ? 'fa-file-pdf-o' : 'fa-file-image-o' ?>"></i> <?= htmlspecialchars($file->doc_file) ?>
													</a>
													<input type="hidden" name="existing_files_<?= $idd ?>[]" value="<?= (int) $file->id ?>">
													<?php if (!$readonly_mode) : ?>
														<button type="button" class="btn btn-xs btn-danger remove-existing-detail-file" style="padding:0 3px; font-size:9px; line-height:1; margin-left:4px;" title="Hapus file ini"><i class="fa fa-times"></i></button>
													<?php endif; ?>
												</span>
											<?php endforeach; ?>
										</div>
									<?php endif; ?>
								</td>
							</tr>
						<?php
							$idd++;
						endforeach; ?>
					</tbody>
					<tfoot>
						<tr style="background:#eaf2fd; font-weight:bold;">
							<td colspan="7" align="right" style="color:#2e59d9;"><i class="fa fa-ticket"></i> TOTAL PENGAJUAN KASBON</td>
							<td colspan="5"><input type="text" class="form-control divide input-sm summary-field" id="total_kasbon" value="<?= $total_kasbon ?>" readonly tabindex="-1" style="color:#2e59d9; background:#fff;"></td>
						</tr>
						<tr style="background:#e8fadf; font-weight:bold;">
							<td colspan="7" align="right" style="color:#00a65a;"><i class="fa fa-money"></i> TOTAL REALISASI EXPENSE REPORT</td>
							<td colspan="5"><input type="text" class="form-control divide input-sm summary-field" id="total_expense" value="<?= $total_expense ?>" readonly tabindex="-1" style="color:#00a65a; background:#fff;"></td>
						</tr>
						<tr id="lebih_kasbon_row" style="background:#e8fadf; font-weight:bold;<?= ($selisih > 0) ? '' : ' display:none;' ?>">
							<td colspan="7" align="right" style="color:#00a65a;"><i class="fa fa-reply"></i> LEBIH KASBON (PENGEMBALIAN KE KANTOR)</td>
							<td colspan="5"><input type="text" class="form-control divide input-sm summary-field" id="lebih_kasbon" value="<?= ($selisih > 0) ? $selisih : 0 ?>" readonly tabindex="-1" style="color:#00a65a; background:#fff;"></td>
						</tr>
						<tr id="lebih_expense_row" style="background:#fde8e8; font-weight:bold;<?= ($selisih < 0) ? '' : ' display:none;' ?>">
							<td colspan="7" align="right" style="color:#dd4b39;"><i class="fa fa-exclamation-circle"></i> LEBIH EXPENSE (REIMBURSE KE KARYAWAN)</td>
							<td colspan="5"><input type="text" class="form-control divide input-sm summary-field" id="lebih_expense" value="<?= ($selisih < 0) ? abs($selisih) : 0 ?>" readonly tabindex="-1" style="color:#dd4b39; background:#fff;"></td>
						</tr>
						<tr style="background:#f8fafc; font-weight:bold;">
							<td colspan="7" align="right">SELISIH KONTROL (KASBON - EXPENSE)</td>
							<td colspan="5"><input type="text" class="form-control divide input-sm summary-field" id="selisih" value="<?= abs($selisih) ?>" readonly tabindex="-1" style="background:#fff;"></td>
						</tr>
					</tfoot>
				</table>
			</div>

			<div class="row" style="margin-top: 15px;">
				<?php if ($kasbon_mode === 'langsung') : ?>
					<!-- MODE LANGSUNG: sisa kasbon / reimburse langsung dijurnal ke bank saat approve -->
					<div class="col-md-6" id="panel_bank_langsung" style="<?= ($selisih != 0) ? '' : 'display:none;' ?>">
						<div class="panel panel-info">
							<div class="panel-heading" style="font-weight: 600;"><i class="fa fa-university"></i> <span id="judul_bank_langsung"><?= ($selisih < 0) ? 'Rekening Pembayaran Reimburse' : 'Rekening Penerima Pengembalian Kasbon' ?></span></div>
							<div class="panel-body">
								<p id="info_bank_langsung">
									<?php if ($selisih < 0) : ?>
										Kelebihan pengeluaran dibayarkan ke karyawan dari rekening ini. Jurnal bank terbentuk saat approve.
									<?php else : ?>
										Kelebihan kasbon diterima di rekening ini. Jurnal bank terbentuk saat approve.
									<?php endif; ?>
								</p>
								<select name="transfer_coa_bank" id="transfer_coa_bank" class="form-control">
									<option value="">- Pilih Bank -</option>
									<?php foreach ($list_bank as $bank_no => $bank_label) : ?>
										<option value="<?= htmlspecialchars($bank_no) ?>" <?= ($transfer_bank === (string) $bank_no) ? 'selected' : '' ?>><?= htmlspecialchars($bank_label) ?></option>
									<?php endforeach; ?>
								</select>
							</div>
						</div>
					</div>
				<?php endif; ?>

				<?php if ($kasbon_mode !== 'langsung') : ?>
					<!-- PENGEMBALIAN (LEBIH KASBON) -->
					<div class="col-md-6" id="pengembalian" style="<?= ($selisih > 0) ? '' : 'display:none;' ?>">
						<div class="panel panel-info">
							<div class="panel-heading" style="font-weight: 600;"><i class="fa fa-reply"></i> Pengembalian Kelebihan Kasbon</div>
							<div class="panel-body">
								<p>Kelebihan kasbon sebesar <b class="text-green" id="info_nominal_pengembalian">Rp <?= number_format(max($selisih, 0)) ?></b> dikembalikan ke kantor melalui <b>Transfer Bank</b>.</p>
								<div class="alert alert-warning" style="margin-bottom: 0; padding: 10px 12px; font-size: 12px;">
									<i class="fa fa-info-circle"></i> Upload bukti transfer dilakukan <b>setelah laporan di-approve</b>, melalui menu <b>Pengembalian Expense</b>, lalu diverifikasi oleh Finance.
								</div>
								<?php
								// dokumen lama yang sudah punya bukti: tampilkan saja (tidak diubah)
								$bukti_lama = array_filter($bukti_pengembalian);
								if (!empty($bukti_lama)) : ?>
									<div style="margin-top: 10px;">
										<small class="text-muted">Bukti tersimpan sebelumnya:</small><br>
										<?php foreach ($bukti_lama as $path) : ?>
											<span class="badge file-badge-item" style="margin-top:5px;">
												<a href="<?= base_url($path) ?>" target="_blank"><i class="fa fa-file-o"></i> <?= htmlspecialchars(basename($path)) ?></a>
											</span>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
							</div>
						</div>
					</div>

				<?php endif; ?>

				<!-- KETERANGAN LEBIH EXPENSE -->
				<div class="col-md-6" id="section_kurang_bayar" style="<?= ($selisih < 0) ? '' : 'display:none;' ?>">
					<div class="panel panel-danger">
						<div class="panel-heading" style="font-weight: 600;"><i class="fa fa-exclamation-triangle"></i> Keterangan Lebih Expense (Reimburse Kantor)</div>
						<div class="panel-body">
							<textarea class="form-control" name="keterangan_kurang_bayar" id="keterangan_kurang_bayar" rows="3" placeholder="Alasan pengeluaran melebihi kasbon awal (opsional)..."><?= isset($data->keterangan_kurang_bayar) ? htmlspecialchars($data->keterangan_kurang_bayar) : '' ?></textarea>
						</div>
					</div>
				</div>
			</div>

<?php
// ===== Informasi Jurnal =====
// create/edit : pratinjau dinamis (JS) | approval/view belum diproses : pratinjau server | sudah diproses : jurnal terposting
$this->load->library('expense_jurnal');
$jr_static = (($stsview == 'view' || $stsview == 'approval') && isset($data));
$jr_error = '';
$jr_lines = [];
$jr_posted = false;
$jr_judul = 'terbentuk otomatis saat Approve';
if ($jr_static) {
if ((string) $data->status === '0') {
$jr_details = [];
foreach ($detail_items as $jr_item) {
$jr_details[] = ['id_kasbon' => $data->id_kasbon, 'kasbon' => $jr_item['total_kasbon'], 'expense' => 0, 'coa' => '', 'deskripsi' => ''];
$jr_details[] = ['id_kasbon' => '', 'kasbon' => 0, 'expense' => round($jr_item['qty'] * $jr_item['harga'], 2), 'coa' => $jr_item['coa'], 'deskripsi' => $jr_item['deskripsi']];
}
try {
$jr_built = $this->expense_jurnal->build_approval_lines($jr_details, isset($data_kasbon->coa) ? $data_kasbon->coa : '', $kasbon_mode, $transfer_bank, $data->no_doc, $data->id_kasbon);
$jr_lines = $jr_built['lines'];
} catch (Exception $e) {
$jr_error = $e->getMessage();
}
} else {
// dokumen sudah di-approve: tampilkan jurnal yang benar-benar terposting
$jr_posted = true;
$jr_judul = 'jurnal yang terposting saat Approve';
$jr_rows = $this->db->order_by('id', 'ASC')->get_where('tr_jurnal', ['no_transaksi' => $data->no_doc, 'jenis_transaksi' => 'Expense Report'])->result();
foreach ($jr_rows as $jr_row) {
$jr_lines[] = ['coa' => $jr_row->coa, 'nama' => $jr_row->nm_coa, 'debit' => (float) $jr_row->debit, 'kredit' => (float) $jr_row->kredit, 'keterangan' => $jr_row->keterangan];
}
}
}
$jr_total_debit = 0;
$jr_total_kredit = 0;
?>
<div class="section-title" style="margin-top: 20px;">
<i class="fa fa-book"></i> Informasi Jurnal
<small class="text-muted" style="font-weight: normal;">&nbsp;(<?= $jr_judul ?>)</small>
</div>
<?php if ($jr_error !== '') : ?>
<div class="alert alert-warning"><i class="fa fa-exclamation-triangle"></i> Jurnal belum dapat dibentuk: <?= htmlspecialchars($jr_error) ?></div>
<?php elseif ($jr_static && $jr_posted && empty($jr_lines)) : ?>
<div class="alert alert-info"><i class="fa fa-info-circle"></i> Tidak ditemukan jurnal Expense Report untuk dokumen ini.</div>
<?php else : ?>
<div class="table-responsive">
<table class="table table-bordered table-striped table-condensed" id="tbl_jurnal">
<thead>
<tr style="background:#3c8dbc; color:#fff;">
<th class="text-center" width="16%">No. COA</th>
<th class="text-center" width="24%">Nama COA</th>
<th class="text-center">Keterangan</th>
<th class="text-center" width="14%">Debit</th>
<th class="text-center" width="14%">Kredit</th>
</tr>
</thead>
<tbody id="jurnal_body">
<?php foreach ($jr_lines as $jr_line) :
$jr_total_debit += (float) $jr_line['debit'];
$jr_total_kredit += (float) $jr_line['kredit'];
$jr_nama = isset($jr_line['nama']) ? $jr_line['nama'] : $this->expense_jurnal->coa_name($jr_line['coa'], ($jr_line['coa'] == Expense_jurnal::COA_HUTANG_EXPENSE) ? Expense_jurnal::NM_HUTANG_EXPENSE : '');
?>
<tr>
<td class="text-center"><?= htmlspecialchars($jr_line['coa']) ?></td>
<td><?= htmlspecialchars($jr_nama) ?></td>
<td><?= htmlspecialchars($jr_line['keterangan']) ?></td>
<td class="text-right"><?= $jr_line['debit'] > 0 ? number_format($jr_line['debit'], 2) : '-' ?></td>
<td class="text-right"><?= $jr_line['kredit'] > 0 ? number_format($jr_line['kredit'], 2) : '-' ?></td>
</tr>
<?php endforeach; ?>
</tbody>
<tfoot>
<tr style="font-weight:bold; background:#f8fafc;">
<td colspan="3" class="text-right">Total</td>
<td class="text-right" id="jurnal_total_debit"><?= number_format($jr_total_debit, 2) ?></td>
<td class="text-right" id="jurnal_total_kredit"><?= number_format($jr_total_kredit, 2) ?></td>
</tr>
</tfoot>
</table>
</div>
<?php if ($jr_static && !$jr_posted && $selisih > 0 && $kasbon_mode !== 'langsung') : ?>
<p class="text-muted"><i class="fa fa-info-circle"></i> Sisa lebih kasbon dipindahkan ke Piutang Kelebihan Kasbon sampai dikembalikan lewat menu Pengembalian Expense (jurnal Dr Bank / Cr Piutang Kelebihan Kasbon dibuat saat pengembalian diverifikasi).</p>
<?php elseif ($jr_static && !$jr_posted && $selisih < 0 && $kasbon_mode !== 'langsung') : ?>
<p class="text-muted"><i class="fa fa-info-circle"></i> Lebih expense dicatat sebagai Hutang Expense dan dilunasi lewat Request Payment lalu Pembayaran.</p>
<?php endif; ?>
<?php if (!$jr_static) : ?>
<p class="text-muted" id="jurnal_note" style="margin-top:0;"><i class="fa fa-info-circle"></i> Pratinjau, berubah mengikuti isian di atas. Jurnal baru terbentuk saat dokumen di-approve.</p>
<?php endif; ?>
<?php endif; ?>
		</div>

		<div class="box-footer text-center" style="background-color: #f9f9f9; padding: 15px;">
			<?php
			if (isset($data) && $stsview == 'approval' && $data->status == 0) {
				echo '<button type="button" class="btn btn-success btn-sm" onclick="data_approve()" style="margin-right: 5px;"><i class="fa fa-check-square-o">&nbsp;</i> Approve</button>';
				echo '<button type="button" class="btn btn-danger btn-sm" onclick="data_reject()" style="margin-right: 5px;"><i class="fa fa-ban">&nbsp;</i> Reject</button>';
			}
			?>
			<button type="submit" name="save" class="btn btn-success btn-sm stsview" id="submit" style="margin-right: 5px;"><i class="fa fa-save">&nbsp;</i> Simpan Expense Report</button>
			<a class="btn btn-default btn-sm" onclick="window.location.reload();return false;"><i class="fa fa-reply">&nbsp;</i> Kembali / Batal</a>
		</div>
	</div>
</form>

<script src="<?= base_url('assets/js/number-divider.min.js') ?>"></script>
<script type="text/javascript">
	var url_save = siteurl + 'expense/save/';
	var url_approve = siteurl + 'expense/approve/';
	var stsview = '<?= $stsview ?>';

// ===== Informasi Jurnal (pratinjau saat create/edit) =====
var JR = {
mode: '<?= $kasbon_mode ?>',
noKasbon: <?= json_encode($no_doc_kasbon) ?>,
noDoc: <?= json_encode(isset($data->no_doc) ? $data->no_doc : '') ?>,
kasbonCoa: <?= json_encode(isset($data_kasbon->coa) ? (string) $data_kasbon->coa : '') ?>,
kasbonNama: <?= json_encode(isset($data_kasbon->coa) ? $this->expense_jurnal->coa_name($data_kasbon->coa, '') : '') ?>,
hutangCoa: <?= json_encode(Expense_jurnal::COA_HUTANG_EXPENSE) ?>,
hutangNama: <?= json_encode(Expense_jurnal::NM_HUTANG_EXPENSE) ?>,
		lebihCoa: <?= json_encode(Expense_jurnal::COA_PIUTANG_LEBIH_KASBON) ?>,
		lebihNama: <?= json_encode(Expense_jurnal::NM_PIUTANG_LEBIH_KASBON) ?>
};

function jr_fmt(n) {
return n > 0 ? Number(n).toLocaleString('id-ID', {
minimumFractionDigits: 2,
maximumFractionDigits: 2
}) : '-';
}

function render_jurnal() {
if (stsview == 'view' || stsview == 'approval' || !$('#jurnal_body').length) return;

var noDoc = JR.noDoc || '(No. dokumen otomatis)';
var totalKasbon = 0,
totalExpense = 0,
lines = [];

$('.delAll').each(function() {
var id = this.id.replace('tr1_', '');
totalKasbon += to_num($('#kasbon_' + id).val());
var exp = to_num($('#expense_' + id).val());
if (exp > 0) {
totalExpense += exp;
var sel = $('#coa_' + id);
var coa = sel.val() || '';
var nama = coa ? sel.find('option:selected').text() : '(COA belum dipilih)';
if (coa && nama.indexOf(coa + ' - ') === 0) nama = nama.substring(coa.length + 3);
var desk = $.trim($('#deskripsi_' + id).val());
lines.push({
coa: coa || '-',
nama: nama,
ket: 'Realisasi Kasbon ' + JR.noKasbon + ' - ' + noDoc + (desk ? ' - ' + desk : ''),
d: exp,
k: 0
});
}
});

totalKasbon = Math.round(totalKasbon * 100) / 100;
totalExpense = Math.round(totalExpense * 100) / 100;
var selisih = Math.round((totalKasbon - totalExpense) * 100) / 100;
var langsung = (JR.mode === 'langsung');

var bankCoa = $('#transfer_coa_bank').val() || '';
var bankNama = bankCoa ? $('#transfer_coa_bank option:selected').text() : '(rekening bank belum dipilih)';
if (bankCoa && bankNama.indexOf(bankCoa + ' - ') === 0) bankNama = bankNama.substring(bankCoa.length + 3);

// lebih kasbon (verifikasi): sisa dipindahkan ke Piutang Kelebihan Kasbon sampai dikembalikan
if (selisih > 0 && !langsung) {
lines.push({
coa: JR.lebihCoa,
nama: JR.lebihNama,
ket: 'Piutang Kelebihan Kasbon (Menunggu Pengembalian ke Rekening Perusahaan) ' + JR.noKasbon + ' - ' + noDoc,
d: selisih,
k: 0
});
}

var kreditPiutang = totalKasbon;
if (kreditPiutang > 0) {
lines.push({
coa: JR.kasbonCoa || '-',
nama: JR.kasbonNama || '(COA Piutang Kasbon belum diisi)',
ket: 'Pertanggungjawaban Kasbon ' + JR.noKasbon + ' - ' + noDoc,
d: 0,
k: kreditPiutang
});
}

if (selisih < 0) {
if (langsung) {
lines.push({
coa: bankCoa || '-',
nama: bankNama,
ket: 'Pembayaran Reimburse Lebih Expense ' + noDoc,
d: 0,
k: Math.abs(selisih)
});
} else {
lines.push({
coa: JR.hutangCoa,
nama: JR.hutangNama,
ket: 'Lebih Expense (Reimburse Kantor ke Karyawan) - ' + noDoc,
d: 0,
k: Math.abs(selisih)
});
}
} else if (selisih > 0 && langsung) {
lines.push({
coa: bankCoa || '-',
nama: bankNama,
ket: 'Penerimaan Pengembalian Kelebihan Kasbon ' + JR.noKasbon + ' - ' + noDoc,
d: selisih,
k: 0
});
}

var body = $('#jurnal_body').empty();
var td = 0,
tk = 0;
$.each(lines, function(i, ln) {
td += ln.d;
tk += ln.k;
var tr = $('<tr></tr>');
tr.append($('<td class="text-center"></td>').text(ln.coa));
tr.append($('<td></td>').text(ln.nama));
tr.append($('<td></td>').text(ln.ket));
tr.append($('<td class="text-right"></td>').text(jr_fmt(ln.d)));
tr.append($('<td class="text-right"></td>').text(jr_fmt(ln.k)));
body.append(tr);
});
if (!lines.length) {
body.append('<tr><td colspan="5" class="text-center text-muted">Belum ada realisasi expense.</td></tr>');
}
$('#jurnal_total_debit').text(jr_fmt(td) === '-' ? '0,00' : jr_fmt(td));
$('#jurnal_total_kredit').text(jr_fmt(tk) === '-' ? '0,00' : jr_fmt(tk));
}

$(document).on('change input', '#frm_data select[name="coa[]"], #frm_data textarea[name="deskripsi[]"], #transfer_coa_bank', render_jurnal);
$(function() {
render_jurnal();
});

	$('.divide').divide();

	$(function() {
		$(".tanggal").datepicker({
			todayHighlight: true,
			format: "yyyy-mm-dd",
			showInputs: true,
			autoclose: true
		});

		if (stsview == 'view' || stsview == 'approval') {
			$(".stsview").addClass("hidden");
			$("#frm_data input:not([type=hidden]), #frm_data textarea, #frm_data select").prop("disabled", true);
		}
	});

	function to_num(value) {
		return parseFloat(String(value || '').replace(/,/g, '')) || 0;
	}

	function hitung_row(id) {
		// qty & harga disimpan sebagai bilangan bulat
		var total = Math.round(to_num($("#qty_" + id).val())) * Math.round(to_num($("#harga_" + id).val()));
		$("#expense_" + id).val(total);
		hitung_totals();
	}

	function hitung_totals() {
		var total_kasbon = 0;
		$(".subkasbon").each(function() {
			total_kasbon += to_num($(this).val());
		});
		var total_expense = 0;
		$(".subtotal").each(function() {
			total_expense += to_num($(this).val());
		});

		var selisih = Math.round((total_kasbon - total_expense) * 100) / 100;
		$("#total_kasbon").val(total_kasbon);
		$("#total_expense").val(total_expense);
		$("#selisih").val(Math.abs(selisih));
		$("#lebih_kasbon").val(selisih > 0 ? selisih : 0);
		$("#lebih_expense").val(selisih < 0 ? Math.abs(selisih) : 0);

		$("#lebih_kasbon_row").toggle(selisih > 0);
		$("#pengembalian").toggle(selisih > 0);
		$("#lebih_expense_row").toggle(selisih < 0);
		$("#section_kurang_bayar").toggle(selisih < 0);
		$("#info_nominal_pengembalian").text("Rp " + Number(selisih > 0 ? selisih : 0).toLocaleString('id-ID'));

		// mode langsung: pilihan bank muncul bila ada selisih
		$("#panel_bank_langsung").toggle(selisih != 0);
		$("#judul_bank_langsung").text(selisih < 0 ? 'Rekening Pembayaran Reimburse' : 'Rekening Penerima Pengembalian Kasbon');
		$("#info_bank_langsung").text(selisih < 0 ?
			'Kelebihan pengeluaran dibayarkan ke karyawan dari rekening ini. Jurnal bank terbentuk saat approve.' :
			'Kelebihan kasbon diterima di rekening ini. Jurnal bank terbentuk saat approve.');

		render_jurnal();
		$(".divide").divide();
	}


	// ===== Lampiran bon per item: akumulasi file agar bisa tambah berkali-kali =====
	var dtDetailMap = {};

	$(document).on('change', '.temp-detail-file-picker', function() {
		var row = $(this).data('row');
		if (!dtDetailMap[row]) {
			dtDetailMap[row] = new DataTransfer();
		}
		var dt = dtDetailMap[row];
		for (var i = 0; i < this.files.length; i++) {
			var file = this.files[i];
			var exists = false;
			for (var j = 0; j < dt.items.length; j++) {
				var current = dt.items[j].getAsFile();
				if (current && current.name === file.name && current.size === file.size) {
					exists = true;
					break;
				}
			}
			if (!exists) {
				dt.items.add(file);
			}
		}
		document.getElementById('doc_files_' + row).files = dt.files;
		$(this).val('');
		render_detail_files(row);
	});

	function render_detail_files(row) {
		var container = $('#new_files_list_' + row);
		container.empty();
		if (!dtDetailMap[row]) return;
		var dt = dtDetailMap[row];
		for (var i = 0; i < dt.files.length; i++) {
			var file = dt.files[i];
			var isPdf = file.name.toLowerCase().endsWith('.pdf');
			var badge = $('<span class="badge file-badge-item" style="background:#00a65a;"></span>');
			var label = $('<span style="max-width:105px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"></span>')
				.attr('title', file.name + ' (' + Math.round(file.size / 1024) + ' KB)')
				.append($('<i class="fa"></i>').addClass(isPdf ? 'fa-file-pdf-o' : 'fa-file-image-o'))
				.append(document.createTextNode(' ' + file.name));
			var btn = $('<button type="button" class="btn btn-xs btn-danger remove-new-detail-file" style="padding:0 3px; font-size:9px; line-height:1; margin-left:4px;" title="Hapus file ini"><i class="fa fa-times"></i></button>')
				.attr('data-row', row).attr('data-index', i);
			container.append(badge.append(label).append(btn));
		}
	}

	$(document).on('click', '.remove-new-detail-file', function(e) {
		e.preventDefault();
		var row = $(this).data('row');
		var idx = parseInt($(this).data('index'));
		if (!dtDetailMap[row]) return;
		var newDt = new DataTransfer();
		for (var i = 0; i < dtDetailMap[row].files.length; i++) {
			if (i !== idx) {
				newDt.items.add(dtDetailMap[row].files[i]);
			}
		}
		dtDetailMap[row] = newDt;
		document.getElementById('doc_files_' + row).files = newDt.files;
		render_detail_files(row);
	});

	$(document).on('click', '.remove-existing-detail-file', function(e) {
		e.preventDefault();
		$(this).closest('.file-badge-item').remove();
	});

	// ===== Simpan =====
	$('#frm_data').on('submit', function(e) {
		e.preventDefault();
		var errors = "";

		if ($.trim($("#informasi").val()) == "") errors = "Keterangan laporan wajib diisi";
		if ($("#tgl_doc").val() == "") errors = "Tanggal dokumen tidak boleh kosong";
		if ($("#detail_report_body tr").length == 0) errors = "Rincian pengeluaran belum ada";
		if (errors == "" && to_num($("#total_expense").val()) <= 0) errors = "Total realisasi pengeluaran harus lebih dari 0";

		var selisih = to_num($("#total_kasbon").val()) - to_num($("#total_expense").val());
		if (errors == "" && selisih != 0 && $("#transfer_coa_bank").length && $("#transfer_coa_bank").val() == "") {
			errors = selisih > 0 ? "Pilih rekening bank penerima pengembalian kelebihan kasbon" : "Pilih rekening bank pembayaran reimburse";
		}

		// bon/bukti wajib untuk setiap item yang ada realisasinya
		var missing = [];
		$("#detail_report_body tr.delAll").each(function() {
			var row = $(this).find(".dtlloop").val();
			var realisasi = to_num($(this).find("input[name='expense[]']").val());
			var hasNew = (dtDetailMap[row] && dtDetailMap[row].files.length > 0);
			var hasExisting = ($(this).find("input[name='existing_files_" + row + "[]']").length > 0);
			if (realisasi > 0 && !hasNew && !hasExisting) {
				missing.push($.trim($(this).find("textarea[name='deskripsi[]']").val()) || ("Baris " + row));
				$(this).css("background-color", "#fde8e8");
			} else {
				$(this).css("background-color", "");
			}
		});
		// akun COA wajib dipilih untuk item yang ada realisasinya
		$("#detail_report_body tr.delAll").each(function() {
			if (errors == "" && to_num($(this).find("input[name='expense[]']").val()) > 0 && $(this).find("select[name='coa[]']").val() == "") {
				errors = "Pilih Akun COA untuk item: " + ($.trim($(this).find("textarea[name='deskripsi[]']").val()) || "-");
			}
		});

		if (errors == "" && missing.length > 0) {
			errors = "Bon / Bukti wajib dilampirkan untuk item yang ada realisasinya. Belum ada bukti pada: " + missing.join(", ");
		}

		if (errors != "") {
			swal({
				title: "Perhatian!",
				text: errors,
				type: "warning"
			});
			return false;
		}

		swal({
			title: "Anda Yakin?",
			text: "Data Akan Disimpan!",
			type: "info",
			showCancelButton: true,
			confirmButtonText: "Ya, simpan!",
			cancelButtonText: "Tidak!",
			closeOnConfirm: false,
			closeOnCancel: true
		}, function(isConfirm) {
			if (!isConfirm) return;
			var formdata = new FormData($('#frm_data')[0]);
			$.ajax({
				url: url_save,
				dataType: "json",
				type: 'POST',
				data: formdata,
				processData: false,
				contentType: false,
				success: function(msg) {
					if (msg['save']) {
						swal({
							title: "Sukses!",
							text: "Data Berhasil Disimpan",
							type: "success",
							timer: 1500,
							showConfirmButton: false
						});
						window.location.reload();
					} else {
						swal({
							title: "Gagal!",
							text: msg['message'] || "Data Gagal Disimpan",
							type: "error"
						});
					}
				},
				error: function() {
					swal({
						title: "Gagal!",
						text: "Ajax Data Gagal Diproses",
						type: "error"
					});
				}
			});
		});
	});

	// ===== Approval =====
	function data_approve() {
		swal({
			title: "Anda Yakin?",
			text: "Data Akan Disetujui!",
			type: "info",
			showCancelButton: true,
			confirmButtonText: "Ya, setuju!",
			cancelButtonText: "Tidak!",
			closeOnConfirm: false,
			closeOnCancel: true
		}, function(isConfirm) {
			if (!isConfirm) return;
			$.ajax({
				url: url_approve + $("#id").val(),
				dataType: "json",
				type: 'POST',
				success: function(msg) {
					if (msg['save'] == '1') {
						swal({
							title: "Sukses!",
							text: "Data Berhasil Di Setujui",
							type: "success",
							timer: 1500,
							showConfirmButton: false
						});
						window.location = siteurl + 'expense/list_expense_approval';
					} else {
						swal({
							title: "Gagal!",
							text: msg['message'] || "Data Gagal Di Setujui",
							type: "error"
						});
					}
				},
				error: function() {
					swal({
						title: "Gagal!",
						text: "Ajax Data Gagal Di Proses",
						type: "error"
					});
				}
			});
		});
	}

	function data_reject() {
		swal({
			title: "Perhatian",
			text: "Berikan alasan penolakan",
			type: "input",
			showCancelButton: true,
			closeOnConfirm: false,
			closeOnCancel: true
		}, function(inputValue) {
			if (inputValue === false) return false;
			if (inputValue === "") {
				swal.showInputError("Tuliskan alasan anda");
				return false;
			}
			$.ajax({
				url: siteurl + 'expense/reject/',
				data: {
					'id': $("#id").val(),
					'reason': inputValue,
					'table': 'tr_expense'
				},
				dataType: "json",
				type: 'POST',
				success: function(msg) {
					if (msg['save'] == '1') {
						swal({
							title: "Sukses!",
							text: "Data Berhasil Di Tolak",
							type: "success",
							timer: 1500,
							showConfirmButton: false
						});
						window.location = siteurl + 'expense/list_expense_approval';
					} else {
						swal({
							title: "Gagal!",
							text: "Data Gagal Di Tolak",
							type: "error"
						});
					}
				},
				error: function() {
					swal({
						title: "Gagal!",
						text: "Ajax Data Gagal Di Proses",
						type: "error"
					});
				}
			});
		});
	}
</script>
