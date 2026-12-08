<link rel="stylesheet" href="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.css') ?>">

<style>
	#mytabledata thead th {
		background-color: #3c8dbc;
		color: #ffffff;
		text-align: center;
		vertical-align: middle;
		border: 1px solid #367fa9;
	}
	#mytabledata tbody td {
		vertical-align: middle;
	}
	.badge {
		font-size: 11px;
		padding: 4px 8px;
		font-weight: 600;
	}
</style>

<div class="box box-primary">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-check-square-o"></i> Approval Pengembalian Expense</h3>
    </div>
    <div class="box-body">
        <div class="table-responsive">
            <table id="mytabledata" class="table table-bordered table-striped table-hover" width="100%">
                <thead>
                    <tr>
                        <th width="4%">No.</th>
                        <th width="15%">No Dokumen</th>
                        <th width="20%">Bank Tujuan</th>
                        <th width="12%">Tanggal Transfer</th>
                        <th width="15%">Nilai Transfer</th>
                        <th width="12%">Bukti Transfer</th>
                        <th width="10%">Status</th>
                        <th width="12%">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $no = 1;
                    foreach ($data_pengembalian as $item) {
                        $status = '<span class="badge bg-yellow">Waiting Approval</span>';
                        if ($item->status == 1) {
                            $status = '<span class="badge bg-green">Approved</span>';
                        } elseif ($item->status == 2) {
                            $status = '<span class="badge bg-red">Rejected</span>';
                        }

                        $bank_info = (!empty($item->nama_bank)) ? $item->transfer_coa_bank . ' - ' . $item->nama_bank : (!empty($item->transfer_coa_bank) ? $item->transfer_coa_bank : '-');
                        $tgl_transfer = (!empty($item->transfer_tanggal) && $item->transfer_tanggal != '0000-00-00') ? date('d M Y', strtotime($item->transfer_tanggal)) : '-';

                        $bukti_btn = '-';
                        if (!empty($item->transfer_file)) {
                            $bukti_btn = '<a href="' . base_url('uploads/expense/' . $item->transfer_file) . '" target="_blank" class="btn btn-xs btn-info"><i class="fa fa-download"></i> Bukti</a>';
                        }

                        echo '<tr>';
                        echo '<td class="text-center">' . $no . '</td>';
                        echo '<td class="text-center"><b>' . $item->no_doc . '</b></td>';
                        echo '<td>' . $bank_info . '</td>';
                        echo '<td class="text-center">' . $tgl_transfer . '</td>';
                        echo '<td class="text-right" style="font-weight: 600;">' . number_format($item->transfer_jumlah, 0, ',', '.') . '</td>';
                        echo '<td class="text-center">' . $bukti_btn . '</td>';
                        echo '<td class="text-center">' . $status . '</td>';
                        echo '<td class="text-center" style="white-space: nowrap;">';
                        echo '<a href="' . site_url('request_payment/view_return_approval/' . $item->id) . '" class="btn btn-sm btn-primary" title="Lihat detail, informasi jurnal, dan approve"><i class="fa fa-eye"></i> ' . (($item->status == 1) ? 'Detail' : 'Review') . '</a>';
                        echo '</td>';
                        echo '</tr>';

                        $no++;
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
    <!-- /.box-body -->
</div>

<script src="<?= base_url('assets/plugins/datatables/jquery.dataTables.min.js') ?>"></script>
<script src="<?= base_url('assets/plugins/datatables/dataTables.bootstrap.min.js') ?>"></script>

<script type="text/javascript">

    $(document).ready(function() {
        $("#mytabledata").DataTable({
            "responsive": true,
            "order": [[1, "desc"]]
        });
    });

</script>