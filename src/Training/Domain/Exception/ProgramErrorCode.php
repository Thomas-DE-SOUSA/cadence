<?php

declare(strict_types=1);

namespace Cadence\Training\Domain\Exception;

use Cadence\Shared\Domain\ErrorCode;

enum ProgramErrorCode: string implements ErrorCode
{
    case NAME_REQUIRED = 'PROGRAM_NAME_REQUIRED';
    case NOT_FOUND = 'PROGRAM_NOT_FOUND';
    case RACE_INVALID = 'PROGRAM_RACE_INVALID';
    case OBJECTIVE_INVALID = 'PROGRAM_OBJECTIVE_INVALID';
    case RACE_PLAN_INVALID = 'PROGRAM_RACE_PLAN_INVALID';
    case CYCLE_GENERATION_NOT_ALLOWED = 'CYCLE_GENERATION_NOT_ALLOWED';
}
