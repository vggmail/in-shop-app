<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Sends a test email and prints the active mail config (never the password).
 * Replaces the old public /test-email URL. Usage: php artisan mail:test you@example.com
 */
class SendTestMail extends Command
{
    protected $signature = 'mail:test {email : Recipient address}';

    protected $description = 'Send a test email using the current mail configuration';

    public function handle(): int
    {
        $to = $this->argument('email');
        $mailer = config('mail.default');

        $this->table(['Setting', 'Value'], [
            ['Mailer', $mailer],
            ['Host', config("mail.mailers.{$mailer}.host", 'n/a')],
            ['Port', config("mail.mailers.{$mailer}.port", 'n/a')],
            ['Encryption', config("mail.mailers.{$mailer}.encryption", 'n/a')],
            ['Username', config("mail.mailers.{$mailer}.username", 'n/a')],
            ['From', config('mail.from.address')],
        ]);

        try {
            Mail::raw('Test email from '.config('app.name').' ('.config('app.url').').', function ($message) use ($to) {
                $message->to($to)->subject('Mail configuration test');
            });
        } catch (\Throwable $e) {
            $this->error('Sending failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Test email sent to {$to}.");

        return self::SUCCESS;
    }
}
