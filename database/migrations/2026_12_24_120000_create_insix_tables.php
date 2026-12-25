<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Times are seconds since 1970 (UTC), so neither the clocks of summer nor the time zone of the panel can move a value.
        // One row holds the values of a stretch of time one after the other (php/Point.php): a table with a row for each minute would be twenty times as long.
        Schema::create('insix_strips', function (Blueprint $table): void {
            $table->unsignedTinyInteger('kind');
            $table->unsignedInteger('about');
            $table->unsignedTinyInteger('step');
            $table->unsignedInteger('start');
            $table->binary('data');
            $table->primary(['kind', 'about', 'step', 'start']);
            $table->index(['step', 'start']);
        });
        // One row for each server and day of the panel's time zone, for lists over all servers.
        Schema::create('insix_days', function (Blueprint $table): void {
            $table->unsignedInteger('server_id');
            $table->date('day');
            $table->unsignedSmallInteger('known');
            $table->unsignedSmallInteger('on');
            foreach (['cpu', 'cpu_high', 'cpu_most', 'memory', 'memory_high', 'memory_most', 'disk', 'rx', 'tx', 'players'] as $value) {
                $table->double($value)->nullable();
            }
            $table->unsignedInteger('players_most')->nullable();
            $table->unsignedSmallInteger('cpu_full');
            $table->unsignedSmallInteger('memory_full');
            $table->unsignedSmallInteger('crashes');
            $table->primary(['server_id', 'day']);
            $table->index('day');
        });
        // What each node said last: one row for a node, with all of its servers.
        Schema::create('insix_nodes', function (Blueprint $table): void {
            $table->unsignedInteger('node_id')->primary();
            $table->unsignedInteger('seen');
            $table->unsignedInteger('threads')->nullable();
            $table->unsignedInteger('threads_at')->default(0);
            $table->mediumText('last');
        });
        Schema::create('insix_marks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('at');
            $table->string('kind', 16);
            $table->string('text', 120)->nullable();
            $table->index(['server_id', 'at']);
            $table->index('at');
        });
        Schema::create('insix_state', function (Blueprint $table): void {
            $table->string('name', 16)->primary();
            $table->unsignedInteger('value');
        });
    }

    public function down(): void
    {
        foreach (['strips', 'days', 'nodes', 'marks', 'state'] as $table) {
            Schema::dropIfExists("insix_$table");
        }
    }
};
