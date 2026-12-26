<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('race_tracks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('race_id')->constrained('races')->cascadeOnDelete();
            $table->string('edition_date', 10);
            $table->unsignedInteger('event_distance_meters');
            $table->unsignedInteger('distance_meters');
            $table->unsignedInteger('elevation_gain_meters')->nullable();
            $table->json('points');
            $table->timestamp('attached_at');
            $table->timestamps();

            // One course per event; read per edition and per race.
            $table->unique(['race_id', 'edition_date', 'event_distance_meters']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_tracks');
    }
};
