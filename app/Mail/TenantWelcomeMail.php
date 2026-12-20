<?php
namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Tenant;

class TenantWelcomeMail extends Mailable
{
    use Queueable, SerializesModels;

    public $tenant;
    public $email;
    public $password;
    public $loginUrl;

    /** @param  string|null  $password  null when the owner chose it at the signup: then it is not in the mail */
    public function __construct(Tenant $tenant, $email, $password, $loginUrl)
    {
        $this->tenant = $tenant;
        $this->email = $email;
        $this->password = $password;
        $this->loginUrl = $loginUrl;
    }

    public function build()
    {
        $shop = e($this->tenant->name); // typed by the visitor at the signup
        $email = e($this->email);
        $password = $this->password === null
            ? 'the one you chose at the signup. Forgot it? Use "Forgot password?" on the login page.'
            : e($this->password);
        $advice = $this->password === null ? 'Keep this link: it is the only way to your login page.' : 'Please change your password after your first login.';

        return $this->subject('Welcome to your new shop!')
                    ->html("
                        <h2>Congratulations!</h2>
                        <p>Your shop <strong>{$shop}</strong> has been successfully created.</p>
                        <p>You can access your administration panel using the following details:</p>
                        <ul>
                            <li><strong>URL:</strong> <a href='{$this->loginUrl}'>{$this->loginUrl}</a></li>
                            <li><strong>Username:</strong> {$email}</li>
                            <li><strong>Password:</strong> {$password}</li>
                        </ul>
                        <p>{$advice}</p>
                        <br>
                        <p>Regards,<br>Support Team</p>
                    ");
    }
}
