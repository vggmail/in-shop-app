{{-- Ingredients at or below their minimum, for people who manage the stock. Shown on the dashboard. --}}
@if(auth()->user()->can('inventory.manage') && \App\Models\Tenant::menuOpen('inventory'))
@php $lowStock = \App\Models\Ingredient::low()->orderBy('name')->get(['id', 'name', 'unit', 'stock_quantity']); @endphp
@if($lowStock->isNotEmpty())
<div class="alert alert-warning d-flex align-items-center gap-3 mb-4 no-print" id="low-stock-alert">
    <i class="fas fa-exclamation-triangle"></i>
    <div class="small flex-grow-1">
        <strong>Low stock:</strong>
        {{ $lowStock->take(8)->map(fn ($i) => $i->name.' ('.(float) $i->stock_quantity.' '.$i->unit.')')->implode(', ') }}@if($lowStock->count() > 8) and {{ $lowStock->count() - 8 }} more @endif
    </div>
    <a href="{{ route('ingredients.index') }}" class="btn btn-sm btn-dark text-nowrap">Open stock</a>
</div>
@endif
@endif
