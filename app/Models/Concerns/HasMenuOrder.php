<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/** Manual order (sort_order); rows never sorted by hand stay in order of creation. */
trait HasMenuOrder
{
    protected static function bootHasMenuOrder(): void
    {
        // Once a list has been sorted by hand, new entries go to its end
        static::creating(function ($model) {
            if (! $model->sort_order) {
                $model->sort_order = static::nextPosition();
            }
        });
    }

    public static function nextPosition(): int
    {
        $last = (int) static::query()->max('sort_order');

        return $last ? $last + 1 : 0;
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy($this->qualifyColumn('sort_order'))->orderBy($this->qualifyColumn('id'));
    }
}
