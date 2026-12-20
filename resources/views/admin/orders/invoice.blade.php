<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt - {{ $order->order_number }}</title>
    <style>
        @page {
            margin: 0;
        }

        body {
            font-family: "Courier New", Courier, monospace;
            width: 80mm;
            margin: 0 auto;
            color: #000;
            background: #fff;
            font-size: 13px;
            line-height: 1.2;
        }

        .invoice-box {
            padding: 4mm;
        }

        .text-center {
            text-align: center;
        }

        .text-right {
            text-align: right;
        }

        .fw-bold {
            font-weight: bold;
        }

        .border-top {
            border-top: 1px dashed #333;
            margin-top: 5px;
            padding-top: 5px;
        }

        .border-bottom {
            border-bottom: 1px dashed #333;
            margin-bottom: 5px;
            padding-bottom: 5px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 2px 5px;
            text-align: left;
            vertical-align: top;
        }

        .shop-name {
            font-size: 18px;
            font-weight: bold;
            text-transform: uppercase;
            margin-bottom: 3px;
            letter-spacing: 1px;
        }

        .shop-info {
            font-size: 11px;
            margin-bottom: 8px;
        }

        @media print {
            .no-print {
                display: none;
            }
        }
    </style>
</head>

<body onload="window.print()">
    <div class="no-print"
        style="text-align:center; padding: 10px; background:#f1f1f1; border-bottom:1px solid #ccc; margin-bottom: 10px;">
        <button onclick="window.print()"
            style="padding: 10px 20px; font-size:16px; cursor:pointer; font-weight: bold;">PRINT RECEIPT</button>
        <button onclick="window.close()" style="padding: 10px 20px; font-size:16px; cursor:pointer;">CLOSE</button>
    </div>
    <div class="invoice-box">
        <div class="text-center border-bottom">
            <div class="shop-name">{{ $tenant_info->name ?? 'FAST FOOD HUB' }}</div>
            <div class="shop-info">
                @if(isset($tenant_info))
                    @if($tenant_info->address) {{ $tenant_info->address }},
                    {{ $tenant_info->city ?? 'NA' }}<br> @endif
                    @if($tenant_info->phone) Tel: {{ $tenant_info->phone }}<br> @endif
                    @if($tenant_info->gst_number) GST: {{ $tenant_info->gst_number }}<br> @endif
                @endif
            </div>

            <div style="font-size: 15px; margin: 5px 0; border: 1px solid #000; padding: 2px;">
                <b>{{ strtoupper($order->order_type) }}</b>
                @if($order->order_type == "Dine-in")
                    - TABLE: <b>{{ $order->table_number }}</b>
                @elseif($order->order_type == "Home Delivery" && $order->delivery_address)
                    <div
                        style="font-size: 11px; font-weight: normal; margin-top: 3px; border-top: 1px dashed #000; padding-top: 3px;">
                        <b>Address:</b> {{ $order->delivery_address }}
                    </div>
                @endif
            </div>
        </div>

        @if($order->token_number)
        <div class="text-center" style="margin: 10px 0; border: 2px solid #000; padding: 5px;">
            <div style="font-size: 14px; font-weight: bold;">TOKEN NUMBER</div>
            <div style="font-size: 32px; font-weight: 900; line-height: 1;">{{ $order->token_number }}</div>
        </div>
        @endif

        <div style="margin: 5px 0; font-size: 11px;">
            <b>Order:</b> {{ $order->order_number }}<br>
            <b>Date:</b> {{ $order->created_at->format("d-M-Y H:i") }}<br>
            <b>Cashier:</b> Admin
        </div>

        <div class="border-top border-bottom">
            <table>
                <thead>
                    <tr style="font-size: 11px;">
                        <th width="40%">Item</th>
                        <th width="10%" class="text-center">Qty</th>
                        <th width="25%" class="text-right">Price</th>
                        <th width="25%" class="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($order->items as $item)
                        <tr>
                            <td style="padding-bottom: 3px;">
                                <span class="fw-bold">{{ strtoupper($item->display_name) }}
                                    {{ $item->display_size ? '- ' . strtoupper($item->display_size) : '' }}</span>
                                @if($item->display_variant)
                                    <br><small>[{{ mb_substr($item->display_variant, 0, 8) }}]</small>
                                @endif
                                @if($item->extras->count() > 0)
                                    <div style="font-size: 9px; margin-top: 1px;">
                                        @foreach($item->extras as $e)
                                            +{{ mb_substr($e->display_name, 0, 10) }}
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="text-center fw-bold">{{ $item->quantity }}</td>
                            <td class="text-right">{{ number_format($item->price, 2) }}</td>
                            <td class="text-right">{{ number_format($item->total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <table>
            <tr>
                <td>Subtotal</td>
                <td class="text-right">{{ number_format($order->total_amount, 2) }}</td>
            </tr>
            @if($order->discount_amount > 0)
                <tr>
                    <td>Discount</td>
                    <td class="text-right">-{{ number_format($order->discount_amount, 2) }}</td>
                </tr>
            @endif
            @foreach($order->gstLines() as $gst)
                <tr>
                    <td>{{ $gst['label'] }}</td>
                    <td class="text-right">{{ number_format($gst['amount'], 2) }}</td>
                </tr>
            @endforeach
            <tr class="fw-bold fs-6">
                <td style="font-size: 16px; padding-top: 5px;">TOTAL</td>
                <td class="text-right" style="font-size: 16px; padding-top: 5px;">
                    ₹{{ number_format($order->grand_total, 2) }}</td>
            </tr>
            <tr>
                <td style="padding-top: 5px; font-size: 11px;">Payment:</td>
                <td class="text-right" style="padding-top: 5px; font-size: 11px;">
                    {{ strtoupper($order->payment_method) }} ({{ strtoupper($order->payment_status) }})
                </td>
            </tr>
        </table>

        @if($order->note)
            <div class="border-top" style="margin-top: 5px; padding-top: 5px;">
                <b>NOTE:</b> {{ $order->note }}
            </div>
        @endif

        <div class="text-center border-top" style="margin-top: 10px; padding-top: 10px;">
            <p style="margin: 0; font-size:12px; font-weight: bold;">THANK YOU! ENJOY YOUR MEAL</p>
            <p style="margin: 3px 0; font-size:10px;">Please visit again.</p>
        </div>
    </div>
</body>

</html>