@props(['items'])
{{-- Veg / Non-Veg ticks: show or hide everything that has a data-food attribute. Only when the menu has both. --}}
@php [$veg, $other] = [$items->contains('food_type', 'veg'), $items->whereIn('food_type', ['non_veg', 'egg'])->isNotEmpty()]; @endphp
@if($veg && $other)
<div {{ $attributes->merge(['class' => 'd-flex align-items-center gap-3']) }} id="food-filter" role="group" aria-label="Food type">
    @foreach(['veg' => 'Veg', 'non_veg' => 'Non-Veg'] as $type => $label)
        <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" value="{{ $type }}" id="food-filter-{{ $type }}">
            <label class="form-check-label text-nowrap small fw-bold" for="food-filter-{{ $type }}"><x-food-mark :type="$type" class="me-1" />{{ $label }}</label>
        </div>
    @endforeach
</div>
<style>.food-filtered { display: none !important; }</style>
<script>
    // No tick or both ticks: everything. Egg counts as Non-Veg.
    document.getElementById('food-filter').addEventListener('change', function () {
        const on = [...this.querySelectorAll(':checked')].map(box => box.value);
        document.querySelectorAll('[data-food]').forEach(tile => {
            const type = tile.dataset.food === 'egg' ? 'non_veg' : tile.dataset.food;
            tile.classList.toggle('food-filtered', on.length === 1 && type !== on[0]);
        });
    });
</script>
@endif
