<?php

namespace App\Traits;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Illuminate\Support\Str;

trait HasAuditLogs
{
    use LogsActivity;

    /**
     * Auto Config for Spatie Activitylog
     */
    public function getActivitylogOptions(): LogOptions
    {
        $moduleKey = Str::kebab(class_basename($this));

        $options = LogOptions::defaults()
            ->logFillable()
            ->dontLogEmptyChanges()
            ->useLogName($moduleKey)
            ->setDescriptionForEvent(fn(string $eventName) => "{$eventName}");

        if ($this->exists) {
            $options->logOnlyDirty();
        }

        return $options;
    }
}