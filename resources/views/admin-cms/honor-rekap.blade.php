@php
    use Illuminate\Support\Carbon;
    $rp = fn ($n) => 'Rp'.number_format((int) $n, 0, ',', '.');
    $tgl = fn ($d) => $d ? Carbon::parse($d)->format('d/m/Y') : '-';
    $bulan = Carbon::parse($periode.'-01')->locale('id')->translatedFormat('F Y');
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Rekap honor mitra {{ $bulan }}</title>
<style>
  body{font:13px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;color:#16181d;background:#fff;margin:24px auto;max-width:1080px;padding:0 16px}
  header{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;border-bottom:2px solid #16181d;padding-bottom:12px}
  h1{font-size:18px;margin:0}h2{font-size:14px;margin:0}p{margin:4px 0 0;color:#5b616e}
  section{margin-top:22px;break-inside:avoid}.kiri{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap}
  .geser{overflow-x:auto}table{width:100%;border-collapse:collapse;margin-top:8px;font-size:12px}
  th,td{text-align:left;padding:6px 8px;border-bottom:1px solid #dfe2e8;vertical-align:top}th{font-weight:600;color:#5b616e}
  .n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}tfoot td{font-weight:600;border-bottom:0}a{color:inherit}
  button{font:inherit;padding:6px 14px;border:1px solid #16181d;border-radius:4px;background:#fff;cursor:pointer}
  @media print{body{margin:0;max-width:none;padding:0}button{display:none}@page{size:A4 landscape;margin:12mm}}
</style>
</head>
<body>
<header>
  <div><h1>Rekap honor mitra, {{ $bulan }}</h1>
  <p>{{ $batch->count() }} pencairan, total {{ $rp($batch->sum(fn ($l) => $l->first()->total)) }}. Dicetak {{ now()->format('d/m/Y H.i') }}.</p></div>
  <button type="button" id="cetak">Cetak</button>
</header>
@forelse ($batch as $no => $l)
@php($b = $l->first())
<section>
  <div class="kiri"><div><h2>{{ $b->nama_mitra }}</h2><p>ID mitra {{ $b->mitra_id ?? 'sudah dihapus' }}, batch {{ $no }}, {{ $b->jumlah }} {{ $b->jenis === 'r' ? 'laporan riset' : 'artikel' }}</p></div>
  <p>{{ $b->status === 'dibayar' ? 'Ditransfer '.$tgl($b->tanggal_transfer) : 'Belum ditransfer, target '.$tgl($b->target_transfer) }}<br>Bukti: {{ $b->bukti_ref ?: ($b->bukti_path ? 'file terlampir di dashboard' : '-') }}</p></div>
  <div class="geser"><table>
    <thead><tr><th>Judul</th><th class="n">Nilai</th><th>Disetujui</th><th>Tayang</th><th class="n">Honor mutu</th><th class="n">Pembaca</th><th class="n">Dana pembaca</th><th class="n">Honor</th></tr></thead>
    <tbody>
    @foreach ($l as $n)
      <tr><td>@if ($n->url)<a href="{{ url($n->url) }}">{{ $n->judul }}</a><br><small>{{ url($n->url) }}</small>@else{{ $n->judul }}@endif</td><td class="n">{{ $n->kualitas ?? '-' }}</td><td>{{ $tgl($n->disetujui_at) }}</td><td>{{ $tgl($n->terbit_at) }}</td><td class="n">{{ $n->honor_mutu === null ? '-' : $rp($n->honor_mutu) }}</td><td class="n">@forelse ($n->pembaca as $x)<div>{{ Carbon::parse($x['periode'].'-01')->locale('id')->translatedFormat('M Y') }}: {{ number_format($x['pembaca'], 0, ',', '.') }}</div>@empty-@endforelse</td><td class="n">{{ $n->honor_pembaca ? $rp($n->honor_pembaca) : '-' }}</td><td class="n">{{ $rp($n->honor) }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr><td colspan="7">Total</td><td class="n">{{ $rp($b->total) }}</td></tr></tfoot>
  </table></div>
</section>
@empty
<section><p>Belum ada pencairan di bulan ini.</p></section>
@endforelse
<script>document.getElementById('cetak').onclick = () => print();</script>
</body>
</html>
