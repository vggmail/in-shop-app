<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

// Force port 587 and tls encryption
config([
    'mail.mailers.smtp.port' => 587,
    'mail.mailers.smtp.encryption' => 'tls',
]);

echo "Active Mail Config (587 TLS):\n";
echo "Mailer: " . config('mail.default') . "\n";
echo "Host: " . config('mail.mailers.smtp.host') . "\n";
echo "Port: " . config('mail.mailers.smtp.port') . "\n";
echo "Username: " . config('mail.mailers.smtp.username') . "\n";
echo "Password: " . config('mail.mailers.smtp.password') . "\n";
echo "Encryption: " . config('mail.mailers.smtp.encryption') . "\n";
echo "From Address: " . config('mail.from.address') . "\n";

use Illuminate\Support\Facades\Mail;
try {
    echo "\nSending email via Port 587 TLS...\n";
    Mail::raw('SMTP test email via Port 587 TLS', function($m) {
        $m->to('vikash.phpdev@gmail.com')->subject('SMTP Test 587 TLS');
    });
    echo "Facade reported SUCCESS\n";
} catch (\Exception $e) {
    echo "Facade reported ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}
