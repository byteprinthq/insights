<?php

declare(strict_types=1);

namespace Insights;

/**
 * What the node counted, in the minutes it went through. Looks do not come by the second: a minute without one gets its share, and what a late look has
 * too much for one minute is carried into the next ones, so that the chart shows no peak and the total still is what was counted.
 */
final class Traffic
{
    /** A minute shows this much more than what went through in an average minute since the last look, not more. */
    private const float ROOM = 1.2;

    /** So that a rest goes out also when nothing goes through any more. */
    private const int LEAST = 65_536;

    /**
     * @param float|null $grown bytes since the last look, null when nobody knows
     * @param float $carried bytes that waited from earlier looks
     * @param int $minutes the minutes they go into: this one and those without a look
     * @param int $seconds since the last look
     * @return array{float|null, float} what each of these minutes gets, and what waits
     */
    public static function share(?float $grown, float $carried, int $minutes, int $seconds): array
    {
        if ($grown === null && $carried <= 0) {
            return [null, 0.0];
        }
        $all = ($grown ?? 0.0) + $carried;
        $each = min($all / $minutes, $grown > 0 ? self::ROOM * 60 * $grown / max(1, $seconds) : max($carried / 5, self::LEAST));

        return [$each, max(0.0, $all - $each * $minutes)];
    }
}
