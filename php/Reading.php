<?php

declare(strict_types=1);

namespace Insights;

/** What a node said about one server, with everything that cannot be true taken out. Unknown is null. */
final class Reading
{
    /** A thousand threads. */
    private const float CPU = 102_400;

    /** 64 TiB of memory, 16 PiB of disk or traffic. */
    private const float MEMORY = 2 ** 46;

    private const float BYTES = 2 ** 54;

    public const array STATES = ['offline', 'starting', 'running', 'stopping'];

    /** @return array{state: string, started: int|null, cpu: float|null, memory: float|null, disk: float|null, rx: float|null, tx: float|null}|null null: not an answer about a server */
    public static function of(mixed $one, int $time): ?array
    {
        if (! is_array($one) || ! in_array($one['state'] ?? null, self::STATES, true)) {
            return null;
        }
        $use = is_array($one['utilization'] ?? null) ? $one['utilization'] : [];
        $network = is_array($use['network'] ?? null) ? $use['network'] : [];
        $on = $one['state'] !== 'offline';
        $uptime = self::number($use['uptime'] ?? null, 3.2e12);

        return [
            'state' => $one['state'],
            // Sure to a few seconds only: the node keeps the time of its last measurement.
            'started' => $on && $uptime > 0 ? $time - (int) ($uptime / 1000) : null,
            'cpu' => $on ? self::number($use['cpu_absolute'] ?? null, self::CPU) : 0.0,
            'memory' => $on ? self::number($use['memory_bytes'] ?? null, self::MEMORY) : 0.0,
            'disk' => self::number($use['disk_bytes'] ?? null, self::BYTES),
            'rx' => self::number($network['rx_bytes'] ?? null, self::BYTES),
            'tx' => self::number($network['tx_bytes'] ?? null, self::BYTES),
        ];
    }

    private static function number(mixed $value, float $most): ?float
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value) && $value >= 0 && $value <= $most ? (float) $value : null;
    }

    /** Bytes since the last look. The node counts from the start of the container, so a new start begins at 0. */
    public static function grown(?float $was, ?float $is, bool $anew): ?float
    {
        return match (true) {
            $is === null => null,
            $anew => $is,
            $was === null || $is < $was => null,
            default => $is - $was,
        };
    }
}
