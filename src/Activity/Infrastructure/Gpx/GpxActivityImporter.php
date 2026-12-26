<?php

declare(strict_types=1);

namespace Cadence\Activity\Infrastructure\Gpx;

use Cadence\Activity\Application\UseCase\ImportActivity\ImportActivityInput;
use Cadence\Activity\Application\UseCase\ImportActivity\ImportActivityUseCase;
use Cadence\Activity\Application\UseCase\RecordActivity\SplitInput;
use Cadence\Activity\Domain\Exception\DuplicateActivity;
use Cadence\Activity\Infrastructure\Persistence\Eloquent\ActivityModel;
use Cadence\Shared\Application\ExecutionContext;
use Cadence\Shared\Domain\TenantId;
use RuntimeException;

/**
 * A recorded GPX → an activity of the athlete (with its route and profile).
 * Importing the same file twice gives back the activity already there.
 */
final class GpxActivityImporter
{
    public function __construct(private readonly ImportActivityUseCase $useCase)
    {
    }

    /**
     * @return array{activityId: string, imported: bool} imported = false when it was already there
     *
     * @throws RuntimeException with a message for the athlete when the file is not a usable run
     */
    public function import(string $xml, TenantId $tenant): array
    {
        $summary = GpxParser::summary($xml);
        if ($summary === null || $summary['splits'] === []) {
            throw new RuntimeException('Ce fichier GPX ne contient pas de tracé exploitable.');
        }

        $existing = fn (): ?string => ActivityModel::query()->where('tenant_id', $tenant->value)
            ->where('source', 'GPX')->where('external_id', $summary['externalId'])->value('id');

        try {
            $output = $this->useCase->execute(
                new ImportActivityInput(
                    source: 'GPX',
                    externalId: $summary['externalId'],
                    occurredAt: $summary['occurredAt'],
                    distanceMeters: $summary['distanceMeters'],
                    movingSeconds: $summary['movingSeconds'],
                    elapsedSeconds: $summary['elapsedSeconds'],
                    elevationGainMeters: $summary['elevationGainMeters'],
                    splits: array_map(
                        static fn (array $s): SplitInput => new SplitInput($s['index'], $s['distanceMeters'], $s['durationSeconds'], $s['elevationMeters']),
                        $summary['splits'],
                    ),
                ),
                new ExecutionContext($tenant),
            );
        } catch (DuplicateActivity) {
            $id = $existing();
            if ($id === null) {
                throw new RuntimeException('Cette sortie semble déjà enregistrée.');
            }

            return ['activityId' => $id, 'imported' => false];
        }

        if (! $output->imported || $output->activityId === null) {
            $id = $existing();
            if ($id === null) {
                throw new RuntimeException('Cette activité est déjà importée.');
            }

            return ['activityId' => $id, 'imported' => false];
        }

        // Attach the route + profile (read-side enrichment, outside the aggregate).
        ActivityModel::query()->whereKey($output->activityId)->update([
            'track' => $summary['track'],
            'stream' => $summary['stream'],
        ]);

        return ['activityId' => $output->activityId, 'imported' => true];
    }
}
