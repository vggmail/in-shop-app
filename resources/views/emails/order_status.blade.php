<x-mail::message>
# Order Status Update

Hello {{ $order->customer->name ?? 'Valued Customer' }},

We wanted to let you know that the status of your order **#{{ $order->order_number }}** has changed.

**New Status:** {{ $order->status_label }}

@if($order->status == 'Pending')
We have received your order and will start on it shortly.
@elseif($order->status == 'Preparing')
We are now preparing your order with fresh ingredients.
@elseif($order->status == 'Served')
Great news! Your delicious meal is out for delivery.
@elseif($order->status == 'Completed')
Your order has been successfully delivered. We hope you enjoy it!
@endif

**Order Summary:**
@foreach($order->items as $item)
- {{ $item->quantity }}x {{ $item->display_name }}
@endforeach

<x-mail::button :url="route('home')">
Visit Our Store
</x-mail::button>

Thanks,<br>
{{ $tenant->name ?? config('app.name') }}
</x-mail::message>
