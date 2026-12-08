<style>
	.rv-card {
		border: 1px solid #d9dee5;
		border-radius: 4px;
		margin-bottom: 20px;
		background: #fff;
	}

	.rv-card-title {
		background: #f4f6f9;
		border-bottom: 1px solid #d9dee5;
		padding: 10px 15px;
		font-weight: 600;
		color: #2c5282;
	}

	.rv-card-body {
		padding: 12px 15px;
	}

	.rv-table td {
		padding: 7px 10px;
		border-bottom: 1px solid #f0f0f0;
	}

	.rv-table td:first-child {
		font-weight: 600;
		width: 38%;
	}

	.rv-label {
		font-size: 11px;
		font-weight: 600;
		color: #777;
		margin-bottom: 2px;
	}

	.rv-value {
		font-size: 15px;
		font-weight: 600;
		margin-bottom: 12px;
	}

	.rv-recap {
		display: flex;
		justify-content: space-between;
		padding: 6px 0;
		font-size: 13px;
	}

	#tbl_jurnal_return thead th {
		background: #3c8dbc;
		color: #fff;
		text-align: center;
		vertical-align: middle;
		border: 1px solid #367fa9;
	}
</style>

<?php
$status_return = (string) $return->status;
$status_badge = '<span class="badge bg-yellow">Waiting Approval</span>';
if ($status_return === '1') {
	$status_badge = '<span class="badge bg-green">Approved</span>';
} elseif ($status_return === '2') {
	$status_badge = '<span class="badge bg-red">Rejected</span>';
}
$tgl_transfer = (!empty($return->transfer_tanggal) && $return->transfer_tanggal != '0000-00-00') ? date('Y-m-d', strtotime($return->transfer_tanggal)) : '-';
$nilai_transfer = (float) $return->transfer_jumlah;
$sudah_final = ($status_return === '1');
?>

