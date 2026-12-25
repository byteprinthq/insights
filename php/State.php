<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Support\Facades\DB;

/** A few numbers of the collector itself: last (the last look), since (it looks without a break since then), quarters and hours (put together up to here). */
final class State
{
    public static function get(string $name): ?int
    {
        $value = DB::table('insix_state')->where('name', $name)->value('value');

        return $value === null ? null : (int) $value;
    }

    public static function set(string $name, int $value): void
    {
        DB::table('insix_state')->upsert([['name' => $name, 'value' => $value]], ['name'], ['value']);
    }
}
