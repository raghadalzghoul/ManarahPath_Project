<?php

namespace App\Http\Resources\Admin\Concerns;

use Illuminate\Support\Carbon;

/**
 * Dates are stored in UTC. The admin API shows them in the display timezone
 * (config/app.php -> display_timezone, Asia/Amman by default), e.g. 2026-11-28T09:15:00+03:00
 */
trait FormatsDates
{
    protected function dateTime($value): ?string
    {
        if (! $value) {
            return null;
        }

        return Carbon::parse($value)
            ->timezone(config('app.display_timezone', 'UTC'))
            ->toIso8601String();
    }

    /** For date-only columns (target_date, due_date): no timezone shift. */
    protected function dateOnly($value): ?string
    {
        return $value ? Carbon::parse($value)->toDateString() : null;
    }
}
