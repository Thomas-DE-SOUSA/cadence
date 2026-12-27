<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Races spotted on an aggregator, and what reading their official site gave. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('race_discoveries', function (Blueprint $table): void {
            $table->string('id', 191)->primary(); // the aggregator's page path
            $table->string('name');
            $table->date('race_date');
            $table->string('city');
            $table->string('department', 3);
            $table->string('official_url', 500)->nullable();
            $table->string('status', 16); // ADDED | NO_WEBSITE | UNREADABLE | FAILED
            $table->string('reason', 255)->nullable();
            $table->dateTime('tried_at');
            $table->index(['status', 'race_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_discoveries');
    }
};
