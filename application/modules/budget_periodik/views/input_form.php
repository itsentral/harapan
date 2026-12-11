<?=form_open($this->uri->uri_string(),array('id'=>'frm_data','name'=>'frm_data','role'=>'form','class'=>'form-horizontal'));?>
<div class="tab-content">
	<div class="tab-pane active">
		<div class="box box-primary">
			<div class="box-body">
				<div class="form-group ">
					<label for="divisi" class="col-sm-2 control-label">Departement<font size="4" color="red"><B>*</B></font></label>
					<div class="col-sm-10">
						<div class="input-group">
							<?php
							echo form_dropdown('departement',$datdept, set_value('departement', isset($departement) ? $departement: '0'), array('id'=>'departement','class'=>'form-control','required'=>'required'));
							?>
						</div>
					</div>
				</div>
			</div>
			<div class="table-responsive">
			<table class="table table-bordered table-striped">
				<thead>
					<tr>
					<th width="5">#</th>
					<th>Post Pengeluaran</th>
					<th>Nama Barang /Jasa</th>
					<th>Bulanan/ Tahunan</th>
					<th>Jadual Pembayaran</th>
					<th>Perkiraan Biaya</th>
					<th>Baseline</th>
					<th style="min-width:190px">Masa Berlaku</th>
					<th width="110">Status</th>
					<th width=100><div class="pull-right"><a class="btn btn-success btn-xs" href="javascript:void(0)" title="Tambah" onclick="add_detail(0)" id="add-material"><i class="fa fa-plus"></i> Tambah</a></div></th>
					</tr>
				</thead>
				<tbody id="detail_body">
				<?php $total=0; $idd=1;$idalokasi=1;
				$all_coa="";
				foreach($callcoa as $key => $val){
					$all_coa.="<option value='".$key."'>".$val."</option>";
				}

				$combowaktu="<option value=''>Select option</option>";
				$combocoa='';//"<option value=''>Select option</option>";
				$combotgl="<option value=''>Select</option>";
				foreach($datcoa as $key => $val){
					$combocoa.="<option value='".$key."'>".$val."</option>";
				}
				foreach($waktu as $datawaktu){
					$combowaktu.="<option value='".$datawaktu."'>".$datawaktu."</option>";
				}
				for($tgl=1;$tgl<=31;$tgl++){
					$combotgl.="<option value='".$tgl."'>".$tgl."</option>";
				}
				if(!empty($new_data_detail)){
					foreach($new_data_detail AS $record){ ?>
					<tr id='tr1_<?=$idd?>' class='delAll'>
						<td><input type="hidden" name="detail_id[]" id="raw_id_<?=$idd?>" value=""><?=$idd;?></td>
						<td><select class="form-control select2" name="coa[]" id="coa_<?=$idd;?>" style="width:300px" required>
						<?php 
						if($record->coa!='') {
							echo str_ireplace($record->coa."'",$record->coa."' selected ", $combocoa);
						}else{
							echo $combocoa;
						}?>
						</select></td>
						<td><input type="text" class="form-control" name="nama[]" id="nama_<?=$idd;?>" value=""></td>
						<td><select class="form-control" name="tipe[]" id="tipe_<?=$idd;?>" onchange="cektipe(<?=$idd;?>)">
						<?php  echo $combowaktu; ?>
						</select></td>
						<td>
							<input type="text" class="form-control tanggal hidden" name="thn[]" id="thn_<?=$idd;?>" value="" readonly style="background:#fff;cursor: pointer;">
							<select class="form-control hidden" name="bln[]" id="bln_<?=$idd;?>">
							<?php echo $combotgl;?>
							</select>
						</td>
						<td><input type="text" class="form-control divide" name="nilai[]" id="nilai_<?=$idd;?>" value=""></td>
						<td><input type="text" class="form-control" name="keterangan[]" id="keterangan_<?=$idd;?>" value=""></td>
						<td>
							<select class="form-control" id="masa_tipe_<?=$idd;?>" onchange="cekmasa(<?=$idd;?>)">
								<option value="0" selected>Selalu</option>
								<option value="1">Terbatas</option>
							</select>
							<div id="masa_wrap_<?=$idd;?>" class="hidden" style="margin-top:4px">
								<input type="number" min="0" class="form-control" name="masa_berlaku[]" id="masa_berlaku_<?=$idd;?>" value="0" placeholder="Jumlah kali">
								<small class="text-muted">Sudah dibayar sebelum sistem</small>
								<input type="number" min="0" class="form-control" name="masa_awal[]" id="masa_awal_<?=$idd;?>" value="0">
							</div>
						</td>
						<td><select class="form-control" name="aktif[]" id="aktif_<?=$idd;?>">
							<option value="1" selected>Aktif</option>
							<option value="0">Nonaktif</option>
						</select></td>
						<td align='center'><button type='button' class='btn btn-danger btn-xs' data-toggle='tooltip' onClick='delDetail(<?=$idd?>)' title='Hapus data'><i class='fa fa-close'></i></button></td>
					</tr>
					<?php
						$idd++;
					}
				}
				
				if(!empty($data_detail)){
					foreach($data_detail AS $record){ ?>
					<tr id='tr1_<?=$idd?>' class='delAll'>
						<td><input type="hidden" name="detail_id[]" id="raw_id_<?=$idd?>" value="<?=$record->id;?>"><?=$idd;?>
						<input type='hidden' name='kode_id[]' id='kode_id_<?=$idd?>' value='<?=$record->kode_id;?>'></td>
						<td><select class="form-control select2" style="width:100%" name="coa[]" id="coa_<?=$idd;?>" style="width:300px" required>
						<?php
						if($record->coa!='') {
							echo str_ireplace($record->coa."'",$record->coa."' selected ", $combocoa);
						}else{
							echo $combocoa;
						}?>
						</select></td>
						<td><input type="text" class="form-control" name="nama[]" id="nama_<?=$idd;?>" value="<?=$record->nama;?>"></td>
						<td><select class="form-control" name="tipe[]" id="tipe_<?=$idd;?>" onchange="cektipe(<?=$idd;?>)">
						<?php 
						if($record->coa!='') {
							echo str_ireplace($record->tipe."'",$record->tipe."' selected ", $combowaktu);
						}else{
							echo $combowaktu;
						}
						?>
						</select></td>
						<td>
							<input type="text" class="form-control tanggal <?php echo ($record->tipe=='bulan'?' hidden':''); ?>" name="thn[]" id="thn_<?=$idd;?>" value="<?=$record->tanggal;?>" readonly style="background:#fff;cursor: pointer;">
							<select class="form-control <?php echo ($record->tipe=='bulan'?' ':' hidden'); ?>" name="bln[]" id="bln_<?=$idd;?>">
							<?php 
							echo str_ireplace($record->tanggal."'",$record->tanggal."' selected ", $combotgl);?>
							</select>
						</td>
						<td><input type="text" class="form-control divide" name="nilai[]" id="nilai_<?=$idd;?>" value="<?=($record->nilai);?>"></td>
						<td><input type="text" class="form-control" name="keterangan[]" id="keterangan_<?=$idd;?>" value="<?=$record->keterangan;?>"></td>
						<?php
						$r_masa  = (int) (isset($record->masa_berlaku) ? $record->masa_berlaku : 0);
						$r_awal  = (int) (isset($record->masa_awal) ? $record->masa_awal : 0);
						$r_aktif = isset($record->aktif) ? (int) $record->aktif : 1;
						$r_pakai = isset($usage[$record->id]) ? $usage[$record->id] : array('awal' => $r_awal, 'sistem' => 0, 'total' => $r_awal);
						?>
						<td>
							<select class="form-control" id="masa_tipe_<?=$idd;?>" onchange="cekmasa(<?=$idd;?>)">
								<option value="0" <?= $r_masa > 0 ? '' : 'selected' ?>>Selalu</option>
								<option value="1" <?= $r_masa > 0 ? 'selected' : '' ?>>Terbatas</option>
							</select>
							<div id="masa_wrap_<?=$idd;?>" class="<?= $r_masa > 0 ? '' : 'hidden' ?>" style="margin-top:4px">
								<!-- Batas bawah dipasang sebagai data-min, bukan min: saat "Selalu" nilainya 0 sedangkan
								     input ini tersembunyi, dan min HTML5 akan membuatnya invalid sekaligus tidak bisa
								     difokuskan browser sehingga submit diblokir diam-diam. Validasi sebenarnya di save_data. -->
								<input type="number" data-min="<?= (int) $r_pakai['total'] ?>" class="form-control" name="masa_berlaku[]" id="masa_berlaku_<?=$idd;?>" value="<?= $r_masa ?>" placeholder="Jumlah kali">
							</div>
							<!-- masa_awal tidak bisa diubah untuk item yang sudah ada: mengubahnya menggeser hitungan pembayaran yang sudah jalan -->
							<input type="hidden" name="masa_awal[]" id="masa_awal_<?=$idd;?>" value="<?= $r_awal ?>">
							<small class="text-muted">
								Terpakai <?= (int) $r_pakai['total'] ?> kali<?= $r_pakai['awal'] > 0 ? ' (' . (int) $r_pakai['awal'] . ' sebelum sistem)' : '' ?>
							</small>
						</td>
						<td><select class="form-control" name="aktif[]" id="aktif_<?=$idd;?>">
							<option value="1" <?= $r_aktif ? 'selected' : '' ?>>Aktif</option>
							<option value="0" <?= $r_aktif ? '' : 'selected' ?>>Nonaktif</option>
						</select></td>
						<td align='center'>
						<button type='button' class='btn btn-success btn-xs' data-toggle='tooltip' onClick='add_detail(<?=$idd?>)' title='Tambah data'><i class='fa fa-plus'></i></button>
						<button type='button' class='btn btn-info btn-xs' data-toggle='tooltip' onClick='add_alokasi(<?=$idd?>)' title='Tambah alokasi'><i class='fa fa-cubes'></i></button> 
						<button type='button' class='btn btn-danger btn-xs' data-toggle='tooltip' onClick='delDetail(<?=$idd?>)' title='Hapus data'><i class='fa fa-close'></i></button></td>
					</tr>
					<?php
						if($record->kode_id != ''){
							$dtalok=$this->db->query("select * from ms_budget_rutin_alokasi where kode='".$record->kode_id."'")->result();
							if(!empty($dtalok)){
								foreach($dtalok AS $fields){ ?>

								<tr id='tr1_dtl<?=$idd."_".$idalokasi?>' class='delAll rows<?=$record->kode_id?>'>
									<td colspan=2><input type='hidden' name='kode_detail[]' id='kode_detail_<?=$idalokasi?>' value='<?=$record->kode_id?>'>
									<input type='hidden' name='detail_alokasi[]' id='detail_alokasi_<?=$idalokasi?>' value='<?=$fields->id?>'></td>
									<td colspan=3>COA :<br /><select class='form-control select2' style="width:100%" name='coa_alokasi[]' id='coa_alokasi_<?=$idalokasi?>'>
									<?php
									if($fields->coa!='') {
										echo str_ireplace($fields->coa."'",$fields->coa."' selected ", $all_coa);
									}else{
										echo $all_coa;
									}?>
									
									
									<?php echo $all_coa;?></select>
									</td>
									<td>Persentase :<br /><input type='text' class='form-control divide' name='nilai_alokasi[]' value='<?=$fields->nilai?>' id='nilai_alokasi_<?=$idalokasi?>' /></td>
									<td align='center' colspan=4>
									<button type='button' class='btn btn-warning btn-xs' data-toggle='tooltip' onClick='delDetailalokasi("<?=$idd."_".$idalokasi?>")' title='Hapus alokasi'><i class='fa fa-minus'></i></button></td>
								</tr>

								<?php $idalokasi++;
								}
							}
						}
						$idd++;
					}
				}?>
				</tbody>
			</table>
			</div>
			<div class="box-footer">
				<div class="form-group">
					<div class="col-sm-offset-2 col-sm-10">
						<?php
						if(isset($data)){
							if($data->status==0){
//								echo '<button type="button" name="Approve" class="btn btn-primary btn-sm" id="approve" onclick="data_approve()"><i class="fa fa-save">&nbsp;</i>Approve</button>';
							}
						}
						?>
						<button type="submit" name="save" class="btn btn-success btn-sm" id="submit"><i class="fa fa-save">&nbsp;</i>Simpan</button>
						<a class="btn btn-warning btn-sm" onclick="location.reload();return false;"><i class="fa fa-reply">&nbsp;</i>Batal</a>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