<div class="box box-primary">
	<div class="box-header with-border">
		<h3 class="box-title"><i class="fa fa-check-square-o"></i> Review Pengembalian Expense <?= $status_badge ?></h3>
	</div>
	<div class="box-body">
		<div class="row">
			<div class="col-md-7">
				<table class="table rv-table">
					<tr>
						<td>No. Dokumen Expense</td>
						<td><b><?= htmlspecialchars($return->no_doc) ?></b></td>
					</tr>
					<tr>
						<td>No. Kasbon Asal</td>
						<td><?= !empty($expense->id_kasbon) ? '<span class="label label-primary" style="font-size:12px;"><i class="fa fa-tag"></i> ' . htmlspecialchars($expense->id_kasbon) . '</span>' : '-' ?></td>
					</tr>
					<tr>
						<td>Tanggal Dokumen</td>
						<td><?= !empty($expense->tgl_doc) ? date('Y-m-d', strtotime($expense->tgl_doc)) : '-' ?></td>
					</tr>
					<tr>
						<td>Pelapor / Pemohon</td>
						<td><?= htmlspecialchars($nama_pelapor) ?></td>
					</tr>
					<tr>
						<td>Departemen</td>
						<td><?= htmlspecialchars($dept_name) ?></td>
					</tr>
					<tr>
						<td>Keterangan Laporan</td>
						<td><?= !empty($expense->informasi) ? htmlspecialchars($expense->informasi) : '-' ?></td>
					</tr>
				</table>
			</div>
			<div class="col-md-5">
				<div class="rv-card">
					<div class="rv-card-title"><i class="fa fa-calculator"></i> Rekapitulasi Nominal</div>
					<div class="rv-card-body">
						<div class="rv-recap"><span>Total Kasbon Awal:</span><b class="text-blue">Rp <?= number_format($total_kasbon, 0, ',', '.') ?></b></div>
						<div class="rv-recap"><span>Total Realisasi Pengeluaran:</span><b class="text-green">Rp <?= number_format($total_expense, 0, ',', '.') ?></b></div>
						<hr style="margin: 8px 0;">
						<div class="rv-recap" style="font-size: 15px;"><b class="text-red">Sisa Kelebihan Kasbon (Wajib Dikembalikan):</b><b class="text-red">Rp <?= number_format($lebih, 0, ',', '.') ?></b></div>
					</div>
				</div>
			</div>
		</div>

		<div class="row">
			<div class="col-md-7">
				<div class="rv-card">
					<div class="rv-card-title"><i class="fa fa-university"></i> Data Transfer Pengembalian Dana</div>
					<div class="rv-card-body">
						<div class="rv-label">Bank Tujuan Perusahaan:</div>
						<div class="rv-value" style="margin-bottom: 2px;"><?= !empty($return->nama_bank) ? htmlspecialchars($return->nama_bank) : '-' ?></div>
						<div class="text-muted" style="font-size: 11px; margin-bottom: 12px;">(COA: <?= htmlspecialchars((string) $return->transfer_coa_bank) ?>)</div>

						<div class="rv-label">Tanggal Transfer:</div>
						<div class="rv-value"><?= $tgl_transfer ?></div>

						<div class="rv-label">Nominal Ditransfer:</div>
						<div class="rv-value" style="margin-bottom: 0;">
							<span class="text-blue" style="font-size: 17px;">Rp <?= number_format($nilai_transfer, 0, ',', '.') ?></span>
							<?php if (abs($nilai_transfer - $lebih) < 0.01) : ?>
								<span class="label label-success" style="font-size: 11px;"><i class="fa fa-check"></i> Sesuai Nilai Kelebihan</span>
							<?php elseif ($nilai_transfer < $lebih) : ?>
								<span class="label label-warning" style="font-size: 11px;"><i class="fa fa-exclamation-triangle"></i> Pengembalian Sebagian (kurang Rp <?= number_format($lebih - $nilai_transfer, 0, ',', '.') ?>)</span>
							<?php else : ?>
								<span class="label label-danger" style="font-size: 11px;"><i class="fa fa-times"></i> Melebihi Nilai Kelebihan (lebih Rp <?= number_format($nilai_transfer - $lebih, 0, ',', '.') ?>)</span>
							<?php endif; ?>
						</div>
					</div>
				</div>
			</div>
			<div class="col-md-5">
				<div class="rv-card">
					<div class="rv-card-title"><i class="fa fa-paperclip"></i> Lampiran Bukti Transfer Pengembalian</div>
					<div class="rv-card-body">
						<?php if (!empty($return->transfer_file)) : ?>
							<div style="display: flex; justify-content: space-between; align-items: center; background: #f8f9fc; border: 1px solid #e5e8ee; padding: 8px 10px; border-radius: 3px;">
								<span style="word-break: break-all; font-size: 12px;"><i class="fa fa-file-image-o"></i> <?= htmlspecialchars($return->transfer_file) ?></span>
								<a href="<?= base_url('uploads/expense/' . $return->transfer_file) ?>" target="_blank" class="btn btn-xs btn-info" style="margin-left: 8px; white-space: nowrap;"><i class="fa fa-external-link"></i> Buka File</a>
							</div>
						<?php else : ?>
							<span class="text-muted">Tidak ada lampiran bukti transfer.</span>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</div>

		<div class="rv-card">
			<div class="rv-card-title"><i class="fa fa-book"></i> Informasi Jurnal <small class="text-muted" style="font-weight: normal;">(Penerimaan Pengembalian Kasbon &amp; Pengurangan Piutang Kelebihan Kasbon)</small></div>
			<div class="rv-card-body">
				<?php if (!$jurnal_applicable) : ?>
					<div class="alert alert-info" style="margin-bottom: 0;"><i class="fa fa-info-circle"></i> Pengembalian ini tidak dijurnal otomatis (dokumen lama atau jalur petty cash).</div>
				<?php elseif ($jurnal_error !== '') : ?>
					<div class="alert alert-warning" style="margin-bottom: 0;"><i class="fa fa-exclamation-triangle"></i> Jurnal belum dapat dibentuk: <?= htmlspecialchars($jurnal_error) ?></div>
				<?php else : ?>
					<p class="text-muted"><i class="fa fa-info-circle"></i> <?= $sudah_final ? 'Jurnal sudah diposting saat pengembalian disetujui.' : 'Jurnal terbentuk otomatis saat pengembalian ini disetujui.' ?></p>
					<div class="table-responsive">
						<table class="table table-bordered table-striped" id="tbl_jurnal_return">
							<thead>
								<tr>
									<th width="12%">Tanggal</th>
									<th width="14%">No. Akun (COA)</th>
									<th width="26%">Nama Akun</th>
									<th>Keterangan Jurnal</th>
									<th width="13%">Debit (Rp)</th>
									<th width="13%">Kredit (Rp)</th>
								</tr>
							</thead>
							<tbody>
								<?php
								$jr_debit = 0;
								$jr_kredit = 0;
								foreach ($jurnal_lines as $line) :
									$jr_debit += (float) $line['debit'];
									$jr_kredit += (float) $line['kredit'];
								?>
									<tr>
										<td class="text-center"><?= $tgl_transfer ?></td>
										<td class="text-center"><b><?= htmlspecialchars($line['coa']) ?></b></td>
										<td><b><?= htmlspecialchars($line['nama']) ?></b></td>
										<td><?= htmlspecialchars($line['keterangan']) ?></td>
										<td class="text-right <?= $line['debit'] > 0 ? 'text-green' : '' ?>"><b><?= $line['debit'] > 0 ? number_format($line['debit'], 0, ',', '.') : '0' ?></b></td>
										<td class="text-right <?= $line['kredit'] > 0 ? 'text-green' : '' ?>"><b><?= $line['kredit'] > 0 ? number_format($line['kredit'], 0, ',', '.') : '0' ?></b></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
							<tfoot>
								<tr style="background: #f8fafc; font-weight: bold;">
									<td colspan="4" class="text-right">TOTAL BALANCING</td>
									<td class="text-right text-green"><?= number_format($jr_debit, 0, ',', '.') ?></td>
									<td class="text-right text-blue"><?= number_format($jr_kredit, 0, ',', '.') ?></td>
								</tr>
							</tfoot>
						</table>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>

	<div class="box-footer text-center" style="background-color: #f9f9f9; padding: 15px;">
		<?php if (!$sudah_final) : ?>
			<?php if ($status_return !== '2') : ?>
				<button type="button" class="btn btn-success btn-flat" id="btn_approve" data-id="<?= $return->id ?>"><i class="fa fa-check"></i> Approve</button>
			<?php endif; ?>
			<button type="button" class="btn btn-danger btn-flat" id="btn_reject" data-id="<?= $return->id ?>"><i class="fa fa-close"></i> Reject</button>
		<?php endif; ?>
		<a href="<?= site_url('request_payment/list_return_approval') ?>" class="btn btn-default btn-flat"><i class="fa fa-reply"></i> Kembali</a>
	</div>
