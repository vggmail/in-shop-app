<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\Mail;

$htmlContent = '
<!DOCTYPE html>
<html>
<head>
    <title>Your Order Confirmation</title>
</head>
<body style="font-family: Arial, sans-serif; color: #333; line-height: 1.6;">
    <div style="max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 5px;">
        <h2 style="color: #4CAF50;">Thank you for your order!</h2>
        <p>Hi Vikash,</p>
        <p>This is a confirmation that we have received your order <strong>#10024</strong>. Our team is currently preparing it for delivery.</p>
        <table style="width: 100%; border-collapse: collapse; margin: 20px 0;">
            <thead>
                <tr style="background-color: #f2f2f2;">
                    <th style="padding: 10px; border: 1px solid #ddd; text-align: left;">Item</th>
                    <th style="padding: 10px; border: 1px solid #ddd; text-align: right;">Price</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td style="padding: 10px; border: 1px solid #ddd;">Premium Coffee Blend</td>
                    <td style="padding: 10px; border: 1px solid #ddd; text-align: right;">$15.00</td>
                </tr>
                <tr>
                    <td style="padding: 10px; border: 1px solid #ddd;"><strong>Total</strong></td>
                    <td style="padding: 10px; border: 1px solid #ddd; text-align: right;"><strong>$15.00</strong></td>
                </tr>
            </tbody>
        </table>
        <p>If you have any questions, feel free to reply to this email.</p>
        <p>Best regards,<br>The In-Shop Team</p>
    </div>
</body>
</html>
';

try {
    echo "Sending a realistic transactional HTML email to vikash.phpdev@gmail.com...\n";
    Mail::send([], [], function($message) use ($htmlContent) {
        $message->to('vikash.phpdev@gmail.com')
                ->subject('Order Confirmation #10024')
                ->html($htmlContent);
    });
    echo "SUCCESS\n";
} catch (\Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
