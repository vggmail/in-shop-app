{{-- Live updates + duplicate-submit protection for admin, kitchen and counter screens --}}
@php
    $realtimeConfig = [
        'driver' => config('realtime.driver'),
        'intervals' => config('realtime.intervals'),
        'hiddenFactor' => config('realtime.hidden_factor'),
    ];
@endphp
<script>window.AppRealtimeConfig = {{ Illuminate\Support\Js::from($realtimeConfig) }};</script>
<script src="{{ asset('js/realtime.js') }}?v={{ @filemtime(public_path('js/realtime.js')) }}"></script>
<script src="{{ asset('js/idempotency.js') }}?v={{ @filemtime(public_path('js/idempotency.js')) }}"></script>
