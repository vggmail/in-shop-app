<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bill - {{ $label }}</title>
    <style>
        @page { margin: 0; }
        body { font-family: "Courier New", Courier, monospace; width: 80mm; margin: 0 auto; color: #000; background: #fff; font-size: 13px; }
        .box { padding: 4mm; }
        .center { text-align: center; }
        .right { text-align: right; }
        .line { border-top: 1px dashed #333; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 2px 0; vertical-align: top; }
        .shop { font-size: 18px; font-weight: bold; text-transform: uppercase; }
        .total { font-size: 16px; font-weight: bold; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body onload="window.print()">
    <div class="no-print center" style="padding: 10px; background: #f1f1f1;">
        <button onclick="window.print()" style="padding: 10px 20px; font-weight: bold;">PRINT BILL</button>
    </div>
    <div class="box">
        <div class="center">
            <div class="shop">{{ $tenant->name ?? 'Cafe' }}</div>
            @if($tenant?->address)<div style="font-size: 11px;">{{ $tenant->address }}</div>@endif
            @if($tenant?->gst_number)<div style="font-size: 11px;">GST: {{ $tenant->gst_number }}</div>@endif
        </div>
        <div class="line"></div>
        <div class="center" style="font-size: 18px; font-weight: bold;">{{ strtoupper($label) }}</div>
        <div class="center" style="font-size: 11px;">Bill printed {{ now()->format('d-M-Y H:i') }}</div>
        <div class="line"></div>

        @foreach($orders as $order)
            <div style="margin-bottom: 6px;">
                <div>
                    <b>{{ $order->order_number }}</b>
                    @if($order->token_number) · Token #{{ $order->token_number }} @endif
                    <span style="float: right; font-size: 11px;">{{ $order->payment_status === 'Paid' ? 'PAID' : 'TO PAY' }}</span>
                </div>
                <table>
                    @foreach($order->items as $item)
                        <tr>
                            <td>{{ $item->quantity }} x {{ $item->display_name }}@if($item->display_variant) ({{ $item->display_variant }})@endif</td>
                            <td class="right">{{ number_format($item->total, 2) }}</td>
                        </tr>
                    @endforeach
                    @if($order->discount_amount > 0)
                        <tr><td>Discount</td><td class="right">-{{ number_format($order->discount_amount, 2) }}</td></tr>
                    @endif
                    @foreach($order->gstLines() as $gst)
                        <tr><td>{{ $gst['label'] }}</td><td class="right">{{ number_format($gst['amount'], 2) }}</td></tr>
                    @endforeach
                    <tr><td style="font-size: 11px;">{{ $order->status_label }}</td><td class="right fw-bold">{{ number_format($order->grand_total, 2) }}</td></tr>
                </table>
            </div>
        @endforeach

        <div class="line"></div>
        <table>
            <tr><td>Paid so far</td><td class="right">{{ number_format($paid, 2) }}</td></tr>
            <tr class="total"><td>TO PAY</td><td class="right">₹{{ number_format($due, 2) }}</td></tr>
        </table>
        <div class="line"></div>
        <div class="center" style="font-size: 12px; font-weight: bold;">THANK YOU! VISIT AGAIN</div>
    </div>
</body>
</html>
