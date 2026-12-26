<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * RaceCatalog — the global race catalogue (not tenant-scoped: shared by every
 * athlete, filled by the nightly sync). Editions and their events are stored as
 * JSON on the race (the aggregate is always loaded whole); first/last edition
 * dates are denormalised so a search can pre-filter in SQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('races', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 160);
            $table->string('normalized_name', 160)->index();
            $table->string('city', 120);
            $table->string('department', 3)->nullable();
            $table->double('latitude');
            $table->double('longitude');
            $table->json('editions');
            $table->date('first_edition_date');
            $table->date('last_edition_date')->index();
            $table->unsignedInteger('version');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['latitude', 'longitude']);
        });

        Schema::create('race_source_refs', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('race_id')->constrained('races')->cascadeOnDelete();
            $table->string('source', 32);
            $table->string('external_id', 191);
            $table->timestamps();

            $table->unique(['source', 'external_id']);
            $table->index('race_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_source_refs');
        Schema::dropIfExists('races');
    }
};
