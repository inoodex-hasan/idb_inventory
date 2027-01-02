<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

trait ResolvesPerPage
{
    public const PER_PAGE_OPTIONS = ['15', '50', '100', '200', '500', 'all'];
    public const MAX_ALL_ROWS = 2000;

    protected function resolvePerPage(Request $request, int $default = 15): int|string
    {
        $raw = strtolower(trim((string) $request->input('per_page', $default)));
        if ($raw === 'all') {
            return 'all';
        }

        return in_array($raw, ['15', '50', '100', '200', '500'], true) ? (int) $raw : $default;
    }

    protected function paginateWithPerPage(Builder $query, Request $request, int $default = 15)
    {
        $perPage = $this->resolvePerPage($request, $default);
        if ($perPage === 'all') {
            $total = min((clone $query)->count(), self::MAX_ALL_ROWS);

            return $query->paginate(max(1, $total))->withQueryString();
        }

        return $query->paginate($perPage)->withQueryString();
    }
}
