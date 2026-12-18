<?php

namespace App\Realtime;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Conditional JSON responses for polled endpoints.
 *
 * $version is a cheap fingerprint of what the screen shows (ids, statuses,
 * updated_at); $payload builds the full data and only runs when the client's
 * copy is out of date. Unchanged -> 304 with no body.
 */
final class Etag
{
    public static function json(Request $request, string $version, Closure $payload): JsonResponse|Response
    {
        $etag = '"'.hash('xxh128', $version).'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => 'private, no-cache'];

        $sent = array_map('trim', explode(',', (string) $request->header('If-None-Match')));
        if (in_array($etag, $sent, true) || in_array('W/'.$etag, $sent, true)) {
            return response('', 304, $headers);
        }

        return response()->json($payload(), 200, $headers);
    }

    /** Fingerprint of a set of rows: any added, removed or changed row changes it. */
    public static function versionOf(iterable $rows): string
    {
        $parts = [];
        foreach ($rows as $row) {
            $parts[] = implode('|', array_map(fn ($v) => (string) $v, (array) (is_object($row) && method_exists($row, 'getAttributes') ? $row->getAttributes() : $row)));
        }

        return implode(';', $parts);
    }
}
