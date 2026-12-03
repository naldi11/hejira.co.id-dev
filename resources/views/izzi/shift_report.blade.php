@php
    $n = fn ($v) => number_format((int) $v, 0, '.', ',');
    $s = $report['shift'];
    $address = trim((string) ($branch?->address ?? ''));
    $closed = $s['status'] !== 'open';
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Laporan Laci #{{ $s['id'] }}</title>
<style>
    /* Thermal 58 mm roll, same type scale as the Izzi sales receipt (izzi/receipt.blade.php). */
    @page { size: 58mm auto; margin: 0; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; background: #fff; }
    body { font-family: Arial, "Liberation Sans", Helvetica, sans-serif; color: #111; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .paper { width: 58mm; margin: 0 auto; padding: 7mm 0 6mm; font-size: 2.2mm; line-height: 3mm; }
    .head { text-align: center; padding: 0 2mm; }
    .store { font-size: 2.55mm; font-weight: 700; letter-spacing: .1mm; }
    .addr { white-space: pre-line; }
    .title { margin-top: 1.4mm; font-weight: 700; letter-spacing: .2mm; }
    .sep { border: 0; border-top: .25mm dashed #888; margin: 1.6mm 4mm .9mm 5.8mm; }
    .body { padding: 0 4mm 0 5.8mm; }
    .info { display: grid; grid-template-columns: 11mm 1.3mm 1fr; }
    .info .v { overflow-wrap: anywhere; }
    .label { font-weight: 700; margin-bottom: .6mm; }
    .row { display: flex; justify-content: space-between; gap: 1.5mm; }
    .row > :first-child { flex: 1; min-width: 0; overflow-wrap: anywhere; }
    .row > :last-child { text-align: right; white-space: nowrap; }
    .sub { padding-left: 2mm; }
    .small { font-size: 1.9mm; }
    .bold { font-weight: 700; }
    .grand { font-weight: 700; font-size: 2.35mm; }
    .sign { display: flex; justify-content: space-between; margin-top: 7mm; text-align: center; }
    .sign div { width: 45%; }
    .sign .line { border-top: .25mm solid #555; margin-top: 9mm; padding-top: .6mm; }
    .foot { text-align: center; margin-top: 3mm; font-size: 1.9mm; }
    .actions { text-align: center; margin: 12px 0; font-family: system-ui, sans-serif; }
    .actions button { padding: 8px 16px; border: 0; border-radius: 8px; background: #f59e0b; color: #fff; font-weight: 600; cursor: pointer; }
    @media screen { body { background: #f3f4f6; } .paper { background: #fff; box-shadow: 0 1px 6px rgba(0,0,0,.15); margin-top: 16px; zoom: 1.6; } }
    @media print { .actions { display: none; } }
</style>
</head>
<body>
<div class="paper">
    <div class="head">
        <div class="store">{{ $title }}</div>
        @if($address !== '')<div class="addr">{{ $address }}</div>@endif
        <div class="title">LAPORAN LACI KASIR</div>
    </div>

    <hr class="sep">

    <div class="body">
        <div class="info">
            <span>Shift</span><span>:</span><span class="v">#{{ $s['id'] }} {{ $closed ? '' : '(AKTIF)' }}</span>
            <span>Cabang</span><span>:</span><span class="v">{{ $s['branch'] }}</span>
            <span>Kasir</span><span>:</span><span class="v">{{ $s['cashier'] }}</span>
            <span>Buka</span><span>:</span><span class="v">{{ $s['opened'] }}</span>
            <span>Tutup</span><span>:</span><span class="v">{{ $s['closed'] ?? '-' }}</span>
        </div>
    </div>

    <hr class="sep">

    <div class="body">
        <div class="label">PENJUALAN</div>
        <div class="row"><span>Transaksi</span><span>{{ $n($s['transactions']) }}</span></div>
        <div class="row"><span>Subtotal</span><span>{{ $n($s['subtotal']) }}</span></div>
        <div class="row"><span>Diskon</span><span>-{{ $n($s['discount']) }}</span></div>
        @if($s['cancelled'] > 0)<div class="row"><span>Pembatalan</span><span>-{{ $n($s['cancelled']) }}</span></div>@endif
        <div class="row grand"><span>OMSET BERSIH</span><span>{{ $n($s['net_total']) }}</span></div>
    </div>

    <hr class="sep">

    <div class="body">
        <div class="label">PER METODE BAYAR</div>
        @foreach($report['methods'] as $m)
            <div class="row"><span>{{ $m['label'] }} ({{ $m['transactions'] }})</span><span>{{ $n($m['total']) }}</span></div>
        @endforeach
        <div class="row bold"><span>Non Tunai</span><span>{{ $n($s['non_cash']) }}</span></div>
    </div>

    <hr class="sep">

    <div class="body">
        <div class="label">UANG LACI (TUNAI)</div>
        <div class="row"><span>Modal awal</span><span>{{ $n($s['starting_cash']) }}</span></div>
        <div class="row"><span>Penjualan tunai</span><span>+{{ $n($s['cash']) }}</span></div>
        <div class="row"><span>Pengeluaran</span><span>-{{ $n($s['expenses']) }}</span></div>
        @foreach($report['expenses'] as $e)
            <div class="row sub small"><span>{{ $e['description'] }}</span><span>{{ $n($e['amount']) }}</span></div>
        @endforeach
        <div class="row bold"><span>Perkiraan</span><span>{{ $n($s['expected_cash']) }}</span></div>
        @if($closed)
            <div class="row"><span>Uang fisik</span><span>{{ $n($s['actual_cash']) }}</span></div>
            <div class="row grand"><span>SELISIH</span><span>{{ ($s['discrepancy'] ?? 0) > 0 ? '+' : '' }}{{ $n($s['discrepancy']) }}</span></div>
        @else
            <div class="row small"><span>Laci belum ditutup</span><span></span></div>
        @endif
        @if($s['note'])<div class="small" style="margin-top:1mm">Catatan: {{ $s['note'] }}</div>@endif
    </div>

    <hr class="sep">

    <div class="body">
        <div class="label">MENU TERJUAL</div>
        @forelse($report['menus'] as $m)
            <div class="row"><span>{{ $m['net_quantity'] }} x {{ $m['name'] }}</span><span>{{ $n($m['revenue']) }}</span></div>
            @if($m['cancelled'])<div class="sub small">batal {{ $m['cancelled'] }}</div>@endif
        @empty
            <div class="small">Belum ada penjualan.</div>
        @endforelse
        @if($report['heavy_quantity'] > 0)
            <div class="row bold" style="margin-top:1mm"><span>Insentif menu berat ({{ $report['heavy_quantity'] }} porsi)</span><span>{{ $n($report['incentive']) }}</span></div>
        @endif
    </div>

    @if(count($report['cancellations']))
        <hr class="sep">
        <div class="body">
            <div class="label">PEMBATALAN</div>
            @foreach($report['cancellations'] as $c)
                <div class="row small"><span>{{ $c['number'] }} · {{ $c['items'] }}</span><span>{{ $n($c['refund']) }}</span></div>
            @endforeach
        </div>
    @endif

    <hr class="sep">

    <div class="body">
        <div class="sign">
            <div>Kasir<div class="line">{{ $s['cashier'] }}</div></div>
            <div>Diterima<div class="line">&nbsp;</div></div>
        </div>
        <div class="foot">Dicetak {{ $printedAt }} WIB</div>
    </div>
</div>
<div class="actions"><button type="button" onclick="window.print()">Cetak laporan laci</button></div>
@if(request()->boolean('print'))<script>window.addEventListener('load', () => window.print());</script>@endif
</body>
</html>
