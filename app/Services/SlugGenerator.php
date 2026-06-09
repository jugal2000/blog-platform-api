<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Generates URL-safe, collision-free slugs.
 *
 * If "hello" is taken the next is "hello-2", then "hello-3", and so on
 * (Section A3 / D2). Existing slugs are fetched in a single query.
 */
class SlugGenerator
{
    public function generate(string $value, string $table = 'posts', string $column = 'slug', ?int $ignoreId = null): string
    {
        $base = Str::slug($value);

        if ($base === '') {
            $base = 'post';
        }

        // Pull every slug that is the base or base-<n>, including soft-deleted rows
        // so we never collide with a restorable record. The OR pair is grouped so
        // the ignoreId filter applies to BOTH branches (not just the LIKE one).
        $query = DB::table($table)
            ->where(function ($q) use ($column, $base) {
                $q->where($column, $base)
                    ->orWhere($column, 'like', $base.'-%');
            });

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        $taken = $query->pluck($column)->all();

        if (! in_array($base, $taken, true)) {
            return $base;
        }

        $suffix = 2;
        while (in_array($base.'-'.$suffix, $taken, true)) {
            $suffix++;
        }

        return $base.'-'.$suffix;
    }
}
