<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('race_participations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('tenant_id', 64);
            $table->foreignUuid('race_id')->constrained('races')->cascadeOnDelete();
            $table->string('edition_date', 10);
            $table->unsignedInteger('event_distance_meters')->nullable();
            $table->uuid('activity_id');
            $table->timestamp('recorded_at');
            $table->timestamps();

            // One per athlete and edition; read per athlete and race(s).
            $table->unique(['tenant_id', 'race_id', 'edition_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_participations');
    }
};
