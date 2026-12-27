<?php

declare(strict_types=1);

namespace Cadence\Training\Domain\Port;

use Cadence\Shared\Domain\TenantId;
use Cadence\Training\Domain\ValueObject\RaceCourse;

/** Read-only bridge to the race catalogue: the course of a program's target race, if it is a catalogued race. */
interface RaceCourseProvider
{
    public function forProgram(string $programId, TenantId $tenant): ?RaceCourse;
}
