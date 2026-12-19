    {{-- Pictures for product images, cloned by script. data-art matches the keys in Tenant::ITEM_LOADERS / ITEM_PLACEHOLDERS. --}}
    <template id="item-loaders">
        <svg class="item-loader" data-art="cloche" viewBox="0 0 120 96" aria-hidden="true">
            <ellipse class="il-shadow" cx="60" cy="84" rx="40" ry="4"/>
            <path d="M38 68q2-12 12-10q5-9 14-3q10-5 12 4q8 1 7 9z" fill="#E8912D"/><path d="M50 60q6-6 13-3q-3 6-13 3z" fill="#4E9B47"/><circle cx="71" cy="61" r="4" fill="#D8342B"/>
            <path class="il-steam" d="M76 56q-4-5 0-10t0-10"/><path class="il-steam s2" d="M86 58q-4-5 0-10t0-10"/><path class="il-steam s3" d="M96 60q-4-5 0-10t0-10"/>
            <g class="il-dome"><circle class="il-brand-dark" cx="60" cy="28" r="4.5"/><path class="il-brand" d="M25 68a35 35 0 0 1 70 0z"/><path class="il-brand-dark" d="M78 38a35 35 0 0 1 17 30h-13q2-18-4-30z"/><path d="M34 60q3-15 16-20" fill="none" stroke="#fff" stroke-opacity=".75" stroke-width="3.4" stroke-linecap="round"/></g>
            <rect x="14" y="68" width="92" height="7" rx="3.5" fill="#3A3A44"/><rect x="14" y="68" width="92" height="2.6" rx="1.3" fill="#6B6B78"/>
        </svg>
        <svg class="item-loader" data-art="pan" viewBox="0 0 120 96" aria-hidden="true">
            <path class="il-flame" d="M38 94q-7-6 0-16q7 10 0 16z"/><path class="il-flame f2" d="M52 94q-9-8 0-19q9 11 0 19z"/><path class="il-flame f3" d="M66 94q-7-6 0-16q7 10 0 16z"/>
            <circle class="il-toss" cx="42" cy="54" r="6.5" fill="#D8342B"/>
            <path class="il-toss t2" d="M55 50q8-5 12 2q-2 8-10 7q4-4-2-9z" fill="#4E9B47"/>
            <rect class="il-toss t3" x="47" y="50" width="10" height="10" rx="2" fill="#FFF3D6" stroke="#E3B04B" stroke-width="1.6"/>
            <circle class="il-toss t2" cx="33" cy="56" r="4.6" fill="none" stroke="#A34B8C" stroke-width="2.6"/>
            <g class="il-pan"><rect class="il-brand-dark" x="76" y="55.5" width="38" height="6.5" rx="3.25" transform="rotate(-13 76 62)"/><path d="M22 57h60l-5 14q-1.5 4-6 4H33q-4.5 0-6-4z" fill="#3A3A44"/><path d="M68 57h14l-5 14q-1.5 4-6 4h-8q5-6 5-18z" fill="#26262D"/><rect x="20" y="55" width="64" height="4.6" rx="2.3" fill="#6B6B78"/></g>
        </svg>
        <svg class="item-loader" data-art="burger" viewBox="0 0 120 96" aria-hidden="true">
            <ellipse class="il-shadow" cx="60" cy="88" rx="38" ry="4"/>
            <g class="il-layer"><path d="M28 74h64v3q0 9-9 9H37q-9 0-9-9z" fill="#E09A45"/><path d="M76 74h16v3q0 9-9 9h-9q3-5 2-12z" fill="#C67F2E"/></g>
            <g class="il-layer l2"><rect x="25" y="64" width="70" height="11" rx="5.5" fill="#6B3420"/><rect x="31" y="66" width="36" height="2.4" rx="1.2" fill="#93513A"/></g>
            <g class="il-layer l3"><path d="M27 59h66l-12 6-8 7-9-7z" fill="#FFC531"/></g>
            <g class="il-layer l4"><path d="M24 56q4-6 9 0t9 0 9 0 9 0 9 0 9 0 9 0 9 0q0 6-4.5 5T82 60t-9 1-9 0-9 0-9 0-9 0-8 0-5-5z" fill="#5BAA4A"/></g>
            <g class="il-layer l5"><path d="M28 55q0-27 32-27t32 27z" fill="#EBA94F"/><path d="M76 31q16 6 16 24H78q4-14-2-24z" fill="#D48F38"/><g fill="#FFF3D6"><ellipse cx="46" cy="40" rx="2.8" ry="1.7"/><ellipse cx="59" cy="35" rx="2.8" ry="1.7"/><ellipse cx="71" cy="42" rx="2.8" ry="1.7"/><ellipse cx="56" cy="46" rx="2.8" ry="1.7"/></g></g>
        </svg>
    </template>

    <!-- Placeholders for items without a photo (or whose photo failed to load) -->
    <template id="item-placeholders">
        <svg class="item-ph" data-art="plate" viewBox="0 0 120 96" aria-hidden="true">
            <circle class="p-soft" cx="60" cy="51" r="30"/><circle class="p-white" cx="60" cy="48" r="30"/><circle class="p-soft" cx="60" cy="48" r="20"/>
            <path class="p-line" d="M10 26v11a6 6 0 0 0 12 0V26M16 26v45"/><path class="p-line" d="M102 71V26q9 6 8 24h-8"/>
        </svg>
        <svg class="item-ph" data-art="hat" viewBox="0 0 120 96" aria-hidden="true">
            <path class="p-white" d="M40 64V51a15 15 0 1 1 5-28a16 16 0 0 1 30 0a15 15 0 1 1 5 28v13z"/><path class="p-line" d="M40 64V51a15 15 0 1 1 5-28a16 16 0 0 1 30 0a15 15 0 1 1 5 28v13z"/>
            <path class="p-line" d="M52 46v9M60 43v12M68 46v9"/><rect class="p-fill" x="38.500" y="68" width="43" height="10" rx="4"/>
        </svg>
        <svg class="item-ph" data-art="bowl" viewBox="0 0 120 96" aria-hidden="true">
            <path class="p-line" d="M46 34q-4-5 0-10t0-10M60 34q-4-5 0-10t0-10M74 34q-4-5 0-10t0-10"/>
            <path class="p-soft" d="M32 46q4-9 14-5q6-7 15-2q10-5 16 2q9-2 11 5z"/>
            <path class="p-fill" d="M26 50h68q-1 24-22 30H48q-21-6-22-30z"/><rect class="p-white" x="21" y="45" width="78" height="7" rx="3.500"/><path class="p-line" d="M50 85h20"/>
        </svg>
    </template>
