<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* RaceCatalog — log of the catalogue sync passes (one row per source per run). Append-only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('race_sync_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('source', 32);
            $table->string('trigger', 16);
            $table->string('status', 16);
            $table->dateTime('started_at')->index();
            $table->dateTime('finished_at')->nullable();
            $table->unsignedInteger('read');
            $table->unsignedInteger('discovered');
            $table->unsignedInteger('editions_added');
            $table->unsignedInteger('revised');
            $table->unsignedInteger('unchanged');
            $table->unsignedInteger('rejected');
            $table->json('rejections');
            $table->string('error', 500)->nullable();
            $table->timestamps();

            $table->index(['source', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_sync_runs');
    }
};
