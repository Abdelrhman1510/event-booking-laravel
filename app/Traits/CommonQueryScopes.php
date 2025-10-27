<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

trait CommonQueryScopes
{
    /**
     * Scope to filter by date range.
     */
    public function scopeFilterByDate(Builder $query, string $date): Builder
    {
        return $query->whereDate('date', '=', $date);
    }

    /**
     * Scope to search by title.
     */
    public function scopeSearchByTitle(Builder $query, string $search): Builder
    {
        return $query->where('title', 'like', '%' . $search . '%');
    }

    /**
     * Scope to filter by location.
     */
    public function scopeFilterByLocation(Builder $query, string $location): Builder
    {
        return $query->where('location', 'like', '%' . $location . '%');
    }

    /**
     * Scope to filter upcoming events.
     */
    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('date', '>', now());
    }

    /**
     * Scope to filter past events.
     */
    public function scopePast(Builder $query): Builder
    {
        return $query->where('date', '<', now());
    }

    /**
     * Scope to filter by status.
     */
    public function scopeFilterByStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', '=', $status);
    }

    /**
     * Scope to order by date.
     */
    public function scopeOrderByDate(Builder $query, string $direction = 'asc'): Builder
    {
        return $query->orderBy('date', $direction);
    }
}
