@extends("layouts.admin")
@section("content")

{{-- Flash messages --}}
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show shadow-sm border-0 mb-3" role="alert">
        <i class="fas fa-check-circle me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif
@if(session('warning'))
    <div class="alert alert-warning alert-dismissible fade show shadow-sm border-0 mb-3" role="alert">
        <i class="fas fa-exclamation-triangle me-2"></i>{{ session('warning') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif
@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0 mb-3" role="alert">
        <i class="fas fa-times-circle me-2"></i>{{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif

    <div class="card p-4 shadow border-0">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="mb-0">
                <i class="fas fa-receipt text-muted me-2"></i>
                @if($order->token_number)
                    <span class="badge bg-warning text-dark me-2">Token #{{ $order->token_number }}</span>
                @endif
                Order: {{ $order->order_number }}
            </h2>
            <div class="d-flex gap-2">
                @if($tenant->whatsapp_number && $order->customer)
                    @php
                        $message = "Hello " . $order->customer->name . "! Your order #" . $order->order_number . " from " . $tenant->name . " for ₹" . number_format($order->grand_total, 2) . " is now " . $order->status . ".";
                        $wa_link = "https://wa.me/" . ($order->customer->phone ?? '') . "?text=" . urlencode($message);
                    @endphp
                    <a href="{{ $wa_link }}" target="_blank" class="btn btn-success"><i class="fab fa-whatsapp"></i> Send on WhatsApp</a>
                @endif
                <a href="{{ route("orders.invoice", $order->id) }}" target="_blank" class="btn btn-dark"><i
                        class="fas fa-print"></i> Print Receipt</a>

                @if(!in_array($order->status, ['Cancelled', 'Completed']))
                    @can('orders.cancel')
                    <button type="button" class="btn btn-danger"
                            data-bs-toggle="modal" data-bs-target="#cancelOrderModal">
                        <i class="fas fa-times-circle"></i> Cancel Order
                    </button>
                    @endcan
                @else
                    <span class="badge bg-{{ $order->status === 'Cancelled' ? 'danger' : 'success' }} py-2 px-3 fs-6">
                        <i class="fas fa-{{ $order->status === 'Cancelled' ? 'ban' : 'check-circle' }}"></i>
                        {{ $order->status }}
                    </span>
                @endif
            </div>
        </div>


        <div class="row mb-4 bg-light p-3 rounded">
            <div class="col-md-4 border-end">
                <h5 class="fw-bold mb-3 text-secondary">Dining Details</h5>
                <p class="mb-1"><strong>Type:</strong>
                    @if($order->order_type == "Takeaway")
                        <span class="badge bg-secondary py-1 px-3"><i class="fas fa-shopping-bag"></i> Takeaway</span>
                    @elseif($order->order_type == "Home Delivery" || $order->order_type == "Delivery")
                        <span class="badge bg-danger py-1 px-3 shadow-sm"><i class="fas fa-motorcycle"></i> Home Delivery</span>
                    @else
                        <span class="badge bg-primary py-1 px-3"><i class="fas fa-chair"></i> Dine-In</span> (Table:
                        <strong>{{ $order->table_number }}</strong>)
                    @endif
                </p>
                @if(($order->order_type == "Home Delivery" || $order->order_type == "Delivery") && $order->delivery_address)
                    <div class="mt-3 p-2 border border-danger border-opacity-25 rounded bg-white">
                        <p class="mb-1 small fw-bold text-danger"><i class="fas fa-map-marker-alt"></i> DELIVERY ADDRESS:</p>
                        <p class="mb-0 small fw-bold">{{ $order->delivery_address }}</p>
                    </div>
                @endif
                <p class="mb-0"><strong>Status:</strong>
                <div class="d-inline-block mt-2">@include('admin.orders.partials.status')</div>
                </p>
            </div>
            <div class="col-md-4 border-end ps-4">
                <h5 class="fw-bold mb-3 text-secondary">Payment Info</h5>
                <p class="mb-1"><strong>Time:</strong> <i class="far fa-clock"></i>
                    {{ $order->created_at->format('Y-m-d h:i A') }}</p>
                <p class="mb-1"><strong>Method:</strong> {{ $order->payment_method }}</p>
                <p class="mb-0"><strong>Status:</strong>
                <form action="{{ route('orders.updateStatus', $order->id) }}" method="POST"
                    class="d-inline-flex align-items-center mt-2">
                    @csrf
                    <select name="payment_status" @disabled(! auth()->user()->can('payments.collect'))
                        class="form-select form-select-sm {{ $order->payment_status == 'Paid' ? 'bg-success' : ($order->payment_status == 'Refunded' ? 'bg-warning' : 'bg-danger') }} text-white fw-bold"
                        onchange="this.form.submit()">
                        <option value="Paid" {{ $order->payment_status == 'Paid' ? 'selected' : '' }}>Paid</option>
                        <option value="Pending" {{ $order->payment_status == 'Pending' ? 'selected' : '' }}>Pending</option>
                        <option value="Refunded" {{ $order->payment_status == 'Refunded' ? 'selected' : '' }}>Refunded</option>
                    </select>
                    @php $refundedPayment = $order->payments()->where('status','Refunded')->first(); @endphp
                    @if($refundedPayment)
                        <div class="mt-2 p-2 bg-warning bg-opacity-10 border border-warning rounded small">
                            <i class="fas fa-undo-alt text-warning"></i>
                            <strong>Refund ₹{{ number_format($refundedPayment->refund_amount ?? $refundedPayment->amount, 2) }}</strong>
                            — Status: <span class="badge bg-warning text-dark">{{ $refundedPayment->refund_status ?? 'Initiated' }}</span>
                            @if($refundedPayment->refund_id)
                                <br><span class="text-muted">Refund ID: {{ $refundedPayment->refund_id }}</span>
                            @endif
                        </div>
                    @endif
                </form>
                </p>
            </div>
            <div class="col-md-4 ps-4">
                <h5 class="fw-bold mb-3 text-secondary">Order Note</h5>
                <div class="p-2 border rounded bg-white text-danger fw-bold fst-italic shadow-sm" style="min-height: 60px;">
                    {{ $order->note ?: "No special instructions" }}
                </div>
            </div>
        </div>

        <table class="table table-hover">
            <thead class="table-dark">
                <tr>
                    <th>Item Description</th>
                    <th class="text-center">Rate</th>
                    <th class="text-center">Qty</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($order->items as $item)
                    <tr>
                        <td class="align-middle">
                            <span class="fw-bold fs-6">{{ $item->display_name }}
                                {{ $item->display_size ? '- ' . $item->display_size : '' }}</span>
                            @if($item->display_variant)
                                <span class="badge bg-secondary ms-2">{{ $item->display_variant }}</span>
                            @endif

                            @if($item->extras->count() > 0)
                                <div class="mt-1 small text-muted">
                                    <i class="fas fa-plus text-success fs-2xs"></i>
                                    @foreach($item->extras as $e)
                                        {{ $e->display_name }}
                                        (+₹{{ number_format($e->price, 2) }}){{ !$loop->last ? ', ' : '' }}
                                    @endforeach
                                </div>
                            @endif
                        </td>
                        <td class="text-center align-middle">₹{{ number_format($item->price, 2) }}</td>
                        <td class="text-center align-middle"><span
                                class="badge bg-light text-dark fs-6">{{ $item->quantity }}</span></td>
                        <td class="text-end align-middle fw-bold">₹{{ number_format($item->total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="border-top-0">
                <tr>
                    <td colspan="3" class="text-end border-0 pb-0 pt-3 text-muted fw-bold">Subtotal:</td>
                    <td class="text-end border-0 pb-0 pt-3 fw-bold">₹{{ number_format($order->total_amount, 2) }}</td>
                </tr>
                <tr>
                    <td colspan="3" class="text-end border-0 pb-1 pt-1 text-danger">Discount:</td>
                    <td class="text-end border-0 pb-1 pt-1 text-danger">-₹{{ number_format($order->discount_amount, 2) }}
                    </td>
                </tr>
                @foreach($order->gstLines() as $gst)
                <tr>
                    <td colspan="3" class="text-end border-0 pb-1 pt-1 text-muted">{{ $gst['label'] }}:</td>
                    <td class="text-end border-0 pb-1 pt-1">₹{{ number_format($gst['amount'], 2) }}</td>
                </tr>
                @endforeach
                <tr>
                    <td colspan="3" class="text-end border-top-0 fs-4 fw-bold pb-3">Grand Total:</td>
                    <td class="text-end border-top-0 fs-4 text-success fw-bold pb-3">
                        ₹{{ number_format($order->grand_total, 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

@if($canEditItems)
    <div class="card p-4 shadow border-0 mt-4" id="staff-items">
        <h5 class="fw-bold mb-2"><i class="fas fa-pen text-muted me-2"></i>Change items</h5>
        <p class="small text-muted mb-3">Quantity 0 removes an item. The stock, the bill and the history change with it. Only what is added has to be in stock. A paid order cannot be changed: cancel it and make a new one.</p>
        <form action="{{ route('orders.items', $order->id) }}" method="POST">
            @csrf
            <table class="table align-middle mb-3">
                <tbody>
                @foreach($order->items as $item)
                    <tr>
                        <td>{{ $item->display_name }} {{ $item->display_variant ? '- '.$item->display_variant : '' }}</td>
                        <td class="text-end" style="width: 140px;">
                            <input type="number" min="0" max="999" name="items[{{ $item->id }}]" value="{{ $item->quantity }}" class="form-control form-control-sm text-center" aria-label="Quantity of {{ $item->display_name }}">
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Save items</button>
        </form>
    </div>
@endif

@include('admin.orders.partials.history')

@if(!in_array($order->status, ['Cancelled', 'Completed']) && auth()->user()->can('orders.cancel'))
    @include('admin.orders.partials.cancel-modal', ['id' => 'cancelOrderModal'])
@endif
@endsection