</div>

<script type="text/javascript">
	var url_list_return_approval = siteurl + 'request_payment/list_return_approval';

	function proses_return(action, id, judul, teks, tombol, tipe, sukses) {
		swal({
				title: judul,
				text: teks,
				type: tipe,
				showCancelButton: true,
				confirmButtonText: tombol,
				cancelButtonText: "Batal",
				closeOnConfirm: false,
				closeOnCancel: true
			},
			function(isConfirm) {
				if (!isConfirm) return;
				$.ajax({
					url: siteurl + 'request_payment/' + action,
					dataType: "json",
					type: 'POST',
					data: {
						'id': id
					},
					cache: false,
					success: function(msg) {
						if (msg.status == '1') {
							swal({
								title: "Sukses!",
								text: sukses,
								type: "success",
								timer: 1500,
								showConfirmButton: false
							});
							setTimeout(function() {
								window.location = url_list_return_approval;
							}, 1500);
						} else {
							swal({
								title: "Gagal!",
								text: msg.pesan ? msg.pesan : "Proses gagal, silakan coba lagi.",
								type: "error"
							});
						}
					},
					error: function() {
						swal({
							title: "Gagal!",
							text: "Terjadi kesalahan AJAX, silakan coba lagi.",
							type: "error"
						});
					}
				});
			});
	}

	$('#btn_approve').on('click', function() {
		proses_return('approve_pengembalian_expense', $(this).data('id'), 'Anda Yakin?', 'Pengembalian expense ini akan disetujui dan jurnal akan diposting!', 'Ya, Setujui!', 'info', 'Data pengembalian berhasil disetujui');
	});

	$('#btn_reject').on('click', function() {
		proses_return('reject_pengembalian_expense', $(this).data('id'), 'Anda Yakin?', 'Pengembalian expense ini akan ditolak!', 'Ya, Tolak!', 'warning', 'Data pengembalian berhasil ditolak');
	});
</script>
