<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Events\ActivityLogged;
use Pterodactyl\Events\Server\OperationCompleted;
use Pterodactyl\Models\Server;

/** Moments in the life of a server. No person and no address is kept with them. */
final class Marks
{
    /** Marks of one server in a day. A server that crashes every minute does not fill the table. */
    private const int A_DAY = 100;

    /** Seconds between an end and the next start that make it a restart. */
    private const int RESTART = 180;

    public static function add(int $server, string $kind, int $at, ?string $text = null): void
    {
        if (DB::table('insix_marks')->where('server_id', $server)->where('at', '>', $at - 86_400)->count() < self::A_DAY) {
            DB::table('insix_marks')->insert(['server_id' => $server, 'at' => $at, 'kind' => $kind, 'text' => $text === null ? null : mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $text)), 0, 120)]);
        }
    }

    /** What the panel and our other extensions write into the activity log about versions and games. */
    public static function written(ActivityLogged $event): void
    {
        $entry = $event->model;
        if (! preg_match('/^server:(startup\.(edit|image)|versions\.(change|back|egg)|eggs\.(switch|back))$/', $entry->event, $which)) {
            return;
        }
        rescue(function () use ($entry): void {
            $said = collect($entry->properties);
            $kind = str_starts_with($entry->event, 'server:eggs.') || $entry->event === 'server:versions.egg' ? 'game' : 'version';
            $text = match ($entry->event) {
                // Only what names a version. Another variable may hold a password.
                'server:startup.edit' => preg_match('/(^|_)(VERSION|BUILD|BUILD_NUMBER)$/', (string) $said->get('variable')) === 1 ? $said->get('new') : null,
                'server:startup.image' => $said->get('new'),
                'server:versions.egg' => $said->get('egg'),
                default => $said->get('to'),
            };
            $server = $entry->subjects()->where('subject_type', (new Server)->getMorphClass())->value('subject_id');
            if (is_string($text) && $text !== '' && $server !== null) {
                self::add((int) $server, $kind, time(), $text);
            }
        });
    }

    public static function operation(OperationCompleted $event): void
    {
        $kind = match ($event->operation) {
            'backup' => $event->successful ? 'backup' : 'backup_failed',
            'install', 'reinstall' => $event->successful ? 'install' : 'install_failed',
            'transfer' => $event->successful ? 'moved' : null,
            default => null,
        };
        $server = $kind === null ? null : DB::table('servers')->where('uuid', $event->serverUuid)->value('id');
        if ($server !== null) {
            rescue(fn () => self::add((int) $server, $kind, time()));
        }
    }

    /** @return list<array{at: int, kind: string, text: string|null}> the newest 300, oldest first; an end and the start right after it are one restart */
    public static function of(int $server, int $from, int $to): array
    {
        $marks = DB::table('insix_marks')->where('server_id', $server)->where('at', '>=', $from)->where('at', '<', $to)->orderByDesc('at')->orderByDesc('id')->limit(300)->get(['at', 'kind', 'text'])
            ->map(fn (object $one): array => (array) $one)->reverse()->values()->all();
        $out = [];
        // An end is only known a while after the start that followed it, so the times decide and not the order of the rows.
        foreach ($marks as $one) {
            if ($one['kind'] === 'start' || $one['kind'] === 'stop') {
                foreach (array_reverse(array_keys($out)) as $i) {
                    if ($one['at'] - $out[$i]['at'] > self::RESTART) {
                        break;
                    }
                    if ($out[$i]['kind'] === ($one['kind'] === 'start' ? 'stop' : 'start') && ($one['kind'] === 'start' || $one['at'] - $out[$i]['at'] <= 60)) {
                        $out[$i]['kind'] = 'restart';
                        continue 2;
                    }
                }
            }
            $out[] = $one;
        }

        return $out;
    }

    public static function tidy(int $before): void
    {
        DB::table('insix_marks')->where('at', '<', $before)->limit(Strips::AWAY)->delete();
    }
}
