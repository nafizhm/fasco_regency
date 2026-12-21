<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap KPR</title>
    <style>
        @page { margin: 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #222; }
        h1 { text-align: center; font-size: 16px; margin: 0 0 16px; }
        .filters { margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; margin-bottom: 18px; }
        th, td { border: 1px solid #777; padding: 6px 4px; text-align: center; vertical-align: middle; overflow-wrap: break-word; }
        th { background: #e7f1f4; }
        .bank-heading { background: #b9dfe8; font-size: 13px; padding: 9px; }
        .notes { white-space: pre-line; text-align: left; }
        .marked { color: #c00; font-weight: bold; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    <h1>DATA USER KPR NAUFAL GROUP</h1>
    <div class="filters">Bank: {{ $bank ?: 'Semua Bank' }} @if($q !== '') | Pencarian: {{ $q }} @endif</div>
    @forelse($groups as $group)
        <table>
            <colgroup><col style="width:5%"><col style="width:20%"><col style="width:8%"><col style="width:10%"><col style="width:10%"><col style="width:10%"><col style="width:25%"><col style="width:12%"></colgroup>
            <thead>
                <tr><th colspan="8" class="bank-heading">USER KPR {{ $group }}</th></tr>
                <tr><th>NO</th><th>USER</th><th>BLOK</th><th>BOOKING</th><th>ITJ</th><th>TGL MSK</th><th>KET</th><th>PERUMAHAN</th></tr>
            </thead>
            <tbody>
                @forelse($items->get($group, collect()) as $item)
                    <tr class="{{ $item->tandai_merah ? 'marked' : '' }}">
                        <td>{{ $loop->iteration }}</td><td>{{ $item->nama_user }}</td><td>{{ $item->blok ?: '-' }}</td>
                        @foreach(['tanggal_booking', 'tanggal_itj', 'tanggal_masuk'] as $field)
                            <td>{{ $item->$field ? \Carbon\Carbon::parse($item->$field)->format('d/m/Y') : '-' }}</td>
                        @endforeach
                        <td class="notes">{{ $item->keterangan ?: '-' }}</td><td>{{ $item->perumahan }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8">Belum ada data KPR {{ $group }} sesuai filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    @empty
        <p>Belum ada data rekap KPR sesuai filter.</p>
    @endforelse
</body>
</html>
