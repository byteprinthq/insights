<?php

declare(strict_types=1);

namespace Insights;

use Pterodactyl\Services\Extensions\ExtensionSettings;

/** What the owner of the panel chose. Read anew each time, because a worker lives long. */
final class Settings
{
    public const array DAYS = [90, 180, 365];

    public static function days(): int
    {
        $days = (int) self::get('days', 365);

        return in_array($days, self::DAYS, true) ? $days : 365;
    }

    public static function players(): bool
    {
        return (bool) self::get('players', true);
    }

    public static function box(): bool
    {
        return (bool) self::get('box', true);
    }

    private static function get(string $name, mixed $otherwise): mixed
    {
        return rescue(fn (): mixed => (new ExtensionSettings('insights'))->get($name, $otherwise), $otherwise);
    }
}
