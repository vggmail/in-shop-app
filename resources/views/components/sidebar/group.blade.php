{{--
    Collapsible sidebar group. "active" = one of its pages is open: the group
    starts expanded and its icon is highlighted (also when the sidebar is collapsed).
--}}
@props(['id', 'icon', 'label', 'active' => false])
<div class="sb-group">
    <button type="button"
            class="sb-link sb-toggle {{ $active ? 'has-active' : 'collapsed' }}"
            data-bs-toggle="collapse"
            data-bs-target="#{{ $id }}"
            aria-expanded="{{ $active ? 'true' : 'false' }}"
            aria-controls="{{ $id }}"
            data-title="{{ $label }}">
        <i class="sb-icon {{ $icon }}" aria-hidden="true"></i>
        <span class="sb-label">{{ $label }}</span>
        <i class="sb-chevron fas fa-chevron-down" aria-hidden="true"></i>
    </button>
    <div class="collapse sb-sub {{ $active ? 'show' : '' }}" id="{{ $id }}" data-has-active="{{ $active ? '1' : '0' }}">
        <div class="sb-sub-inner">
            {{ $slot }}
        </div>
    </div>
</div>
