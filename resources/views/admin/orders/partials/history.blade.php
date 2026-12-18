{{-- Who changed this order, when and why --}}
@if($order->events->isNotEmpty())
    <div class="card p-4 shadow border-0 mt-3">
        <h5 class="fw-bold mb-3"><i class="fas fa-clock-rotate-left text-muted me-2"></i>History</h5>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0" id="order-history">
                <tbody>
                    @foreach($order->events as $event)
                        <tr>
                            <td class="text-muted small text-nowrap">{{ $event->created_at->format('d M, h:i:s A') }}</td>
                            <td>
                                @if($event->type === 'placed')
                                    <strong>Order placed</strong>
                                @elseif($event->type === 'edited')
                                    <strong>Items changed</strong>
                                @else
                                    <span class="text-muted">{{ $event->type === 'payment' ? 'Payment' : 'Status' }}:</span>
                                    {{ \App\Services\Orders\OrderStatus::label((string) $event->from_value, $order->order_type) }}
                                    <i class="fas fa-arrow-right small text-muted mx-1"></i>
                                    <strong>{{ \App\Services\Orders\OrderStatus::label((string) $event->to_value, $order->order_type) }}</strong>
                                @endif
                                @if($event->note)<div class="small text-muted">{{ $event->note }}</div>@endif
                            </td>
                            <td class="text-end small">{{ $event->actor }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
