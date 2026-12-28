<?php

declare(strict_types=1);

namespace Insights;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Events\ActivityLogged;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

final class InsightsProvider extends ExtensionProvider
{
    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $say = fn (string $key): string => (string) trans("ext-insights::settings.$key");
        $this->registerPermissions($say('rights'), ['view' => $say('right_view')]);
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('players', 'players', true, ['boolean'])->field('toggle')->label($say('players'))->help($say('players_help')),
            Setting::make('box', 'box', true, ['boolean'])->field('toggle')->frontend()->frontendType('boolean')->label($say('box'))->help($say('box_help')),
            Setting::make('days', 'days', 365, ['integer', 'in:'.implode(',', Settings::DAYS)])->field('select', array_map(fn (int $days): array => ['value' => $days, 'label' => $say("days_$days")], Settings::DAYS))->label($say('days'))->help($say('days_help')),
        ]));
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        $this->registerSchedule(function (Schedule $schedule): void {
            $schedule->call(Collect::now(...))->everyMinute()->when(Collect::waits(...))->name('insights:look')->withoutOverlapping(5);
            $schedule->call(Collect::sweep(...))->dailyAt('04:50')->name('insights:sweep')->withoutOverlapping(60);
        });
        Figures::listen();
        $this->listenToServerOperations(Marks::operation(...));
        Event::listen(ActivityLogged::class, static function (ActivityLogged $event): void {
            Marks::written($event);
        });
        Server::deleted(static function (Server $server): void {
            rescue(fn () => Collect::forget(Strips::SERVER, $server->id));
        });
        Node::deleted(static function (Node $node): void {
            rescue(fn () => Collect::forget(Strips::NODE, $node->id));
        });
        // The panel forgets settings by itself when an extension is removed, but not tables. By then the files are gone, so nothing of them is used here.
        Event::listen(static function (ExtensionRemoved $event): void {
            if ($event->identifier === 'insights') {
                foreach (['strips', 'days', 'nodes', 'marks', 'state', 'names', 'figures', 'asked'] as $table) {
                    Schema::dropIfExists("insix_$table");
                }
                DB::table('migrations')->where('migration', 'like', '%_create_insix_%')->delete();
            }
        });
    }
}
