@extends('admin.layout_admin')
@section('content')
<div class="content-wrapper"><section class="content-header"><h1>Jadwal Cicilan Piutang</h1></section><section class="content"><div class="card"><div class="card-body">
<h5>{{ $customer->nama_lengkap }}</h5>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<p>Catat cicilan bulan berjalan, tunggakan sebelumnya, dan bulan berikutnya sesuai kesepakatan. Pilih pembayaran yang melunasi masing-masing cicilan, termasuk pembayaran sebelum jatuh tempo.</p>
<p class="text-muted">Alokasi menggunakan riwayat pembayaran yang sudah ada dan tidak menambah transaksi uang masuk. Tambahkan alokasi kembali setelah menerima pembayaran baru. Cicilan yang belum lunas tetap ditagih. Jika seluruh jadwal lunas tetapi masih ada saldo utang, lengkapi jadwal berikutnya.</p>
<form id="scheduleForm" method="POST" action="{{ route('receivable-schedule.update', $customer->id) }}">@csrf @method('PUT')
<div id="scheduleRows"></div>
<button type="button" id="addSchedule" class="btn btn-info mb-3">Tambah Cicilan</button>
<p class="text-muted">Menghapus seluruh jadwal akan kembali memakai tanggal jatuh tempo lama pada data customer.</p>
<div><a class="btn btn-secondary" href="{{ route('dashboard.piutang') }}">Kembali</a> <a class="btn btn-secondary" href="{{ route('pembayaran.show', $customer->id) }}">Menu Pembayaran</a> <button class="btn btn-primary" type="submit">Simpan Jadwal</button></div>
</form>
</div></div></section></div>
<template id="scheduleTemplate"><div class="card schedule-row"><div class="card-body">
<div class="form-group row"><label class="col-sm-3">Jatuh tempo cicilan</label><div class="col-sm-9"><input type="date" data-field="jatuh_tempo" class="form-control" required aria-label="Jatuh tempo cicilan"></div></div>
<div class="form-group row"><label class="col-sm-3">Nominal cicilan (Rp)</label><div class="col-sm-9"><input data-field="nominal" class="form-control money" inputmode="numeric" required aria-label="Nominal cicilan"></div></div>
<div class="form-group row"><label class="col-sm-3">Keterangan / periode</label><div class="col-sm-9"><input data-field="keterangan" class="form-control" maxlength="255" placeholder="Contoh: DP November 2026" aria-label="Keterangan cicilan"></div></div>
<div class="allocations"></div>
<button type="button" class="btn btn-outline-primary btn-sm add-allocation">Alokasikan Pembayaran</button> <button type="button" class="btn btn-outline-danger btn-sm remove-schedule">Hapus Cicilan</button>
</div></div></template>
<template id="allocationTemplate"><div class="allocation-row form-row mb-2"><div class="col-md-7"><select class="form-control" data-field="id_pemasukan" required aria-label="Pembayaran untuk cicilan"><option value="">Pilih pembayaran</option>@foreach($payments as $payment)<option value="{{ $payment->id }}">{{ $payment->tanggal }} | Rp {{ number_format($payment->nominal,0,',','.') }} | {{ $payment->keterangan ?: '-' }}</option>@endforeach</select></div><div class="col-md-4"><input class="form-control money" data-field="nominal" inputmode="numeric" required placeholder="Nominal alokasi (Rp)" aria-label="Nominal alokasi"></div><div class="col-md-1"><button type="button" class="btn btn-danger remove-allocation" aria-label="Hapus alokasi">&times;</button></div></div></template>
@endsection
@push('scripts')
<script>
(() => {
 const form=document.getElementById('scheduleForm'), body=document.getElementById('scheduleRows'), fmt=new Intl.NumberFormat('id-ID');
 const digits=value=>String(value).replace(/[^0-9]/g,'');
 const format=input=>{const value=digits(input.value);input.value=value?fmt.format(BigInt(value)):'';};
 let index=0;
 function addAllocation(row, line={}) {
  const key=row.dataset.key, allocationKey=row.dataset.nextAllocation++;
  const fragment=document.getElementById('allocationTemplate').content.cloneNode(true);
  fragment.querySelectorAll('[data-field]').forEach(input=>{input.name=`jadwal[${key}][alokasi][${allocationKey}][${input.dataset.field}]`;input.value=line[input.dataset.field]??'';if(input.classList.contains('money'))format(input);});
  row.querySelector('.allocations').append(fragment);
 }
 function add(line={}) {
  if(body.children.length>=100)return;
  const fragment=document.getElementById('scheduleTemplate').content.cloneNode(true),row=fragment.querySelector('.schedule-row'),key=index++;
  row.dataset.key=key;row.dataset.nextAllocation=0;
  row.querySelectorAll('[data-field]').forEach(input=>{input.name=`jadwal[${key}][${input.dataset.field}]`;input.value=line[input.dataset.field]??'';if(input.classList.contains('money'))format(input);});
  Object.values(line.alokasi||[]).forEach(allocation=>addAllocation(row,allocation));
  body.append(fragment);
 }
 const initial=@json(old('jadwal', $rows));
 Object.values(initial||[]).forEach(add);
 document.getElementById('addSchedule').onclick=()=>add();
 body.addEventListener('click',event=>{
  const row=event.target.closest('.schedule-row');
  if(event.target.classList.contains('remove-schedule'))row.remove();
  if(event.target.classList.contains('add-allocation'))addAllocation(row);
  if(event.target.classList.contains('remove-allocation'))event.target.closest('.allocation-row').remove();
 });
 form.addEventListener('input',event=>{if(event.target.classList.contains('money'))format(event.target);});
 form.addEventListener('submit',()=>form.querySelectorAll('.money').forEach(input=>input.value=digits(input.value)));
})();
</script>
@endpush
