{{-- $days: date => figures, $total --}}
@php $m = fn ($v) => $v ? number_format($v, 2) : '-'; @endphp
<div class="table-responsive">
    <table class="table table-hover align-middle mb-0 small text-nowrap" id="sales-days">
        <thead class="bg-light">
            <tr>
                <th rowspan="2" class="align-bottom">Date</th>
                <th colspan="7" class="text-center border-start">Orders placed that day</th>
                <th colspan="5" class="text-center border-start">Money that day (₹)</th>
            </tr>
            <tr>
                <th class="text-end border-start">Orders</th><th class="text-end">Order value</th><th class="text-end">Discount</th><th class="text-end">Net sales</th><th class="text-end">GST</th><th class="text-end">Still to collect</th><th class="text-end">Cancelled</th>
                <th class="text-end border-start">Cash</th><th class="text-end">UPI</th><th class="text-end">Other</th><th class="text-end">Collected</th><th class="text-end">Refunded</th>
            </tr>
        </thead>
        <tbody>
        @foreach($days as $date => $d)
            <tr>
                <td>{{ \Carbon\Carbon::parse($date)->format('D, d M Y') }}</td>
                <td class="text-end border-start">{{ $d['orders'] ?: '-' }}</td><td class="text-end">{{ $m($d['gross']) }}</td><td class="text-end">{{ $m($d['discount']) }}</td>
                <td class="text-end fw-bold">{{ $m($d['net']) }}</td><td class="text-end">{{ $m($d['tax']) }}</td><td class="text-end {{ $d['pending'] ? 'text-danger' : '' }}">{{ $m($d['pending']) }}</td>
                <td class="text-end" title="₹{{ number_format($d['cancelled_value'], 2) }}">{{ $d['cancelled'] ?: '-' }}</td>
                <td class="text-end border-start">{{ $m($d['cash']) }}</td><td class="text-end">{{ $m($d['upi']) }}</td><td class="text-end">{{ $m($d['other']) }}</td>
                <td class="text-end fw-bold">{{ $m($d['collected']) }}</td><td class="text-end">{{ $m($d['refunded']) }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot class="fw-bold">
            <tr>
                <td>Total</td>
                <td class="text-end border-start">{{ (int) $total['orders'] }}</td><td class="text-end">{{ $m($total['gross']) }}</td><td class="text-end">{{ $m($total['discount']) }}</td><td class="text-end">{{ $m($total['net']) }}</td><td class="text-end">{{ $m($total['tax']) }}</td>
                <td class="text-end">{{ $m($total['pending']) }}</td><td class="text-end">{{ (int) $total['cancelled'] ?: '-' }}</td>
                <td class="text-end border-start">{{ $m($total['cash']) }}</td><td class="text-end">{{ $m($total['upi']) }}</td><td class="text-end">{{ $m($total['other']) }}</td><td class="text-end">{{ $m($total['collected']) }}</td><td class="text-end">{{ $m($total['refunded']) }}</td>
            </tr>
        </tfoot>
    </table>
</div>
<p class="text-muted small mb-0 mt-2">Net sales = order value less discount and without GST; cancelled and refunded orders do not count. Net sales + GST = what the customers were billed. Collected is counted on the day the money came in, and includes the GST.</p>