<?= form_close() ?>
<script src="<?= base_url('assets/js/number-divider.min.js')?>"></script>
<script type="text/javascript">
	var url_save = siteurl+'budget_periodik/save_data/';
	var url_approve = siteurl+'budget_periodik/approve/';
	var nomor=<?=$idd?>;
	var nomor_detail=<?=$idalokasi?>;
	$('.divide').divide();
    $('#frm_data').on('submit', function(e){
        e.preventDefault();
		var errors="";
		if(errors==""){
			data_save_budget();
		}else{
			swal(errors);
			return false;
		}
    });

	// Pengganti data_save() dari assets/js/basic.js khusus form ini: handler bersama itu selalu
	// menampilkan "Data Gagal Di Simpan" dan mengabaikan msg.msg, sehingga alasan penolakan
	// validasi masa berlaku tidak terlihat. basic.js tidak diubah karena dipakai modul lain.
	function data_save_budget(){
		swal({
			title: "Anda Yakin?",
			text: "Data Akan Disimpan!",
			type: "info",
			showCancelButton: true,
			confirmButtonText: "Ya, simpan!",
			cancelButtonText: "Tidak!",
			closeOnConfirm: false,
			closeOnCancel: true
		},
		function(isConfirm){
			if(!isConfirm){ return; }
			$.ajax({
				url: url_save,
				dataType: "json",
				type: 'POST',
				data: $("#frm_data").serialize(),
				success: function(msg){
					if(msg['save']=='1'){
						swal({title: "Sukses!", text: "Data Berhasil Di Simpan", type: "success", timer: 1500, showConfirmButton: false});
						if(typeof cancel === 'function'){ cancel(); }
						window.location.reload();
					}else{
						swal({
							title: "Gagal!",
							text: msg && msg['msg'] ? msg['msg'] : "Data Gagal Di Simpan",
							type: "error"
						});
					}
				},
				error: function(msg){
					swal({title: "Gagal!", text: "Ajax Data Gagal Di Proses", type: "error"});
					console.log(msg);
				}
			});
		});
	}

	function uniqId() {
	  return Math.round(new Date().getTime() + (Math.random() * 100));
	}
	$(function () {
		$(".select2").select2();
		$(".tanggal").datepicker({
			todayHighlight: true,
			format : "mm-dd",
			showInputs: true,
			autoclose:true
		});
	});
	function add_alokasi(id){
		nomor_detail++;
		var kode_id=$("#kode_id_"+id).val();
		if(kode_id==''){
			kode_id=uniqId();
			$("#kode_id_"+id).val(kode_id);
		}
		var Rows	 = 	"<tr id='tr1_dtl"+nomor+"_"+nomor_detail+"' class='delAll rows"+kode_id+"'>";
			Rows	+= 		"<td colspan=2><input type='hidden' name='kode_detail[]' id='kode_detail_"+nomor_detail+"' value='"+kode_id+"'>";
			Rows	+=			"<input type='hidden' name='detail_alokasi[]' id='detail_alokasi_"+nomor_detail+"' value=''>";
			Rows	+= 		"</td>";
			Rows	+= 		"<td colspan=3>";
			Rows	+=			"COA :<br /><select class='form-control select2' style='width:100%' name='coa_alokasi[]' id='coa_alokasi_"+nomor_detail+"'><?php echo $all_coa;?></select>";
			Rows	+= 		"</td>";
			Rows	+= 		"<td>";
			Rows	+=			"Persentase :<br /><input type='text' class='form-control divide' name='nilai_alokasi[]' value='0' id='nilai_alokasi_"+nomor+"' />";
			Rows	+= 		"</td>";
			Rows	+= 		"<td align='center' colspan=4>";
			Rows 	+=			" <button type='button' class='btn btn-warning btn-xs' data-toggle='tooltip' onClick='delDetailalokasi(\""+nomor+"_"+nomor_detail+"\")' title='Hapus alokasi'><i class='fa fa-minus'></i></button>";
			Rows	+= 		"</td>";
			Rows	+= 	"</tr>";
			$('#tr1_'+id).after(Rows);
			var combodata=$("#coa_"+id).val();
		$(".divide").divide();
		$(".select2").select2();

	}

	function add_detail(id){
		var Rows	 = 	"<tr id='tr1_"+nomor+"' class='delAll'>";
			Rows	+= 		"<td>";
			Rows	+=			"<input type='hidden' name='detail_id[]' id='raw_id_"+nomor+"' value=''><input type='hidden' name='kode_id[]' id='kode_id_"+nomor+"' value=''>";
			Rows	+= 		"</td>";
			Rows	+= 		"<td>";
			Rows	+=			"<select class='form-control select2' style='width:100%' name='coa[]' id='coa_"+nomor+"'><?php echo $combocoa;?></select>";
			Rows	+= 		"</td>";
			Rows	+= 		"<td>";
			Rows	+=			"<input type='text' class='form-control' name='nama[]' id='nama_"+nomor+"' />";
			Rows	+= 		"</td>";
			Rows	+= 		"<td>";
			Rows	+=			"<select class='form-control' name='tipe[]' id='tipe_"+nomor+"' onchange='cektipe("+nomor+")'><?php echo $combowaktu;?></select>";
			Rows	+= 		"</td>";
			Rows	+= 		"<td>";
			Rows	+=			"<input type='text' class='form-control tanggal hidden' name='thn[]' value='' id='thn_"+nomor+"' readonly style='background:#fff;cursor: pointer;' />";
			Rows	+=			"<select class='form-control hidden' name='bln[]' id='bln_"+nomor+"'><?php echo $combotgl;?></select>";
			Rows	+= 		"</td>";
			Rows	+= 		"<td>";
			Rows	+=			"<input type='text' class='form-control divide' name='nilai[]' value='0' id='nilai_"+nomor+"' />";
			Rows	+= 		"</td>";
			Rows	+= 		"<td>";
			Rows	+=			"<input type='text' class='form-control' name='keterangan[]' id='keterangan_"+nomor+"' />";
			Rows	+= 		"</td>";
			Rows	+= 		"<td>";
			Rows	+=			"<select class='form-control' id='masa_tipe_"+nomor+"' onchange='cekmasa("+nomor+")'><option value='0' selected>Selalu</option><option value='1'>Terbatas</option></select>";
			Rows	+=			"<div id='masa_wrap_"+nomor+"' class='hidden' style='margin-top:4px'>";
			Rows	+=				"<input type='number' min='0' class='form-control' name='masa_berlaku[]' id='masa_berlaku_"+nomor+"' value='0' placeholder='Jumlah kali' />";
			Rows	+=				"<small class='text-muted'>Sudah dibayar sebelum sistem</small>";
			Rows	+=				"<input type='number' min='0' class='form-control' name='masa_awal[]' id='masa_awal_"+nomor+"' value='0' />";
			Rows	+=			"</div>";
			Rows	+= 		"</td>";
			Rows	+= 		"<td>";
			Rows	+=			"<select class='form-control' name='aktif[]' id='aktif_"+nomor+"'><option value='1' selected>Aktif</option><option value='0'>Nonaktif</option></select>";
			Rows	+= 		"</td>";
			Rows	+= 		"<td align='center'>";
			Rows	+= 		" <button type='button' class='btn btn-success btn-xs' data-toggle='tooltip' onClick='add_detail("+nomor+")' title='Tambah data'><i class='fa fa-plus'></i></button> ";
			Rows	+= 		" <button type='button' class='btn btn-info btn-xs' data-toggle='tooltip' onClick='add_alokasi("+nomor+")' title='Tambah alokasi'><i class='fa fa-cubes'></i></button> ";
			Rows 	+=			" <button type='button' class='btn btn-danger btn-xs' data-toggle='tooltip' onClick='delDetail("+nomor+")' title='Hapus data'><i class='fa fa-close'></i></button>";
			Rows	+= 		"</td>";
			Rows	+= 	"</tr>";
			if(id==0){
				$('#detail_body').append(Rows);
			}else{
				$('#tr1_'+id).after(Rows);
				var combodata=$("#coa_"+id).val();
				$("#coa_"+nomor).val(combodata);
			}
			$("#coa_"+nomor).focus();
			nomor++;
		$(".tanggal").datepicker({
			todayHighlight: true,
			format : "mm-dd",
			showInputs: true,
			autoclose:true
		});
		$(".divide").divide();
		$(".select2").select2();

	}

	function cektipe(nomor){
		var keys=$("#tipe_"+nomor).val();
		if(keys=="bulan"){
			$("#thn_"+nomor).addClass("hidden");
			$("#bln_"+nomor).removeClass("hidden");
		}else{
			$("#bln_"+nomor).addClass("hidden");
			$("#thn_"+nomor).removeClass("hidden");
		}
	}

	// Masa berlaku: "Selalu" disimpan sebagai masa_berlaku 0. Input angkanya tetap ikut terkirim
	// (hanya disembunyikan, bukan disabled) supaya urutan array masa_berlaku[] tetap sejajar
	// dengan detail_id[], nama[], nilai[] dan seterusnya.
	function cekmasa(nomor){
		var terbatas = $("#masa_tipe_"+nomor).val() == "1";
		var input = $("#masa_berlaku_"+nomor);
		if(terbatas){
			$("#masa_wrap_"+nomor).removeClass("hidden");
			var min = parseInt(input.attr("data-min"), 10) || 0;
			if((parseInt(input.val(), 10) || 0) < Math.max(1, min)){
				input.val(Math.max(1, min));
			}
		}else{
			$("#masa_wrap_"+nomor).addClass("hidden");
			input.val(0);
		}
	}

	function delDetailalokasi(kode){
		$("#tr1_dtl"+kode).remove();
	}
	function delDetail(row){
		var kode_id=$("#kode_id_"+row).val();
		if(kode_id!=''){
			$('.rows'+kode_id).remove();
		}		
		$('#tr1_'+row).remove();
	}

	function data_approve(){
		swal({
		  title: "Anda Yakin?",
		  text: "Data Akan Disetujui!",
		  type: "info",
		  showCancelButton: true,
		  confirmButtonText: "Ya, setuju!",
		  cancelButtonText: "Tidak!",
		  closeOnConfirm: false,
		  closeOnCancel: true
		},
		function(isConfirm){
		  if (isConfirm) {
			id=$("#id").val();
			$.ajax({
				url: url_approve+id,
				dataType : "json",
				type: 'POST',
				success: function(msg){
					if(msg['save']=='1'){
						swal({
							title: "Sukses!",
							text: "Data Berhasil Di Setujui",
							type: "success",
							timer: 1500,
							showConfirmButton: false
						});
						window.location.reload();
					} else {
						swal({
							title: "Gagal!",
							text: "Data Gagal Di Setujui",
							type: "error",
							timer: 1500,
							showConfirmButton: false
						});
					};
					console.log(msg);
				},
				error: function(msg){
					swal({
						title: "Gagal!",
						text: "Ajax Data Gagal Di Proses",
						type: "error",
						timer: 1500,
						showConfirmButton: false
					});
					console.log(msg);
				}
			});
		  }
		});
	}
</script>
