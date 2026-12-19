        /* ─── RESTRO ITEM LOADERS (cloche / pan / burger, the cafe picks one in Store Settings) ─── */
        .food-img.skeleton { background: var(--brand-50); animation: none; }
        .item-loader { position: absolute; inset: 0; width: 100%; height: 100%; padding: 3%; opacity: 0; transition: opacity .35s; pointer-events: none; }
        .food-img.skeleton .item-loader { opacity: 1; }
        .item-loader .il-brand { fill: var(--brand); }
        .item-loader .il-brand-dark { fill: var(--brand-600); }
        .item-loader .il-shadow { fill: rgba(var(--brand-rgb), .18); }
        .item-loader * { transform-box: fill-box; animation-play-state: paused; }
        .item-loader.run * { animation-play-state: running; }
        /* Cloche */
        .il-dome { transform-origin: 0% 100%; animation: il-dome 2.6s cubic-bezier(.5,0,.2,1) infinite; }
        .il-steam { opacity: 0; fill: none; stroke: var(--brand); stroke-width: 2.6; stroke-linecap: round; animation: il-steam 2.6s ease-out infinite; }
        .il-steam.s2 { animation-delay: .15s; } .il-steam.s3 { animation-delay: .3s; }
        @keyframes il-dome { 0%, 12%, 92%, 100% { transform: none; } 38%, 68% { transform: rotate(-26deg); } }
        @keyframes il-steam { 0%, 28% { opacity: 0; transform: translateY(6px); } 48% { opacity: .75; } 78%, 100% { opacity: 0; transform: translateY(-16px); } }
        /* Pan */
        .il-pan { transform-origin: 20% 60%; animation: il-pan 1.3s ease-in-out infinite; }
        .il-toss { transform-origin: center; animation: il-toss 1.3s cubic-bezier(.3,0,.7,1) infinite; }
        .il-toss.t2 { animation-name: il-toss2; } .il-toss.t3 { animation-name: il-toss3; }
        .il-flame { fill: #F28A1E; transform-origin: 50% 100%; animation: il-flame .5s ease-in-out infinite alternate; }
        .il-flame.f2 { animation-delay: -.25s; } .il-flame.f3 { animation-delay: -.4s; }
        @keyframes il-pan { 0%, 60%, 100% { transform: none; } 14% { transform: rotate(3deg); } 30% { transform: translateY(-4px) rotate(-7deg); } }
        @keyframes il-toss { 0%, 16%, 88%, 100% { transform: none; } 50% { transform: translateY(-36px) rotate(200deg); } 87% { transform: rotate(360deg); } }
        @keyframes il-toss2 { 0%, 18%, 92%, 100% { transform: none; } 54% { transform: translate(4px,-27px) rotate(-190deg); } 91% { transform: rotate(-360deg); } }
        @keyframes il-toss3 { 0%, 14%, 84%, 100% { transform: none; } 48% { transform: translate(-4px,-31px) rotate(170deg); } 83% { transform: rotate(360deg); } }
        @keyframes il-flame { from { transform: scaleY(.7); } to { transform: scaleY(1.12); } }
        /* Burger */
        .il-layer { animation: il-layer 2.8s ease-in infinite backwards; }
        .il-layer.l2 { animation-delay: .17s; } .il-layer.l3 { animation-delay: .34s; } .il-layer.l4 { animation-delay: .51s; } .il-layer.l5 { animation-delay: .68s; }
        @keyframes il-layer { 0% { opacity: 0; transform: translateY(-34px); } 4% { opacity: 1; } 13% { transform: none; } 17% { transform: translateY(-3px); } 21%, 70% { opacity: 1; transform: none; } 80%, 100% { opacity: 0; transform: none; } }
        @media (prefers-reduced-motion: reduce) { .item-loader * { animation: none !important; } }

        /* ─── NO-PHOTO PLACEHOLDERS (plate / chef hat / bowl, the cafe picks one in Store Settings) ─── */
        .food-img.no-photo { background: var(--brand-50); }
        .item-ph { position: absolute; inset: 0; width: 100%; height: 100%; padding: 6%; pointer-events: none; }
        .item-ph .p-fill { fill: rgba(var(--brand-rgb), .5); }
        .item-ph .p-soft { fill: rgba(var(--brand-rgb), .2); }
        .item-ph .p-line { fill: none; stroke: rgba(var(--brand-rgb), .5); stroke-width: 3; stroke-linecap: round; stroke-linejoin: round; }
        .item-ph .p-white { fill: #fff; }
