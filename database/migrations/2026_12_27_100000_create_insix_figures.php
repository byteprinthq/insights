<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Figures handed in by other extensions, or asked from the game: one row for each name of a server ...
        Schema::create('insix_names', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('server_id');
            $table->string('name', 58);
            $table->unsignedInteger('seen');
            $table->double('value');
            $table->unique(['server_id', 'name']);
            $table->index('seen');
        });
        // ... and its values, many in one row as in insix_strips (php/Kept.php).
        Schema::create('insix_figures', function (Blueprint $table): void {
            $table->unsignedInteger('name_id');
            $table->unsignedTinyInteger('step');
            $table->unsignedInteger('start');
            $table->binary('data');
            $table->primary(['name_id', 'step', 'start']);
            $table->index(['step', 'start']);
        });
        // The Minecraft servers somebody wants asked for their ticks (php/Measure.php).
        Schema::create('insix_asked', function (Blueprint $table): void {
            $table->unsignedInteger('server_id')->primary();
            $table->unsignedInteger('user_id');
            $table->string('way', 10)->nullable();
            $table->unsignedTinyInteger('tries')->default(0);
            $table->unsignedInteger('at')->default(0);
            $table->unsignedInteger('told')->default(0);
            $table->string('last', 40)->nullable();
            $table->index('at');
        });
    }

    public function down(): void
    {
        foreach (['asked', 'figures', 'names'] as $table) {
            Schema::dropIfExists("insix_$table");
        }
    }
};
