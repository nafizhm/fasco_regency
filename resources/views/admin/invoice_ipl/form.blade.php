@extends('admin.layout_admin')
@section('content')
<div class="content-wrapper"><section class="content-header"><h1>{{ $data->exists ? 'Edit' : 'Tambah' }} Invoice IPL</h1></section><section class="content"><div class="card"><div class="card-body">
@if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form id="iplForm" method="POST" enctype="multipart/form-data" action="{{ $data->exists ? route('invoice-ipl.update',$data->id) : route('invoice-ipl.store') }}">
@csrf @if($data->exists) @method('PUT') @endif
<h5>Identitas Invoice</h5>
@foreach(['nomor'=>'Nomor invoice','nama'=>'Kepada Yth Bpk / Ibu','alamat'=>'Alamat rumah','tanggal_stu'=>'Tanggal STU','nominal_tahun'=>'Nominal / tahun (Rp)','jatuh_tempo'=>'Jatuh tempo'] as $field=>$label)
<div class="form-group row"><label for="ipl_{{ $field }}" class="col-sm-3 col-form-label">{{ $label }}</label><div class="col-sm-9">
@if($field==='alamat')<textarea id="ipl_{{ $field }}" class="form-control" name="{{ $field }}" required maxlength="3000">{{ old($field,$data->$field) }}</textarea>
@else<input id="ipl_{{ $field }}" name="{{ $field }}" class="form-control {{ $field==='nominal_tahun' ? 'money text-right' : '' }}" type="{{ in_array($field,['tanggal_stu','jatuh_tempo']) ? 'date' : 'text' }}" @if($field==='nominal_tahun') inputmode="numeric" @else maxlength="{{ $field==='nomor' ? 100 : 255 }}" @endif required value="{{ old($field,$data->$field) }}">@endif
</div></div>@endforeach
<div class="form-group row"><label for="ipl_status" class="col-sm-3 col-form-label">Status</label><div class="col-sm-9"><select id="ipl_status" name="status_ipl" class="form-control" required>
@foreach(\App\Models\InvoiceIpl::STATUS_IPL as $status=>$color)<option value="{{ $status }}" @selected(old('status_ipl', $data->status_ipl ?? 'Lancar') === $status)>{{ $status }}</option>@endforeach
</select></div></div>
<div class="form-group row"><label for="ipl_keterangan" class="col-sm-3 col-form-label">Keterangan</label><div class="col-sm-9"><textarea id="ipl_keterangan" name="keterangan" class="form-control" rows="3" maxlength="3000">{{ old('keterangan', $data->keterangan) }}</textarea></div></div>
<hr><div class="d-flex justify-content-between mb-2"><h5>Pembayaran</h5><button type="button" id="addPayment" class="btn btn-primary btn-sm">Tambah Pembayaran</button></div>
<p class="text-muted">Pembayaran dapat dikosongkan untuk invoice yang belum dibayar.</p>
<p class="text-muted">Bukti bayar: JPG, PNG, atau PDF maksimal 5 MB per pembayaran. Klik Simpan untuk menyimpan file yang dipilih.</p>
<div class="table-responsive"><table class="table table-bordered"><thead><tr><th>Tanggal pembayaran</th><th>Nominal (Rp)</th><th>Transaksi</th><th>Keterangan</th><th>Aksi</th></tr></thead><tbody id="paymentRows"></tbody><tfoot><tr><th>Total pembayaran (Rp)</th><th id="paidTotal" class="text-right">0</th><th colspan="3">Sisa tagihan (Rp): <span id="balance">0</span></th></tr></tfoot></table></div>
<a class="btn btn-secondary" href="{{ route('invoice-ipl.index') }}">Kembali</a> <button type="submit" class="btn btn-primary">Simpan</button>
</form></div></div></section></div>
<template id="paymentTemplate"><tr><td><input type="hidden" data-field="id"><input type="hidden" data-field="hapus_bukti" value="0"><input type="date" class="form-control" data-field="tanggal" required style="min-width:150px"></td><td><input class="form-control money text-right" data-field="nominal" inputmode="numeric" required value="0" style="min-width:150px"></td><td><select class="form-control" data-field="transaksi">@foreach(['Transfer','Tunai','QRIS','Debit','Lainnya'] as $method)<option>{{ $method }}</option>@endforeach</select></td><td><input class="form-control" data-field="keterangan" maxlength="1000" style="min-width:200px"></td><td><div class="d-flex" style="gap:6px;white-space:nowrap"><button type="button" class="btn btn-danger btn-sm remove-payment">Hapus</button><button type="button" class="btn btn-info btn-sm upload-proof">Upload Bukti Bayar</button><a class="btn btn-success btn-sm proof-link d-none" target="_blank" rel="noopener">View</a><button type="button" class="btn btn-warning btn-sm delete-proof d-none">Delete</button></div><input type="file" data-field="bukti_bayar" accept="image/jpeg,image/png,application/pdf" class="d-none proof-file"><small class="proof-name d-block mt-1"></small></td></tr></template>
@endsection
@push('scripts')
<script>
(() => {
 const form=document.getElementById('iplForm'), body=document.getElementById('paymentRows'), fmt=new Intl.NumberFormat('id-ID');
 const digits=value=>String(value).replace(/[^0-9]/g,''), number=value=>BigInt(digits(value)||'0');
 let index=0;
 function totals() {
  let sum=0n; body.querySelectorAll('.money').forEach(input=>sum+=number(input.value));
  const remaining=number(document.getElementById('ipl_nominal_tahun').value)-sum;
  document.getElementById('paidTotal').textContent=fmt.format(sum);
  document.getElementById('balance').textContent=fmt.format(remaining>0n?remaining:0n);
 }
 function format(input) { const value=digits(input.value); input.value=value?fmt.format(BigInt(value)):''; }
 function proofState(row, url='') {
  row.querySelector('.upload-proof').classList.toggle('d-none', Boolean(url));
  row.querySelector('.delete-proof').classList.toggle('d-none', !url);
  const link=row.querySelector('.proof-link');
  link.classList.toggle('d-none', !url);
  if(url) link.href=url; else link.removeAttribute('href');
 }
 function clearPreview(row) {
  if(row.dataset.previewUrl) { URL.revokeObjectURL(row.dataset.previewUrl); delete row.dataset.previewUrl; }
 }
 function add(line={}) {
  const row=document.getElementById('paymentTemplate').content.cloneNode(true), key=index++;
  row.querySelectorAll('[data-field]').forEach(input=>{ input.name=`pembayaran[${key}][${input.dataset.field}]`; if(input.type!=='file') input.value=line[input.dataset.field]??(input.dataset.field==='transaksi'?'Transfer':input.dataset.field==='nominal'?'0':''); if(input.classList.contains('money')) format(input); });
  const proofs=@json($data->exists ? $data->pembayaran->whereNotNull('bukti_bayar')->mapWithKeys(fn($payment)=>[$payment->id=>route('invoice-ipl.bukti',[$data->id,$payment->id])]) : (object) []);
  proofState(row, String(line.hapus_bukti)==='1' ? '' : (proofs[line.id]||''));
  body.append(row); totals();
 }
 const initial=@json(session()->hasOldInput() ? old('pembayaran', []) : $data->pembayaran->toArray());
 Object.values(initial||[]).forEach(add);
 form.querySelectorAll('.money').forEach(format); totals();
 document.getElementById('addPayment').onclick=()=>{if(body.rows.length<100)add();};
 form.addEventListener('input',event=>{if(event.target.classList.contains('money')){format(event.target);totals();}});
 body.addEventListener('click',event=>{if(event.target.classList.contains('remove-payment')){const row=event.target.closest('tr');clearPreview(row);row.remove();totals();}});
 body.addEventListener('click',event=>{if(event.target.classList.contains('upload-proof')) event.target.closest('tr').querySelector('.proof-file').click();});
 body.addEventListener('click',event=>{
  if(event.target.classList.contains('delete-proof')) {
   const row=event.target.closest('tr');
   clearPreview(row);
   row.querySelector('.proof-file').value='';
   row.querySelector('[data-field="hapus_bukti"]').value='1';
   row.querySelector('.proof-name').textContent='';
   proofState(row);
  }
 });
 body.addEventListener('change',event=>{
  if(event.target.classList.contains('proof-file')) {
   const input=event.target, row=input.closest('tr'), file=input.files[0];
   if(!file) return;
   if(file.size>5*1024*1024){alert('Ukuran bukti bayar maksimal 5 MB.');input.value='';return;}
   if(!['image/jpeg','image/png','application/pdf'].includes(file.type)){alert('Bukti bayar harus JPG, PNG, atau PDF.');input.value='';return;}
   clearPreview(row);
   row.dataset.previewUrl=URL.createObjectURL(file);
   row.querySelector('.proof-name').textContent=file.name;
   proofState(row,row.dataset.previewUrl);
  }
 });
 form.addEventListener('submit',()=>form.querySelectorAll('.money').forEach(input=>input.value=digits(input.value)));
})();
</script>
@endpush
