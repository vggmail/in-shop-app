{{-- $items: the items that can be in the cart --}}
<script src="{{ asset('js/gst.js') }}?v={{ @filemtime(public_path('js/gst.js')) }}"></script>
<script>AppGst.rules = {{ Js::from(app(\App\Services\Orders\Gst::class)->forScreen($items)) }};</script>
