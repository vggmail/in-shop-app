<div class="d-flex align-items-center gap-2 mb-3">
    <a class="btn btn-sm btn-light border" href="{{ route('leaves.index', ['tab' => $tab, 'year' => $year - 1]) }}" aria-label="Year before"><i class="fas fa-chevron-left"></i></a>
    <strong>{{ $year }}</strong>
    <a class="btn btn-sm btn-light border" href="{{ route('leaves.index', ['tab' => $tab, 'year' => $year + 1]) }}" aria-label="Next year"><i class="fas fa-chevron-right"></i></a>
</div>
