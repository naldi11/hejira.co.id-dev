@php
    $n = fn ($v) => number_format((int) $v, 0, '.', ',');
    $isCash = $sale->payment_type === 'cash';
    $subtotal = (int) ($sale->subtotal ?? $sale->total);
    $discount = (int) ($sale->discount ?? 0);
    $cash = $isCash ? (int) $sale->amount_paid : 0;
    $nonCash = $isCash ? 0 : (int) $sale->total;
    $change = $isCash ? max(0, (int) $sale->amount_paid - (int) $sale->total) : 0;
    $portions = collect($lines)->sum('quantity');
    $cancelled = (int) $sale->total - (int) $sale->net_total;
    $address = trim((string) ($branch?->address ?? ''));
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $sale->number }}</title>
<style>
    /* Thermal 58 mm roll. Sizes and positions are measured from the reference receipt:
       body text ~2.2 mm high on a 3 mm line, text starts 5.8 mm from the left edge,
       the colon of the header block sits at 15.2 mm, amounts end at 43 mm,
       and the totals block is indented to 9.3 mm. */
    @page { size: 58mm auto; margin: 0; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; background: #fff; }
    body { font-family: Arial, "Liberation Sans", Helvetica, sans-serif; color: #111; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .paper { width: 58mm; margin: 0 auto; padding: 7mm 0 6mm; font-size: 2.2mm; line-height: 3mm; }
    .head { text-align: center; padding: 0 2mm; }
    .store { font-size: 2.55mm; font-weight: 700; letter-spacing: .1mm; }
    .addr { white-space: pre-line; }
    .sep { border: 0; border-top: .25mm dashed #888; margin: 1.6mm 12.5mm .9mm 5.8mm; }
    .body { padding: 0 15mm 0 5.8mm; }
    .info { display: grid; grid-template-columns: 9.4mm 1.3mm 1fr; margin-right: -12mm; }
    .info .v { overflow-wrap: anywhere; }
    .order { margin-bottom: 1.2mm; }
    .row { display: flex; justify-content: space-between; gap: 1.5mm; }
    .row > :first-child { flex: 1; min-width: 0; overflow-wrap: anywhere; }
    .row > :last-child { text-align: right; white-space: nowrap; }
    .void { font-size: 1.9mm; font-style: italic; }
    .count { text-align: center; margin: .4mm -15mm 0 -5.8mm; padding-left: 4mm; }
    .totals { padding-left: 3.5mm; }
    .sub-sep { border: 0; border-top: .25mm dashed #aaa; margin: 1mm -2.5mm 1.6mm 3.7mm; }
    .grand { font-weight: 700; font-size: 2.35mm; margin-bottom: 2.6mm; }
    .method { margin: 4mm 0 0 -.5mm; text-transform: uppercase; }
    .ref { margin: 1mm 0 0 -.5mm; }
    .thanks { text-align: center; margin-top: 1.4mm; padding-left: 4mm; }
    .thanks.gap { margin-top: 4mm; }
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
        <div>Telp. {{ $branch?->phone ?: '-' }} - Fax -</div>
    </div>

    <hr class="sep">

    <div class="body">
        <div class="info">
            <span>No #</span><span>:</span><span class="v">{{ $sale->number }}</span>
            <span>Kasir</span><span>:</span><span class="v">{{ $sale->actor_name }}</span>
            <span>Tanggal</span><span>:</span><span class="v">{{ $printedAt }}</span>
            <span>No Meja</span><span>:</span><span class="v">{{ $sale->table_number }}</span>
            <span>Nama</span><span>:</span><span class="v">{{ $sale->customer_name ?: 'Umum' }}</span>
        </div>
    </div>

    <hr class="sep">

    <div class="body">
        <div class="order">{{ $channel }}</div>
        @foreach($lines as $line)
            <div>{{ $line['quantity'] }} x @ {{ $n($line['price']) }}</div>
            <div class="row"><span>{{ $line['menu_name'] }}</span><span>{{ $n($line['quantity'] * $line['price']) }}</span></div>
            @if($line['cancelled_quantity'])<div class="void">Batal {{ $line['cancelled_quantity'] }} porsi</div>@endif
        @endforeach
        <div class="count">Total Menu {{ $portions }}</div>
    </div>

    <hr class="sep">

    <div class="body">
        <div class="totals">
            <div class="row"><span>SUBTOTAL</span><span>{{ $n($subtotal) }}</span></div>
            <div class="row"><span>DISKON</span><span>{{ $n($discount) }}</span></div>
        </div>
        <hr class="sub-sep">
        <div class="totals">
            <div class="row grand"><span>TOTAL</span><span>{{ $n($sale->total) }}</span></div>
            <div class="row"><span>TUNAI</span><span>{{ $n($cash) }}</span></div>
            <div class="row"><span>NON TUNAI</span><span>{{ $n($nonCash) }}</span></div>
            <div class="row"><span>KEMBALI</span><span>{{ $n($change) }}</span></div>
            @if($cancelled > 0)
                <div class="row void"><span>PEMBATALAN</span><span>-{{ $n($cancelled) }}</span></div>
                <div class="row void"><span>TOTAL BERSIH</span><span>{{ $n($sale->net_total) }}</span></div>
            @endif
        </div>
        @unless($isCash)
            <div class="method">{{ $paymentLabel }}</div>
            @if($sale->payment_reference)<div class="ref">{{ $sale->payment_reference }}</div>@endif
        @endunless
    </div>

    <div class="thanks{{ $isCash ? ' gap' : '' }}">{{ $footer }}</div>
</div>
<div class="actions"><button type="button" onclick="window.print()">Cetak struk</button></div>
@if(request()->boolean('print'))<script>window.addEventListener('load', () => window.print());</script>@endif
</body>
</html>
