<h4>RINCIAN BIAYA ADDENDUM</h4>
<table border="1" cellpadding="5" cellspacing="0" width="100%">
    <thead><tr style="background-color:#d3ece6;font-weight:bold"><th width="8%" align="center">No</th><th width="67%">Keterangan</th><th width="25%" align="right">Nominal</th></tr></thead>
    <tbody>
        @foreach($addendum as $bill)
        <tr><td width="8%" align="center">{{ $loop->iteration }}</td><td width="67%">{{ $bill->deskripsi ?: $bill->kategori?->kategori }}</td><td width="25%" align="right">Rp. {{ number_format($bill->nominal, 0, ',', '.') }}</td></tr>
        @endforeach
        <tr style="font-weight:bold"><td colspan="2" width="75%">TOTAL BIAYA ADDENDUM</td><td width="25%" align="right">Rp. {{ number_format($addendum->sum('nominal'), 0, ',', '.') }}</td></tr>
    </tbody>
</table>
