{{-- The tables with their open orders; also sent by tables.poll to refresh the screen --}}
@php $canReserve = auth()->user()->canAny(['pos.use', 'tables.manage']); @endphp
@forelse($sections as $section => $tiles)
    <div class="table-section floor-section border-top" data-section="{{ $section }}">
        <div class="section-title">{{ $section }}</div>
        <div class="table-grid">
            @foreach($tiles as $t)
                @php $order = $t['orders']->last(); @endphp
                <div class="table-box {{ $t['state'] }}">
                    @menu('pos')
                        <a href="{{ route('pos.index', ['table' => $t['name']]) }}" class="table-link" title="New order for {{ $t['label'] }}">{{ $t['label'] }}</a>
                    @else
                        <span class="table-link">{{ $t['label'] }}</span>
                    @endmenu
                    @if($order)
                        @if($t['orders']->count() > 1)
                            <div class="table-token">{{ $t['orders']->count() }} orders</div>
                        @else
                            <div class="table-token {{ $order->token_number ? '' : 'token-na' }}">T #{{ $order->token_number ?? 'N/A' }}</div>
                        @endif
                        <div class="table-time">{{ $t['orders']->first()->created_at->diffForHumans() }}</div>
                        <div class="table-amount">₹{{ number_format($t['total'], 0) }}</div>
                        @can('orders.view')
                            <div class="table-actions table-actions-always">
                                <a href="{{ route('orders.invoice', $order->id) }}" target="_blank" title="Print Bill" aria-label="Print bill of {{ $t['label'] }}"><i class="fas fa-print"></i></a>
                                <a href="{{ $t['orders']->count() > 1 && $t['table'] && \App\Models\Tenant::menuOpen('orders') ? route('orders.index', ['table_id' => $t['table']->id]) : route('orders.show', $order->id) }}" title="View Details" aria-label="View orders of {{ $t['label'] }}"><i class="fas fa-eye"></i></a>
                            </div>
                        @endcan
                    @elseif($t['state'] === 'reserved')
                        <div class="table-time text-truncate w-100 text-center px-2" title="{{ $t['table']->reserved_for }}">{{ $t['table']->reserved_for ?: 'Reserved' }}</div>
                        @if($canReserve)
                            <div class="table-actions table-actions-always">
                                <button type="button" onclick="reserveTable({{ $t['table']->id }}, 0)" title="End reservation" aria-label="End reservation of {{ $t['label'] }}"><i class="fas fa-calendar-xmark"></i></button>
                            </div>
                        @endif
                    @else
                        <div class="table-time"><i class="fas fa-user-group me-1"></i>{{ $t['table']->seats }}</div>
                        @if($canReserve)
                            <div class="table-actions">
                                <button type="button" onclick="openReserve({{ $t['table']->id }})" title="Reserve" aria-label="Reserve {{ $t['label'] }}"><i class="fas fa-calendar-check"></i></button>
                            </div>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@empty
    <div class="text-center text-muted py-5">
        <i class="fas fa-chair fa-3x opacity-25 mb-3 d-block"></i>
        No tables yet. @if(auth()->user()->can('tables.manage') && \App\Models\Tenant::menuOpen('tables'))<a href="{{ route('tables.manage') }}">Add your tables</a>@endif
    </div>
@endforelse
