<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Suivre": an athlete watches an upcoming edition.
        Schema::create('race_follows', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('tenant_id', 64);
            $table->uuid('race_id');
            $table->date('edition_date');
            $table->string('last_status', 16); // the registration last seen, to tell when it changes
            $table->boolean('reminded')->default(false); // "three weeks to go" already said
            $table->dateTime('followed_at');
            $table->unique(['tenant_id', 'race_id', 'edition_date']);
            $table->index(['race_id', 'edition_date']);
        });

        // What the follows raised, until the athlete has seen it.
        Schema::create('race_alerts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('tenant_id', 64);
            $table->uuid('race_id');
            $table->date('edition_date');
            $table->string('kind', 32);
            $table->dateTime('raised_at');
            $table->dateTime('read_at')->nullable();
            $table->index(['tenant_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_alerts');
        Schema::dropIfExists('race_follows');
    }
};
