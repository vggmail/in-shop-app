@php
    $reportTabs = [
        'classic' => ['Standard View', route('reports.index', ['tab' => 'classic'])],
        'analytics' => ['Advanced Analytics ✨', route('reports.index', ['tab' => 'analytics'])],
        'daily' => ['Day-wise', route('reports.daily')],
        'weekly' => ['Week-wise', route('reports.weekly')],
    ];
    $current = $tab ?? 'classic';
@endphp
<div class="d-flex flex-wrap shadow-sm rounded-4 bg-white p-1" id="report-tabs">
    @foreach($reportTabs as $key => [$label, $url])
        <a href="{{ $url }}" @if($current === $key) aria-current="page" @endif class="btn rounded-pill px-3 {{ $current === $key ? 'btn-primary text-white' : 'btn-white text-muted' }}">{{ $label }}</a>
    @endforeach
</div>
