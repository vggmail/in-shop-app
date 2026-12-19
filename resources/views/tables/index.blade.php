@extends("layouts.admin")
@section('page_title', 'Counter Display')
@section('header_title', 'Counter Display')

@section("styles")
<style>
    /* Table View Styles */
    .table-view-container { background: var(--app-surface); border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.03); overflow: hidden; }
    
    /* Sub Header */
    .table-subheader {
        padding: 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        border-bottom: 1px solid var(--app-border);
    }
    .table-view-title { font-size: var(--fs-3xl); font-weight: 700; color: var(--app-text-1); }
    .delivery-btns .btn { border-radius: 6px; font-weight: 600; font-size: var(--fs-base); padding: 6px 20px; border: none; margin-left: 10px; color: white; background: var(--accent-color); transition: 0.2s; }
    .delivery-btns .btn:hover { background: var(--app-primary-hover); transform: translateY(-1px); }
    
    /* Counter Clock */
    .counter-clock {
        color: var(--app-text-1);
        padding: 5px 15px;
        font-family: 'Inter', sans-serif;
        font-weight: 800;
        font-size: var(--fs-4xl);
        display: flex;
        flex-direction: column;
        align-items: center;
        line-height: 1;
    }
    .clock-time { letter-spacing: 1px; }
    
    /* Filters Bar */
    .table-filters {
        padding: 15px 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
        background: var(--app-bg);
        border-bottom: 1px solid var(--app-border);
    }
    .filter-btn { background: var(--accent-color); color: white; border-radius: 6px; font-weight: 600; padding: 6px 14px; border: none; font-size: var(--fs-md); display: flex; align-items: center; gap: 6px; transition: 0.2s; }
    .filter-btn:hover { background: var(--app-primary-hover); color: white; }
    
    .status-legend { display: flex; gap: 15px; align-items: center; font-size: var(--fs-sm); font-weight: 600; color: var(--app-text-3); }
    .status-dot { width: 12px; height: 12px; border-radius: 50%; display: inline-block; margin-right: 5px; }
    .status-toggle { background: var(--app-surface-3); color: var(--app-text-3); padding: 4px 12px; border-radius: 15px; border: none; font-weight: 600; font-size: var(--fs-sm); display: flex; align-items: center; gap: 6px; }
    
    /* Floor Plan */
    .floor-plan-select { font-size: var(--fs-md); border: 1px solid var(--app-border); border-radius: 6px; padding: 4px 8px; background: var(--app-surface); font-weight: 600; color: var(--app-text-2); outline: none; }
    
    /* Table Grid */
    .table-section { padding: 20px; }
    .section-title { font-weight: 700; color: var(--app-text-1); margin-bottom: 15px; font-size: var(--fs-xl); display: flex; align-items: center; }
    .section-title::before { content: ""; display: inline-block; width: 4px; height: 18px; background: var(--accent-color); border-radius: 4px; margin-right: 8px; }
    
    .table-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
        gap: 15px;
    }
    .table-box {
        border-radius: 12px;
        min-height: 112px;
        padding: 8px 4px;
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        font-weight: 700;
        font-size: var(--fs-lg);
        cursor: pointer;
        position: relative;
        color: var(--app-text-2);
        border: 2px dashed var(--app-border-strong);
        transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        background: var(--app-bg);
        text-decoration: none;
    }
    .table-box:hover { transform: translateY(-4px); box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1); border-color: #94a3b8; color: var(--app-text-1); }
    
    /* Status Colors */
    .table-box.running { background: #bae6fd; border: 2px solid #7dd3fc; border-style: solid; }
    .table-box.printed { background: #bbf7d0; border: 2px solid #86efac; border-style: solid; }
    .table-box.paid { background: #fef08a; border: 2px solid #fde047; border-style: solid; }
    .table-box.kot { background: #fef08a; border: 2px solid #fde047; border-style: solid; }
    /* Status tiles keep their pastel colours in both themes, so their text stays dark */
    .table-box.reserved { background: #ddd6fe; border: 2px solid #c4b5fd; }
    .table-box.running, .table-box.printed, .table-box.paid, .table-box.kot, .table-box.reserved { color: #1e293b; }
    .table-box:is(.running, .printed, .paid, .reserved) .table-time { color: #475569; }
    /* The whole tile opens the POS for this table; the small buttons lie on top of it */
    .table-link { color: inherit; text-decoration: none; text-align: center; overflow-wrap: anywhere; padding: 0 6px; }
    .table-link::after { content: ""; position: absolute; inset: 0; border-radius: 12px; }
    .table-box:has(.table-actions-always) { padding-bottom: 36px; }
    .table-box .table-actions { z-index: 1; }
    .table-actions button { border: 0; background: none; padding: 0; line-height: 1; }
    .table-box:focus-within .table-actions { opacity: 1; }
    @media (hover: none) { .table-box .table-actions { opacity: 1; } }
    
    .table-actions {
        position: absolute;
        bottom: 8px;
        display: flex;
        gap: 8px;
        background: rgba(255, 255, 255, 0.9);
        padding: 4px 8px;
        border-radius: 12px;
        box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        opacity: 0;
        transition: opacity 0.2s;
        backdrop-filter: blur(4px);
    }
    .table-box:hover .table-actions { opacity: 1; }
    .table-actions i { font-size: var(--fs-md); color: #334155; cursor: pointer; transition: 0.2s; }
    .table-actions i:hover { color: var(--accent-color); transform: scale(1.1); }
    .table-actions-always { opacity: 1; }
    
    .table-time {
        font-size: var(--fs-2xs);
        color: var(--app-text-3);
        margin-top: 4px;
        font-weight: 500;
    }
    .table-amount {
        font-size: var(--fs-sm);
        color: #ef4444;
        font-weight: 800;
        margin-top: 2px;
    }
    .table-token {
        font-size: var(--fs-2xs);
        font-weight: 700;
        margin-top: 4px;
        padding: 2px 6px;
        border-radius: 4px;
        background: var(--app-surface-2);
        color: var(--app-text-2);
    }
    .token-na {
        background: var(--app-danger-muted);
        color: var(--app-danger-text);
    }
</style>
@endsection

@section("content")
@php $canReserve = auth()->user()->canAny(['pos.use', 'tables.manage']); @endphp

<div class="table-view-container mb-4">
    <!-- Sub Header -->
    <div class="table-subheader">
        <div class="table-view-title"><i class="fas fa-th-large text-danger me-2"></i>Counter Display</div>
        
        <div class="counter-clock mx-auto d-none d-md-flex">
            <div class="clock-time" id="digitalClock">00:00:00</div>
        </div>

        <div class="delivery-btns d-flex align-items-center">
            <a href="javascript:void(0)" onclick="location.reload()" class="text-muted me-3 text-decoration-none transition" title="Refresh"><i class="fas fa-sync-alt"></i></a>
            <a href="javascript:void(0)" onclick="toggleFullScreen()" class="text-muted me-3 text-decoration-none transition" id="fullscreenBtn" title="Fullscreen"><i class="fas fa-expand fa-lg"></i></a>
            @menu('pos')
            <a href="{{ route('pos.index') }}?type=Delivery" class="btn"><i class="fas fa-motorcycle me-1"></i> Delivery</a>
            <a href="{{ route('pos.index') }}?type=Takeaway" class="btn"><i class="fas fa-walking me-1"></i> Take Away</a>
            @endmenu
        </div>
    </div>

    <!-- Filters -->
    <div class="table-filters">
        <div class="d-flex gap-2">
            @if($canReserve)
                <button type="button" class="filter-btn" onclick="openReserve()"><i class="fas fa-calendar-check fa-sm"></i> Reservation</button>
            @endif
            @if(auth()->user()->can('tables.manage') && \App\Models\Tenant::menuOpen('tables'))
                <a class="filter-btn text-decoration-none" href="{{ route('tables.manage') }}" target="_blank"><i class="fas fa-qrcode fa-sm"></i> Contactless</a>
            @endif
        </div>
        <div class="status-legend d-none d-lg-flex">
            <div><span class="status-dot bg-light border"></span> Blank</div>
            <div><span class="status-dot bg-info"></span> Running</div>
            <div><span class="status-dot bg-success"></span> Preparing / Ready</div>
            <div><span class="status-dot bg-warning"></span> Paid</div>
            <div><span class="status-dot" style="background: #c4b5fd;"></span> Reserved</div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="small fw-bold text-muted fs-sm">Floor Plan</span>
            <select class="floor-plan-select" id="floorPlanSelect">
                <option value="all">All Layouts</option>
                @foreach($sections->keys() as $section)
                    <option value="{{ $section }}">{{ $section }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <!-- Table Sections -->
    <div id="tableBoard">@include('tables.board')</div>
</div>

@if($canReserve)
<div class="modal fade" id="reserveModal" tabindex="-1" aria-labelledby="reserveTitle">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form class="modal-content border-0 shadow-lg" id="reserveForm">
            <div class="modal-header border-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold" id="reserveTitle">Reserve a Table</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <label class="small fw-bold text-muted text-uppercase mb-1" for="reserveTable">Table</label>
                <select class="form-select mb-3" id="reserveTable" required></select>
                <label class="small fw-bold text-muted text-uppercase mb-1" for="reserveFor">For (optional)</label>
                <input type="text" class="form-control" id="reserveFor" maxlength="100" placeholder="e.g. Sharma, 8 pm, 4 people">
            </div>
            <div class="modal-footer border-0 pt-0 px-4 pb-4">
                <button type="submit" class="btn btn-primary w-100">Reserve</button>
            </div>
        </form>
    </div>
</div>
@endif

@endsection

@section("scripts")
<script>
    const board = document.getElementById('tableBoard');
    const floorSelect = document.getElementById('floorPlanSelect');

    // Floor Plan Filtering
    function showSections() {
        board.querySelectorAll('.floor-section').forEach(section => {
            section.style.display = floorSelect.value === 'all' || section.dataset.section === floorSelect.value ? '' : 'none';
        });
    }
    floorSelect.addEventListener('change', showSections);

    // Only the tables are refreshed, and only when something changed
    const feed = AppRealtime.subscribe('tables', {
        url: @json(route('tables.poll', [], false)),
        onData: data => { board.innerHTML = data.html; showSections(); }
    });

    function openReserve(id = null) {
        const free = [...board.querySelectorAll('.table-box.blank [onclick^="openReserve("]')]
            .map(b => [b.getAttribute('onclick').match(/\d+/)[0], b.closest('.table-box').querySelector('.table-link').textContent + ' · ' + b.closest('.floor-section').dataset.section]);
        if (!free.length) return showToast('info', 'No free table', 'Every table is occupied or reserved.');
        $('#reserveTable').empty().append(free.map(([value, text]) => new Option(text, value)));
        if (id) $('#reserveTable').val(id);
        $('#reserveFor').val('');
        bootstrap.Modal.getOrCreateInstance('#reserveModal').show();
    }

    async function reserveTable(id, reserved, reservedFor = '') {
        try {
            const response = await fetch(`${@json(route('tables.index', [], false))}/${id}/reserve`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify({ reserved, reserved_for: reservedFor })
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            feed.refresh();
            return true;
        } catch (error) {
            showAlert('error', 'Not saved', 'Please check your connection, reload the page and try again.');
        }
    }

    $('#reserveForm').on('submit', async function (e) {
        e.preventDefault();
        const button = $(this).find('[type=submit]').prop('disabled', true);
        if (await reserveTable($('#reserveTable').val(), 1, $('#reserveFor').val())) bootstrap.Modal.getInstance('#reserveModal').hide();
        button.prop('disabled', false);
    });

    function toggleFullScreen() {
        if (!document.fullscreenElement) {
            document.documentElement.requestFullscreen().catch(err => {
                showToast('error', 'Error', `Error attempting to enable full-screen mode: ${err.message} (${err.name})`);
            });
            document.getElementById('fullscreenBtn').innerHTML = '<i class="fas fa-compress fa-lg"></i>';
        } else {
            if (document.exitFullscreen) {
                document.exitFullscreen();
                document.getElementById('fullscreenBtn').innerHTML = '<i class="fas fa-expand fa-lg"></i>';
            }
        }
    }

    // Listen for fullscreen change events to update icon
    document.addEventListener('fullscreenchange', () => {
        if (!document.fullscreenElement) {
            document.getElementById('fullscreenBtn').innerHTML = '<i class="fas fa-expand fa-lg"></i>';
        }
    });

    function updateClock() {
        const now = new Date();
        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        const seconds = String(now.getSeconds()).padStart(2, '0');
        
        const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        
        const dayName = days[now.getDay()];
        document.getElementById('digitalClock').textContent = `${hours}:${minutes}:${seconds}`;
    }
    
    setInterval(updateClock, 1000);
    updateClock();
</script>
@endsection
