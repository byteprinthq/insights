<?php

// The panel's code with the files next to this one. With "own" as INSIGHTS_DB it runs on the empty database of up.sh, never on the one of the panel.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require '/app/vendor/autoload.php';
if (getenv('INSIGHTS_DB') === 'own') {
    if (! is_file('/tmp/insights-db.php')) {
        exit("up.sh has to run first\n");
    }
    $db = require '/tmp/insights-db.php';
    foreach (['DB_HOST' => $db['host'], 'DB_PORT' => '3306', 'DB_DATABASE' => 'panel', 'DB_USERNAME' => 'panel', 'DB_PASSWORD' => $db['password'], 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'SESSION_DRIVER' => 'array'] as $name => $value) {
        putenv("$name=$value");
        $_ENV[$name] = $_SERVER[$name] = $value;
    }
}
spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'Insights\\') && is_file($file = __DIR__.'/../php/'.substr($class, 9).'.php')) {
        require $file;
    }
}, prepend: true);
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->instance('request', Request::create('/'));
if (getenv('INSIGHTS_DB') === 'own' && (config('database.connections.'.config('database.default').'.host') !== $db['host'] || config('cache.default') !== 'array')) {
    exit("This is not the database of the test. Nothing was done.\n");
}

$wrong = $asked = 0;
function is(string $what, mixed $want, mixed $got): void
{
    $GLOBALS['asked']++;
    if ($want !== $got) {
        $GLOBALS['wrong']++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', mb_substr((string) json_encode($got, JSON_UNESCAPED_UNICODE), 0, 700), "\n";
    }
}

function near(string $what, float $want, ?float $got, float $by = 0.01): void
{
    is($what." ($want, got ".json_encode($got).')', true, $got !== null && abs($got - $want) <= $by * max(1, abs($want)));
}

/** @return array{int, mixed, float} the state, the answer and the milliseconds */
function ask(mixed $user, string $url, array $body = [], string $method = 'GET'): array
{
    global $app, $kernel;
    $app->forgetScopedInstances();
    $request = Request::create($url, $method, $method === 'GET' ? $body : [], server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $method === 'GET' ? null : (string) json_encode($body));
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    $app['auth']->guard('web')->setUser($user->fresh());
    $start = microtime(true);
    $response = $kernel->handle($request);
    $took = (microtime(true) - $start) * 1000;
    if ($response instanceof Symfony\Component\HttpFoundation\StreamedResponse) {
        ob_start();
        $response->sendContent();

        return [$response->getStatusCode(), ob_get_clean(), (microtime(true) - $start) * 1000];
    }

    return [$response->getStatusCode(), json_decode((string) $response->getContent(), true), $took];
}

function done(): never
{
    echo "{$GLOBALS['asked']} asked, {$GLOBALS['wrong']} wrong\n";
    exit($GLOBALS['wrong'] === 0 ? 0 : 1);
}
