<?php

namespace App\Traits;

use App\Models\ActivityLog;

/** Writes who added, changed or deleted this model, with the old and new values, to the activity log. */
trait LogsActivity
{
    protected static function bootLogsActivity()
    {
        foreach (static::loggedEvents() as $event) {
            static::$event(function ($model) use ($event) {
                $changes = $event === 'updated' ? ActivityLog::changesOf($model) : [];
                if ($event === 'updated' && ! $changes) {
                    return; // only secrets or noise changed, for example the order on the menu
                }
                ActivityLog::record($event, class_basename($model), $model->getKey(), $model->activityName(), $changes);
            });
        }
    }

    /** @return string[] */
    protected static function loggedEvents(): array
    {
        return ['created', 'updated', 'deleted'];
    }

    /** What people call this thing. */
    public function activityName(): ?string
    {
        return $this->name;
    }
}
