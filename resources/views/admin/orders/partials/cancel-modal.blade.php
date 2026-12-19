{{-- Needs $order and $id (of the modal). The button that opens it is on the page. --}}
@php
    $paidOnline = $order->payments()->where('method', 'PayU')->where('status', 'Paid')->first();
    $returnStock = \App\Services\Orders\OrderWorkflow::returnsStock($order);
@endphp
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}Label" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="{{ route('orders.cancelOrder', $order->id) }}" method="POST" class="modal-content border-0 shadow-lg">
            @csrf
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title text-white" id="{{ $id }}Label"><i class="fas fa-exclamation-triangle me-2"></i>Cancel {{ $order->order_number }}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">Cancel this order for <strong>{{ $order->customer->name ?? 'Guest' }}</strong> worth <strong>₹{{ number_format($order->grand_total, 2) }}</strong>?</p>
                @if($paidOnline)
                    <div class="alert alert-info border-0 small">
                        <i class="fas fa-undo-alt me-1"></i> Paid via <strong>PayU</strong>: a refund of <strong>₹{{ number_format($paidOnline->amount, 2) }}</strong> will be started automatically.
                    </div>
                @elseif($order->payment_status === 'Paid')
                    <div class="alert alert-warning border-0 small">
                        <i class="fas fa-info-circle me-1"></i> Already paid ({{ $order->payment_method }}): give <strong>₹{{ number_format($order->grand_total, 2) }}</strong> back to the customer yourself.
                    </div>
                @endif
                <label class="form-label small fw-bold" for="{{ $id }}Reason">Reason <span class="text-muted fw-normal">(optional)</span></label>
                <input type="text" class="form-control mb-3" name="reason" id="{{ $id }}Reason" maxlength="200" placeholder="e.g. Customer changed their mind">
                <input type="hidden" name="return_stock" value="0">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="return_stock" value="1" id="{{ $id }}Stock" @checked($returnStock)>
                    <label class="form-check-label" for="{{ $id }}Stock">Put the items back into stock
                        <span class="d-block small text-muted">Untick it if the food was already made.</span></label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Keep Order</button>
                <button type="submit" class="btn btn-danger"><i class="fas fa-ban me-1"></i> {{ $paidOnline ? 'Cancel & Refund' : 'Cancel Order' }}</button>
            </div>
        </form>
    </div>
</div>
