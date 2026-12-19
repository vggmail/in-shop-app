<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Table QR Codes - {{ $tenant->name }}</title>
    <style>
        @page { size: A4; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Inter, 'Segoe UI', Arial, sans-serif; color: #111; background: #f1f5f9; }
        .bar { position: sticky; top: 0; display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 12px 20px; background: #fff; border-bottom: 1px solid #e2e8f0; font-size: 14px; }
        .bar button { border: 0; border-radius: 6px; padding: 8px 18px; background: #111; color: #fff; font-weight: 600; cursor: pointer; }
        .sheet { display: grid; grid-template-columns: repeat(2, 1fr); gap: 6mm; width: 190mm; max-width: 100%; margin: 10mm auto; }
        .qr-card { display: flex; flex-direction: column; align-items: center; justify-content: center; height: 88mm; padding: 4mm; border: 1px dashed #94a3b8; border-radius: 4mm; background: #fff; text-align: center; break-inside: avoid; overflow: hidden; }
        .qr-card .cafe { display: flex; align-items: center; gap: 2mm; font-size: 12pt; font-weight: 700; max-width: 100%; }
        .qr-card .cafe img { height: 8mm; max-width: 20mm; object-fit: contain; }
        .qr-card svg { width: 50mm; height: 50mm; }
        .qr-card .name { font-size: 17pt; font-weight: 800; line-height: 1.1; overflow-wrap: anywhere; }
        .qr-card .hint { font-size: 9.5pt; margin-top: 1mm; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0 auto; } }
    </style>
</head>
<body>
    <div class="bar">
        <span>{{ $cards->count() }} QR {{ Str::plural('code', $cards->count()) }}. Cut along the dashed lines.</span>
        <button type="button" onclick="window.print()">Print</button>
    </div>
    <div class="sheet">
        @foreach($cards as $card)
            <div class="qr-card">
                <div class="cafe">@if($tenant->logo)<img src="{{ asset($tenant->logo) }}" alt="">@endif <span>{{ $tenant->name }}</span></div>
                {!! $card['svg'] !!}
                <div class="name">{{ $card['table']->label }}</div>
                <div class="hint">Scan to see the menu and order</div>
            </div>
        @endforeach
    </div>
</body>
</html>
