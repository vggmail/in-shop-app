<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\Mail;
try {
    echo "Sending test email to vikash.phpdev@gmail.com...\n";
    Mail::raw('SMTP test email from script', function($m) {
        $m->to('vikash.phpdev@gmail.com')->subject('Test SMTP');
    });
    echo "SUCCESS\n";
} catch (\Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
