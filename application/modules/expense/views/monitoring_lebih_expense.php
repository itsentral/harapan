<link rel="stylesheet" href="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.css') ?>">
<style>
	#tableLebihExpense thead th {
		background-color: #00a65a;
		color: #ffffff;
		text-align: center;
		vertical-align: middle;
		border: 1px solid #008d4c;
	}

	#tableLebihExpense tbody td {
		vertical-align: middle;
	}

	.box-header-flex {
		display: flex;
		justify-content: space-between;
		align-items: center;
	}

	.stage-pills {
		margin-bottom: 15px;
	}

	.stage-pills .btn {
		margin-right: 5px;
		margin-bottom: 5px;
	}

	.stage-pills .badge {
		background: #fff;
		color: #333;
		margin-left: 4px;
	}
</style>

<div class="box box-success">
	<div class="box-header with-border box-header-flex">
		<h3 class="box-title"><i class="fa fa-money"></i> Monitoring Lebih Expense (Reimburse ke Karyawan)</h3>
		<button class="btn btn-default btn-sm" type="button" onclick="load_lebih_expense()"><i class="fa fa-refresh"></i> Refresh</button>
	</div>
	<div class="box-body">
		<p class="text-muted" style="margin-bottom: 12px;">
			<i class="fa fa-info-circle"></i> Expense Report dari kasbon yang realisasinya melebihi kasbon. Selisihnya (Hutang Expense) dibayarkan ke karyawan melalui Request Payment lalu Pembayaran.
		</p>

		<div class="stage-pills">
			<button type="button" class="btn btn-sm btn-warning stage-btn" data-stage="belum">Menunggu Diajukan <span class="badge" id="cnt_belum">0</span></button>
			<button type="button" class="btn btn-sm btn-default stage-btn" data-stage="approval">Menunggu Approval <span class="badge" id="cnt_approval">0</span></button>
			<button type="button" class="btn btn-sm btn-default stage-btn" data-stage="bayar">Menunggu Pembayaran <span class="badge" id="cnt_bayar">0</span></button>
			<button type="button" class="btn btn-sm btn-default stage-btn" data-stage="selesai">Sudah Dibayar <span class="badge" id="cnt_selesai">0</span></button>
		</div>

		<div class="table-responsive">
			<table id="tableLebihExpense" class="table table-bordered table-striped table-hover" width="100%">
				<thead>
					<tr>
						<th width="30">#</th>
						<th width="120">No. Dokumen</th>
						<th width="110">No. Kasbon</th>
						<th width="120">Karyawan</th>
						<th>Keperluan</th>
						<th width="100">Tgl Approval</th>
						<th width="130">Hutang Expense (Rp)</th>
						<th width="170">Status</th>
						<th width="120">No. Payment</th>
						<th>Keterangan</th>
						<th width="60">Aksi</th>
					</tr>
				</thead>
				<tbody></tbody>
			</table>
		</div>
	</div>
</div>
<div id="form-data"></div>

<script src="<?= base_url('assets/plugins/datatables/jquery.dataTables.min.js') ?>"></script>
<script src="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.min.js') ?>"></script>
<script src="<?= base_url('assets/js/basic.js') ?>"></script>
<script type="text/javascript">
	var url_view = siteurl + 'expense/view/';
	var all_rows = [];
	var current_stage = 'belum';
	var table_le = null;

	function render_stage() {
		var rows = $.grep(all_rows, function(r) {
			return r.stage === current_stage;
		});
		var data = $.map(rows, function(r, i) {
			return [[
				i + 1,
				'<b>' + r.no_doc + '</b>',
				'<span class="badge bg-blue"><i class="fa fa-ticket"></i> ' + r.no_kasbon + '</span>',
				r.nama,
				r.informasi,
				r.tgl_approval,
				'<b class="text-green">' + Number(r.kurang_bayar).toLocaleString('id-ID') + '</b>',
				r.status,
				r.no_ref,
				r.keterangan,
				'<a class="btn btn-default btn-xs" href="javascript:void(0)" onclick="data_view(\'' + r.id + '\')" title="Detail"><i class="fa fa-eye"></i></a>'
			]];
		});

		if (table_le) {
			table_le.clear().rows.add(data).draw();
		} else {
			table_le = $('#tableLebihExpense').DataTable({
				data: data,
				order: [[1, 'desc']],
				columnDefs: [
					{ targets: [0, 5, 7, 8, 10], className: 'text-center' },
					{ targets: 6, className: 'text-right' },
					{ targets: [0, 10], orderable: false }
				]
			});
		}
	}

	function load_lebih_expense() {
		$.ajax({
			url: siteurl + 'expense/get_monitoring_lebih_expense',
			type: 'POST',
			dataType: 'json',
			success: function(res) {
				all_rows = res.data || [];
				var c = res.counts || {};
				$('#cnt_belum').text(c.belum || 0);
				$('#cnt_approval').text(c.approval || 0);
				$('#cnt_bayar').text(c.bayar || 0);
				$('#cnt_selesai').text(c.selesai || 0);
				render_stage();
			},
			error: function() {
				swal({
					title: 'Gagal!',
					text: 'Data monitoring gagal dimuat.',
					type: 'error'
				});
			}
		});
	}

	$(document).on('click', '.stage-btn', function() {
		current_stage = $(this).data('stage');
		$('.stage-btn').removeClass('btn-warning').addClass('btn-default');
		$(this).removeClass('btn-default').addClass('btn-warning');
		render_stage();
	});

	$(function() {
		load_lebih_expense();
	});
</script>
