<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Domain\Service\RaceName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** "St" now reads as "Saint" in race names: recompute the stored search key. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('races')->get(['id', 'name']) as $race) {
            DB::table('races')->where('id', $race->id)->update(['normalized_name' => RaceName::normalize((string) $race->name)]);
        }
    }

    public function down(): void
    {
    }
};
