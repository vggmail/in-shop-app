<?php

/*
 * Live updates (new orders, kitchen and counter screens, order badge).
 *
 * driver "polling" works on shared hosting (cPanel): screens ask the server
 * every few seconds and get "304 Not Modified" when nothing changed. A
 * WebSocket driver (Reverb / Pusher) can be added later on a VPS without
 * changing the screens; they all go through public/js/realtime.js.
 */
return [
    'driver' => env('REALTIME_DRIVER', 'polling'),

    // Seconds between checks, per screen
    'intervals' => [
        'orders-badge' => (int) env('REALTIME_ORDERS_INTERVAL', 5),
        'kds' => (int) env('REALTIME_KDS_INTERVAL', 5),
        'cds' => (int) env('REALTIME_CDS_INTERVAL', 5),
        'order' => (int) env('REALTIME_ORDER_INTERVAL', 5), // the customer's own order
        'tables' => (int) env('REALTIME_TABLES_INTERVAL', 5),
        'dashboard' => (int) env('REALTIME_DASHBOARD_INTERVAL', 10), // today's income
    ],

    // While a tab is in the background it polls this many times slower
    'hidden_factor' => 3,
];
