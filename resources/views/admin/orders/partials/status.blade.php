{{-- Status of an order: a list of the steps that may follow, or only a badge --}}
@php
    $next = array_diff(\App\Services\Orders\OrderStatus::next($order->status), ['Cancelled', 'Payment Failed']);
    $label = fn ($status) => \App\Services\Orders\OrderStatus::label($status, $order->order_type);
    $color = \App\Services\Orders\OrderStatus::color($order->status);
@endphp
@if($next && auth()->user()->can('orders.update_status'))
    <form action="{{ route('orders.updateStatus', $order->id) }}" method="POST">
        @csrf
        <select name="status" class="form-select form-select-sm fw-bold {{ $color }}" onchange="this.form.submit()" aria-label="Status of {{ $order->order_number }}">
            <option value="" selected disabled>{{ $label($order->status) }}</option>
            @foreach($next as $status)
                <option value="{{ $status }}">{{ $label($status) }}</option>
            @endforeach
        </select>
    </form>
@else
    <span class="badge {{ $color }} py-2 px-3">{{ $label($order->status) }}</span>
@endif
