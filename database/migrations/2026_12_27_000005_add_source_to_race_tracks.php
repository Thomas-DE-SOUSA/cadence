<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('race_tracks', function (Blueprint $table): void {
            // Where a GPX fetched from a link comes from, to credit it ("TraceDeTrail").
            $table->string('source_name', 80)->nullable();
            $table->string('source_url', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('race_tracks', function (Blueprint $table): void {
            $table->dropColumn(['source_name', 'source_url']);
        });
    }
};
