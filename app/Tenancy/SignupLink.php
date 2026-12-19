<?php

namespace App\Tenancy;

use Illuminate\Http\Request;

/**
 * The store signup opens only through a link made in the Super Admin panel:
 * /store-signup/{token}. The token holds the end time and a signature made with
 * APP_KEY, so nothing is stored and nobody can make or extend one.
 */
class SignupLink
{
    public const DAYS = 7;

    /** Set when the page was opened with a valid link; the signup requests need it. */
    private const SESSION_KEY = 'signup_link_until';

    public function url(): string
    {
        $token = $this->token(now()->addDays(self::DAYS)->timestamp);

        if (! app(HostResolver::class)->configured()) {
            return route('central.signup', $token);
        }

        $request = request();
        $port = (int) $request->getPort();

        return $request->getScheme().'://'.config('tenancy.central_host')
            .(in_array($port, [0, 80, 443], true) ? '' : ':'.$port)
            .route('central.signup', $token, false);
    }

    public function token(int $until): string
    {
        $time = base_convert((string) $until, 10, 36);

        return $time.'-'.substr(hash_hmac('sha256', 'store-signup|'.$time, (string) config('app.key')), 0, 40);
    }

    /** End time of a genuine token, also when it is over; null for anything else. */
    public function endOf(string $token): ?int
    {
        if (! preg_match('/^[0-9a-z]{1,10}-[0-9a-f]{40}$/D', $token)) {
            return null;
        }

        $until = (int) base_convert(explode('-', $token)[0], 36, 10);

        return hash_equals($this->token($until), $token) ? $until : null;
    }

    public function open(Request $request, int $until): void
    {
        $request->session()->put(self::SESSION_KEY, $until);
    }

    public function isOpen(Request $request): bool
    {
        return (int) $request->session()->get(self::SESSION_KEY) > now()->timestamp;
    }
}
