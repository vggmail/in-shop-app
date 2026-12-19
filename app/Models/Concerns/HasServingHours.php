<?php

namespace App\Models\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Optional daily serving hours (available_from / available_until), e.g. a
 * breakfast menu 08:00-11:00. An empty side is open-ended, and a window may
 * cross midnight (22:00-02:00). The end time itself is no longer served.
 */
trait HasServingHours
{
    public function isServedAt(?CarbonInterface $at = null): bool
    {
        $now = ($at ?? now())->format('H:i:s');
        $from = $this->clock($this->available_from, '00:00:00');
        $until = $this->clock($this->available_until, '24:00:00');

        if ($from === $until) {
            return true;
        }

        return $from < $until
            ? $now >= $from && $now < $until
            : $now >= $from || $now < $until;
    }

    /** The same rule as isServedAt(), in SQL. */
    public function scopeServedAt(Builder $query, ?CarbonInterface $at = null): void
    {
        $now = ($at ?? now())->format('H:i:s');
        $from = 'COALESCE('.$this->qualifyColumn('available_from').", '00:00:00')";
        $until = 'COALESCE('.$this->qualifyColumn('available_until').", '24:00:00')";

        $query->whereRaw(
            "({$from} = {$until}
              OR ({$from} < {$until} AND ? >= {$from} AND ? < {$until})
              OR ({$from} > {$until} AND (? >= {$from} OR ? < {$until})))",
            [$now, $now, $now, $now]
        );
    }

    /** "8:00" or "08:00" from a form and "08:00:00" from the DB compare alike. */
    private function clock(?string $time, string $default): string
    {
        if ($time === null || $time === '') {
            return $default;
        }
        [$h, $m, $s] = array_pad(explode(':', $time), 3, '0');

        return sprintf('%02d:%02d:%02d', $h, $m, $s);
    }
}
