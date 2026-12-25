<?php

declare(strict_types=1);

namespace Insights;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** The stretch of time a page asks for. */
final class Range
{
    private const array LONG = ['hour' => 3600, 'day' => 86_400, 'week' => 604_800, 'month' => 2_592_000, 'year' => 31_536_000];

    private const int WEEK = 604_800;

    private function __construct(public readonly int $from, public readonly int $to, public readonly string $zone, public readonly int $now) {}

    public static function of(Request $request): self
    {
        $now = time();
        $asked = $request->validate([
            'range' => ['nullable', 'in:hour,day,week,month,year,own'],
            'from' => ['required_if:range,own', 'integer', 'min:1', 'max:'.($now - 300)],
            'to' => ['required_if:range,own', 'integer', 'gt:from', 'max:'.($now + 86_400)],
            'zone' => ['nullable', 'string', 'max:64', 'timezone:all_with_bc'],
        ]);
        $zone = $asked['zone'] ?? config('app.timezone');
        // The minute that runs is not over.
        $end = intdiv($now, 60) * 60;
        if (($asked['range'] ?? 'day') !== 'own') {
            return new self($end - self::LONG[$asked['range'] ?? 'day'], $end, $zone, $now);
        }
        $to = max(600, min($end, (int) $asked['to']));

        // Never less than ten minutes, never more than what is kept.
        return new self(max(0, $to - 366 * 86_400, min((int) $asked['from'], $to - 600)), $to, $zone, $now);
    }

    /** As many whole weeks earlier as it takes, so that the same day of the week lies below, also when the clocks changed in between. Null for very long ones. */
    public function before(): ?self
    {
        $weeks = (int) ceil(($this->to - $this->from) / self::WEEK);
        if ($weeks > 26) {
            return null;
        }
        $from = CarbonImmutable::createFromTimestamp($this->from, $this->zone)->subWeeks($weeks)->getTimestamp();

        return $from <= 0 ? null : new self($from, $from + $this->to - $this->from, $this->zone, $this->now);
    }

    public function step(): int
    {
        return Past::step($this->from, $this->to, $this->now);
    }

    public function weeks(): int
    {
        return (int) ceil(($this->to - $this->from) / self::WEEK);
    }
}
