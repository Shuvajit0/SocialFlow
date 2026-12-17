<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait SearchesText
{
    /**
     * Case-insensitive "contains" on any of the columns (sqlite and pgsql).
     *
     * @param  array<int, string>  $columns
     */
    protected function whereContains(Builder $query, array $columns, string $term): void
    {
        // `!` as the LIKE escape: a backslash in the SQL text confuses
        // pdo_pgsql's placeholder parser.
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';

        $query->where(function (Builder $q) use ($columns, $like): void {
            foreach ($columns as $column) {
                $q->orWhereRaw("lower({$column}) like ? escape '!'", [$like]);
            }
        });
    }
}
