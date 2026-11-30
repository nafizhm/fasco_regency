@extends('admin.layout_admin')
@section('content')
<div class="content-wrapper"><section class="content pt-3"><div class="container-fluid">
<h1 class="h4">Update Status Siteplan</h1>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body">
<form method="GET" action="{{ route('siteplan-status.index') }}" class="mb-3">
<label for="id_lokasi">Lokasi</label>
<select id="id_lokasi" name="id_lokasi" class="form-control" onchange="this.form.submit()">
@foreach($lokasiOptions as $location)<option value="{{ $location->id }}" @selected($selectedLocation?->id == $location->id)>{{ $location->nama_kavling }}</option>@endforeach
</select>
<label for="status_siteplan" class="mt-2">Status Siteplan</label>
<select id="status_siteplan" name="status_siteplan" class="form-control" onchange="this.form.submit()"><option value="">Semua status</option>@foreach(['ready','proses','sold'] as $status)<option value="{{ $status }}" @selected($statusFilter === $status)>{{ ucfirst($status) }}</option>@endforeach</select>
<noscript><button class="btn btn-primary">Tampilkan</button></noscript>
</form>
<a class="btn btn-outline-primary" href="{{ route('siteplan-penjualan.index', ['id_lokasi' => $selectedLocation?->id]) }}">Lihat Siteplan</a>
</div></div>
<div class="card"><div class="card-header">Pengaturan Warna</div><div class="card-body">
<form method="POST" action="{{ route('siteplan-status.colors') }}">@csrf @method('PATCH')
@foreach($colors as $status => $color)<label class="mr-3">{{ ucfirst($status) }} <input type="color" name="{{ $status }}" value="{{ old($status, $color) }}" required></label>@endforeach
<button class="btn btn-primary btn-sm">Simpan Warna</button>
</form></div></div>
<div class="card"><div class="card-body">
<p>Status manual berlaku untuk tampilan siteplan dan cetak. Bulan/tahun penjualan wajib untuk Proses dan Sold, serta menjadi sumber grafik penjualan dashboard. Grafik mengikuti status unit terkini.</p>
<div class="table-responsive"><table class="table table-bordered"><thead><tr><th>Nama Cluster</th><th>Blok / Kavling</th><th>Nama Customer</th><th>Status Siteplan</th><th>Bulan Penjualan</th><th>Tahun Penjualan</th><th>Update Manual</th></tr></thead><tbody>
@forelse($units as $unit)
@php($editing = (string) old('unit_id') === (string) $unit->id)
<tr><td>{{ $unit->nama_cluster ?: '-' }}</td><td>{{ $unit->kode_kavling }}</td><td>{{ $unit->customer?->nama_lengkap ?: ($unit->activeBookings->first()?->nama_lengkap ?: '-') }}</td><td>{{ ucfirst(\App\Services\SiteplanColors::status($unit)) }}@if(in_array(\App\Services\SiteplanColors::status($unit), ['proses','sold']) && (!$unit->bulan_penjualan || !$unit->tahun_penjualan))<br><small class="text-warning">Periode belum diisi</small>@endif</td>
<td><select form="unit-{{ $unit->id }}" name="bulan_penjualan" class="form-control form-control-sm" aria-label="Bulan penjualan {{ $unit->kode_kavling }}" style="min-width:120px"><option value="">Pilih bulan</option>@foreach(['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'] as $index=>$month)<option value="{{ $index+1 }}" @selected((int) ($editing ? old('bulan_penjualan') : $unit->bulan_penjualan) === $index+1)>{{ $month }}</option>@endforeach</select></td>
<td><input form="unit-{{ $unit->id }}" name="tahun_penjualan" type="number" min="2000" max="2100" step="1" class="form-control form-control-sm" aria-label="Tahun penjualan {{ $unit->kode_kavling }}" value="{{ $editing ? old('tahun_penjualan') : $unit->tahun_penjualan }}" placeholder="Tahun" style="min-width:100px"></td><td>
<form id="unit-{{ $unit->id }}" method="POST" action="{{ route('siteplan-status.update', $unit->id) }}" class="d-flex">@csrf @method('PATCH')<input type="hidden" name="unit_id" value="{{ $unit->id }}">
<select name="status" class="form-control form-control-sm mr-2" aria-label="Status {{ $unit->kode_kavling }}">
@foreach(['ready', 'proses', 'sold'] as $status)<option value="{{ $status }}" @selected(($editing ? old('status') : \App\Services\SiteplanColors::status($unit)) === $status)>{{ ucfirst($status) }}</option>@endforeach
</select><button class="btn btn-primary btn-sm">Simpan</button></form></td></tr>
@empty<tr><td colspan="7">Tidak ada unit yang sesuai filter.</td></tr>@endforelse
</tbody></table></div></div></div>
</div></section></div>
@endsection
