<?php

namespace App\Exceptions;

use Illuminate\Database\DetectsLostConnections;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    use DetectsLostConnections;

    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
        'payu_salt',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // MySQL down, stuck or out of connections: answer "503, try again shortly"
        // instead of a crash page full of SQL details.
        $this->renderable(function (QueryException|PDOException $e, $request) {
            if (! $this->isDatabaseUnavailable($e)) {
                return null;
            }

            $message = 'The service is temporarily unavailable. Please try again in a moment.';

            if ($request->expectsJson()) {
                return response()->json(['status' => false, 'message' => $message], 503, ['Retry-After' => '30']);
            }

            return $this->renderHttpException(new HttpException(503, $message, $e, ['Retry-After' => '30']));
        });
    }

    private function isDatabaseUnavailable(Throwable $e): bool
    {
        if ($this->causedByLostConnection($e)) {
            return true;
        }

        $message = $e->getMessage();

        return str_contains($message, 'Too many connections')
            || str_contains($message, '[1040]')
            || str_contains($message, '[2002]')
            || str_contains($message, '[2013]')
            || str_contains($message, 'Connection timed out');
    }
}
