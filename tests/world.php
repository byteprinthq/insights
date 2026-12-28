<?php

// For collect.php and many.php: nodes, servers and people in the new, empty database of up.sh, and pretended nodes that say what the test wants.
// Nothing is emptied here: a database that holds anything already is refused, so each run needs up.sh again.
declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;

putenv('INSIGHTS_DB=own');
require __DIR__.'/stand.php';

if (Schema::getTables() !== []) {
    exit("The database is not empty: run up.sh again. Nothing was done.\n");
}
Artisan::call('migrate', ['--force' => true]);
if (! Schema::hasTable('insix_strips')) {
    (require __DIR__.'/../database/migrations/2026_12_24_120000_create_insix_tables.php')->up();
}

if (! Schema::hasTable('insix_names')) {
    (require __DIR__.'/../database/migrations/2026_12_27_100000_create_insix_figures.php')->up();
}

/** Fills only what the table asks for. */
function row(string $table, array $values): int
{
    static $columns = [];
    foreach ($columns[$table] ??= Schema::getColumns($table) as $column) {
        if (! array_key_exists($column['name'], $values) && ! $column['nullable'] && $column['default'] === null && ! $column['auto_increment']) {
            $values[$column['name']] = match (true) {
                in_array($column['type_name'], ['varchar', 'char', 'text', 'longtext', 'mediumtext'], true) => str_contains($column['name'], 'uuid') ? (string) Str::uuid() : ($column['type_name'] === 'longtext' ? '[]' : Str::random(8)),
                in_array($column['type_name'], ['timestamp', 'datetime'], true) => now(),
                default => 0,
            };
        }
    }

    return DB::table($table)->insertGetId($values);
}

function person(string $name, bool $admin = false): User
{
    return User::query()->findOrFail(row('users', ['username' => $name, 'email' => "$name@example.com", 'root_admin' => $admin, 'language' => 'en']));
}

final class FakeNode
{
    /** @var list<self> */
    public static array $all = [];

    private static int $next = 0;

    public string $says;

    private mixed $process = null;

    public function __construct(public readonly Node $node, private readonly int $port)
    {
        $this->says = sys_get_temp_dir()."/insights-node-$port-".getmypid();
        file_put_contents($this->says, '[]');
        $this->on();
        self::$all[] = $this;
    }

    public static function make(int $memory = 65_536, int $disk = 1_000_000): self
    {
        $port = 21_400 + getmypid() % 5000 + self::$next++;
        $place = DB::table('locations')->value('id') ?? row('locations', ['short' => 'test']);
        $id = row('nodes', ['name' => "Node $port", 'location_id' => $place, 'fqdn' => '127.0.0.1', 'scheme' => 'http', 'memory' => $memory, 'disk' => $disk, 'daemon_token' => encrypt('secret'), 'daemon_token_id' => Str::random(16), 'daemonListen' => $port, 'daemonSFTP' => 2022]);

        return new self(Node::query()->findOrFail($id), $port);
    }

    public function on(): void
    {
        $this->process = proc_open([PHP_BINARY, '-S', "127.0.0.1:$this->port", __DIR__.'/node.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['INSIGHTS_SAYS' => $this->says]);
        for ($i = 0; $i < 60 && ! ($line = @fsockopen('127.0.0.1', $this->port)); $i++) {
            usleep(50_000);
        }
        is_resource($line ?? null) && fclose($line);
    }

    public function off(): void
    {
        if ($this->process !== null) {
            proc_terminate($this->process, 9);
            proc_close($this->process);
            $this->process = null;
        }
    }

    /** @param array<string, array<string, mixed>> $servers by uuid: state, up (seconds), cpu, memory, disk, rx, tx; raw is said as it is */
    public function say(array $servers): void
    {
        $all = [];
        foreach ($servers as $uuid => $s) {
            $all[] = ['state' => $s['state'] ?? 'running', 'is_suspended' => false, 'utilization' => $s['raw'] ?? ['memory_bytes' => $s['memory'] ?? 0, 'memory_limit_bytes' => 0, 'cpu_absolute' => $s['cpu'] ?? 0, 'network' => ['rx_bytes' => $s['rx'] ?? 0, 'tx_bytes' => $s['tx'] ?? 0], 'uptime' => ($s['up'] ?? 0) * 1000, 'state' => $s['state'] ?? 'running', 'disk_bytes' => $s['disk'] ?? 0],
                'configuration' => ['uuid' => $uuid, 'environment' => ['PASSWORD' => str_repeat('x', 600)]]];
        }
        file_put_contents($this->says, json_encode($all));
    }

    /** What this server answers to which command, as a game would. @param array<string, list<string>> $answers */
    public function plays(string $uuid, array $answers): void
    {
        file_put_contents("$this->says.$uuid.game", json_encode($answers));
    }

    /** @return list<string> the commands since the last time this was asked, without the server */
    public function commands(): array
    {
        $said = is_file("$this->says.commands") ? file("$this->says.commands", FILE_IGNORE_NEW_LINES) : [];
        @unlink("$this->says.commands");

        return array_map(fn (string $line): string => substr($line, 37), $said);
    }

    /** What the node was asked since the last time this was asked. @return list<string> */
    public function asked(): array
    {
        $asked = is_file("$this->says.asked") ? file("$this->says.asked", FILE_IGNORE_NEW_LINES) : [];
        @unlink("$this->says.asked");

        return $asked;
    }
}
register_shutdown_function(function (): void {
    foreach (FakeNode::$all as $one) {
        $one->off();
        array_map(unlink(...), glob("$one->says*"));
    }
});

/** @return array{id: int, uuid: string} */
function server(Node $node, User $owner, array $more = []): array
{
    static $port = 30_000;
    $egg = DB::table('eggs')->value('id') ?? row('eggs', ['name' => 'Test game', 'config_stop' => 'stop']);
    $uuid = (string) Str::uuid();
    $place = row('allocations', ['node_id' => $node->id, 'ip' => '127.0.0.1', 'port' => $port++]);
    $id = row('servers', $more + ['uuid' => $uuid, 'uuidShort' => substr($uuid, 0, 8), 'node_id' => $node->id, 'owner_id' => $owner->id, 'name' => "Server $port", 'memory' => 2048, 'disk' => 10_000, 'cpu' => 200, 'swap' => 0, 'io' => 500, 'egg_id' => $egg, 'allocation_id' => $place, 'startup' => './game', 'image' => 'x', 'status' => null]);
    DB::table('allocations')->where('id', $place)->update(['server_id' => $id]);

    return ['id' => $id, 'uuid' => $uuid];
}
