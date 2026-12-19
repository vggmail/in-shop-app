{{-- Light / Dark / System choice. Behaviour: partials/theme-script. --}}
<div class="px-2 pt-1 pb-2">
    <div class="small fw-semibold mb-2" style="color: var(--app-text-3);" id="theme-switch-label">Appearance</div>
    <div class="theme-switch" role="group" aria-labelledby="theme-switch-label">
        <button type="button" data-theme-value="light" aria-pressed="false" title="Light"><i class="fas fa-sun" aria-hidden="true"></i><span>Light</span></button>
        <button type="button" data-theme-value="dark" aria-pressed="false" title="Dark"><i class="fas fa-moon" aria-hidden="true"></i><span>Dark</span></button>
        <button type="button" data-theme-value="system" aria-pressed="false" title="Follow system setting"><i class="fas fa-desktop" aria-hidden="true"></i><span>System</span></button>
    </div>
</div>
