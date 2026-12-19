<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

// Force an invalid password
config(['mail.mailers.smtp.password' => 'definitely_wrong_password_12345']);

echo "Active Mail Config (Modified Password):\n";
echo "Mailer: " . config('mail.default') . "\n";
echo "Host: " . config('mail.mailers.smtp.host') . "\n";
echo "Port: " . config('mail.mailers.smtp.port') . "\n";
echo "Username: " . config('mail.mailers.smtp.username') . "\n";
echo "Password: " . config('mail.mailers.smtp.password') . "\n";
echo "Encryption: " . config('mail.mailers.smtp.encryption') . "\n";
echo "From Address: " . config('mail.from.address') . "\n";

use Illuminate\Support\Facades\Mail;
try {
    echo "\nSending email with WRONG password...\n";
    Mail::raw('SMTP debug test email with wrong password', function($m) {
        $m->to('vikash.phpdev@gmail.com')->subject('SMTP Debug Test Wrong Password');
    });
    echo "Facade reported SUCCESS\n";
} catch (\Exception $e) {
    echo "Facade reported ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}
