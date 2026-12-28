# For other extensions

The figures of a server, handing in your own and the ready piece for your page: [README](../README.md#for-authors-of-extensions). Begin there. What follows is
the class behind it, for whoever needs more.

`\Insights\Insights` tells other extensions what a server uses and used. It asks no node, sends nothing and only reads the tables of Insights, so it is
quick: all four questions about one server took 11 ms together with 500 servers in the tables.

**It does not look at rights.** Before you show something to a person, check that they may see the server, best with the right of Insights itself:
`$user->can('ext.insights.view', $server)`.

## Is it there?

```php
use Pterodactyl\Services\Extensions\ExtensionRepository;

$there = class_exists(\Insights\Insights::class)
    && app(ExtensionRepository::class)->enabled()->has('insights')
    && \Insights\Insights::API >= 1;
```

`API` goes up when something is taken away or changes its meaning. New keys may come at any time without that.

## Units

`cpu` is in percent of one thread (200 is two threads). `memory`, `disk` are bytes. `rx` (received) and `tx` (sent) are bytes: per second in `now`, the sum
of the time in `past` and `days`. A value nobody knows is `null`, never 0. Times are seconds since 1970 in UTC.

## `Insights::now(Server $server): ?array`

What the last look found, at most three minutes ago. `null` when the node is silent or does not know the server.

`at`, `state` (as Wings says it: `running`, `offline`, `starting`, `stopping`), `cpu`, `memory`, `disk`, `rx`, `tx`, `players`.

## `Insights::past(Server $server, CarbonInterface $from, CarbonInterface $to): array`

A list in order of time, in steps of a minute, a quarter of an hour or an hour, whatever is still kept that far back. Times nobody knows anything about are
missing: do not draw a line across them.

`at` and `seconds` (the step), `minutes` (known in it), `on` (minutes it ran), `cpu` and `memory` (average while it ran), `cpu_most`, `memory_most`,
`disk` (last), `rx`, `tx`, `players` (average), `players_most`.

## `Insights::days(Server $server, int $days = 14): array`

One row for each day of the panel's time zone, oldest first, today included, up to 366: `day` (`2026-12-24`), `minutes`, `on`, the values above, `cpu_high` and
`memory_high` (95 of 100 quarters of an hour were not above it), `cpu_full` and `memory_full` (minutes at 95 percent of the limit or more), `crashes`.

## `Insights::advice(Server $server): array`

Whether the server is far too large or too small. Empty when it fits or fewer than seven days are known.

`what` (`cpu`, `memory`, `disk`), `way` (`large`, `small`), `now` and `then` (the limit and the proposal, in percent or MiB as the panel keeps them), `used`
(percent or bytes), `days` (known, or full when it is too small).

## `Insights::marks(Server $server, CarbonInterface $from, CarbonInterface $to): array`

What happened, oldest first: `at`, `kind`, `text` (the version or the game, otherwise `null`). Kinds: `start`, `stop`, `restart`, `crash`, `node` (ended together with
many others), `version`, `game`, `backup`, `backup_failed`, `install`, `install_failed`, `moved`.

## Example

```php
$week = \Insights\Insights::days($server, 7);
$busy = max(array_column($week, 'memory_high') ?: [0]);
```
