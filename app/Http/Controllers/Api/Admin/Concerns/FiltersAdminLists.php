<?php

namespace App\Http\Controllers\Api\Admin\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Filters shared by the admin list endpoints.
 * from/to are days in the display timezone (Asia/Amman), converted to UTC for the query.
 */
trait FiltersAdminLists
{
    protected function applyCommonFilters(
        Builder $query,
        array $filters,
        string $statusColumn = 'status',
        ?string $scoreColumn = null,
    ): Builder {
        $tz = config('app.display_timezone', 'UTC');

        $query
            ->when($filters['user_id'] ?? null, fn (Builder $q, $userId) => $q->where('user_id', $userId))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where($statusColumn, $status))
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->where(
                $q->qualifyColumn('created_at'), '>=', Carbon::parse($from, $tz)->startOfDay()->utc()
            ))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->where(
                $q->qualifyColumn('created_at'), '<=', Carbon::parse($to, $tz)->endOfDay()->utc()
            ));

        if ($scoreColumn) {
            $query
                ->when(isset($filters['min_score']), fn (Builder $q) => $q->where($scoreColumn, '>=', $filters['min_score']))
                ->when(isset($filters['max_score']), fn (Builder $q) => $q->where($scoreColumn, '<=', $filters['max_score']));
        }

        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->oldest(),
            'score_high' => $scoreColumn ? $query->orderByDesc($scoreColumn) : $query->latest(),
            'score_low' => $scoreColumn ? $query->orderBy($scoreColumn) : $query->latest(),
            default => $query->latest(),
        };

        return $query;
    }

    /** Search the owner's name/email (every section belongs to a user). */
    protected function orWhereUserMatches(Builder $query, string $search): Builder
    {
        return $query->orWhereHas('user', function (Builder $q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%");
        });
    }

    protected function perPage(array $filters): int
    {
        return $filters['per_page'] ?? 15;
    }
}
