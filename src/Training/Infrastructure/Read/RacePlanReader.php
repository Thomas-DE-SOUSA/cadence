<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure\Read;

use Cadence\Shared\Clock\Clock;
use Cadence\Shared\Domain\TenantId;
use Cadence\Training\Domain\Model\TrainingProgram;
use Cadence\Training\Domain\Port\RaceCourseProvider;
use Cadence\Training\Domain\Port\RunHistoryProvider;
use Cadence\Training\Domain\Service\RaceEstimate;
use Cadence\Training\Domain\Service\RacePacing;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Everything the "Plan de course" page shows for a program: the paced plan on
 * the course, the saved settings, the realistic range and how it moved, the
 * key sessions, the heart-rate band, and the race as run once it is over.
 * Labels are French (UI strings).
 */
final readonly class RacePlanReader
{
    /** The course counts when it is within 10 % of the objective's distance. */
    private const SAME_COURSE = 0.1;

    private const MONTHS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

    public function __construct(
        private RaceCourseProvider $courses,
        private RunHistoryProvider $runs,
        private Clock $clock,
    ) {
    }

    /** @return array<string, mixed>|null null when the program has no race-time objective */
    public function plan(TrainingProgram $program, TenantId $tenant): ?array
    {
        $goal = $program->raceTimeObjective();
        if ($goal === null || $goal->targetDistanceMeters === null || $goal->targetSeconds === null) {
            return null;
        }
        $meters = $goal->targetDistanceMeters;
        $target = $goal->targetSeconds;
        $id = $program->id()->value;
        $course = $this->courses->forProgram($id, $tenant);
        $profiled = $course !== null && $course->profile !== [] && abs($course->distanceMeters - $meters) <= $meters * self::SAME_COURSE;
        $profile = $profiled ? $course->profile : [];
        $settings = $program->racePlan();
        $today = $this->clock->now()->format('Y-m-d');
        $raceDate = $program->targetRaceDate() !== null ? substr($program->targetRaceDate(), 0, 10) : null;

        return [
            'programId' => $id,
            'label' => $goal->label,
            'distanceMeters' => $meters,
            'gainMeters' => $profiled ? (int) ($course->elevationGainMeters ?? 0) : 0,
            'targetSeconds' => $target,
            'raceDate' => $raceDate,
            'startTime' => $settings->startTime,
            'profiled' => $profiled,
            'kilometres' => RacePacing::plan($meters, $target, $profile),
            'locks' => (object) $settings->locks,
            'markers' => array_map(static fn (array $m): array => ['id' => $m['id'], 'atMeters' => $m['at_meters'], 'kind' => $m['kind'], 'label' => $m['label']], $settings->markers),
            'profile' => $profile,
            'realistic' => $this->realistic($program, $tenant, $meters, $target, RacePacing::courseFactor($meters, $profile), $course !== null && $course->trail, $today, $raceDate),
            'heartRate' => $this->heartRate($tenant, $target),
            'conditions' => ['mud' => $settings->mud, 'wind' => $settings->wind],
            'weather' => null,
            'gelEveryMinutes' => $settings->gelEveryMinutes,
            'actual' => $raceDate !== null && $raceDate <= $today ? $this->actual($tenant, $raceDate, $meters) : null,
            'weatherUrl' => $course?->raceId !== null && $raceDate !== null && $raceDate >= $today ? "/races/{$course->raceId}/{$raceDate}/weather" : null,
        ];
    }

    /**
     * The card shown on Accueil, in the program and on the race page.
     *
     * @return array{programId: string, label: string, daysLeft: int|null, targetSeconds: int, realistic: array{lowSeconds: int, highSeconds: int}|null}|null
     */
    public function summary(TrainingProgram $program, TenantId $tenant): ?array
    {
        $goal = $program->raceTimeObjective();
        if ($goal === null || $goal->targetDistanceMeters === null || $goal->targetSeconds === null) {
            return null;
        }
        $today = $this->clock->now()->format('Y-m-d');
        $raceDate = $program->targetRaceDate() !== null ? substr($program->targetRaceDate(), 0, 10) : null;
        $course = $this->courses->forProgram($program->id()->value, $tenant);
        $profile = $course !== null && $course->profile !== [] && abs($course->distanceMeters - $goal->targetDistanceMeters) <= $goal->targetDistanceMeters * self::SAME_COURSE ? $course->profile : [];
        $estimate = RaceEstimate::at($this->runs->runsFor($tenant), $raceDate !== null ? min($today, $raceDate) : $today, $goal->targetDistanceMeters, RacePacing::courseFactor($goal->targetDistanceMeters, $profile), $course !== null && $course->trail);

        return [
            'programId' => $program->id()->value,
            'label' => $goal->label,
            'daysLeft' => $raceDate !== null ? (int) (new DateTimeImmutable($today))->diff(new DateTimeImmutable($raceDate))->format('%r%a') : null,
            'targetSeconds' => $goal->targetSeconds,
            'realistic' => $estimate === null ? null : ['lowSeconds' => $estimate['lowSeconds'], 'highSeconds' => $estimate['highSeconds']],
        ];
    }

    /** @return array<string, mixed>|null */
    private function realistic(TrainingProgram $program, TenantId $tenant, int $meters, int $target, float $courseFactor, bool $trail, string $today, ?string $raceDate): ?array
    {
        $runs = $this->runs->runsFor($tenant);
        $asOf = $raceDate !== null ? min($today, $raceDate) : $today;
        $estimate = RaceEstimate::at($runs, $asOf, $meters, $courseFactor, $trail);
        if ($estimate === null) {
            return null;
        }
        // From the program's start, at most the last 16 weeks.
        $from = max(substr($program->startDate(), 0, 10), (new DateTimeImmutable($asOf))->modify('-16 weeks')->format('Y-m-d'));
        $history = RaceEstimate::weekly($runs, $from, $asOf, $meters, $courseFactor, $trail);
        $effort = $estimate['effort'];

        $basis = [sprintf('%s km en %s (%s)', self::km($effort['meters']), self::clock($effort['seconds']), self::day($effort['date']))];
        if ($estimate['longestMeters'] > 0) {
            $basis[] = sprintf('plus longue sortie des 6 dernières semaines : %s km', self::km($estimate['longestMeters']));
        }
        $basis[] = sprintf('%s km/semaine en moyenne sur 4 semaines', self::km($estimate['weeklyMeters']));

        return [
            'lowSeconds' => $estimate['lowSeconds'],
            'highSeconds' => $estimate['highSeconds'],
            'basis' => $basis,
            'history' => array_map(static fn (array $w): array => ['week' => self::day($w['weekStart']), 'lowSeconds' => $w['lowSeconds'], 'highSeconds' => $w['highSeconds']], $history),
            'keySessions' => array_map(static fn (array $s): array => self::keySession($s), RaceEstimate::keySessions($runs, $asOf, $meters, $target, $courseFactor, $trail)),
        ];
    }

    /**
     * @param array{date: string, kind: string, meters: int, seconds: int, runs: int, effect: string} $s
     *
     * @return array{date: string, title: string, detail: string, effect: string}
     */
    private static function keySession(array $s): array
    {
        $effect = ['UP' => 'te rapproche de ton objectif', 'DOWN' => "t'en éloigne un peu", 'STEADY' => 'confirme ton niveau'][$s['effect']] ?? '';
        $pace = $s['meters'] > 0 ? self::clock((int) round($s['seconds'] / ($s['meters'] / 1000))).'/km' : '';

        return match ($s['kind']) {
            'LONG' => ['date' => self::day($s['date']), 'title' => 'Sortie longue '.self::km($s['meters']).' km', 'detail' => "{$pace} : {$effect}", 'effect' => $s['effect']],
            'RACE_PACE' => ['date' => self::day($s['date']), 'title' => self::km($s['meters']).' km à '.$pace, 'detail' => "allure course ou plus vite : {$effect}", 'effect' => $s['effect']],
            default => ['date' => 'semaine du '.self::day($s['date']), 'title' => 'Semaine écourtée', 'detail' => $s['runs'].' sortie'.($s['runs'] > 1 ? 's' : '').' seulement : la forme stagne', 'effect' => $s['effect']],
        };
    }

    /**
     * Race-effort heart-rate band from the athlete's max HR, by the race's length in time.
     *
     * @return array{low: int, high: int}|null
     */
    private function heartRate(TenantId $tenant, int $targetSeconds): ?array
    {
        $raw = DB::table('athlete_profiles')->where('tenant_id', $tenant->value)->value('profile');
        $max = is_string($raw) ? (int) ((json_decode($raw, true)['max_hr'] ?? 0)) : 0;
        if ($max < 140 || $max > 230) {
            return null;
        }
        [$low, $high] = $targetSeconds > 7200 ? [0.82, 0.87] : ($targetSeconds > 3600 ? [0.85, 0.89] : [0.88, 0.92]);

        return ['low' => (int) round($max * $low), 'high' => (int) round($max * $high)];
    }

    /** @return list<array{fromMeters: int, toMeters: int, paceSecondsPerKm: int, elapsedSeconds: int, heartRate: null}>|null */
    private function actual(TenantId $tenant, string $raceDate, int $meters): ?array
    {
        $splits = $this->runs->raceDaySplits($tenant, $raceDate, $meters);
        if ($splits === null) {
            return null;
        }
        $out = [];
        $at = 0;
        $elapsed = 0;
        foreach ($splits as $s) {
            $elapsed += $s['seconds'];
            $out[] = ['fromMeters' => $at, 'toMeters' => $at + $s['meters'], 'paceSecondsPerKm' => (int) round($s['seconds'] / ($s['meters'] / 1000)), 'elapsedSeconds' => $elapsed, 'heartRate' => null];
            $at += $s['meters'];
        }

        return $out;
    }

    private static function day(string $date): string
    {
        $d = new DateTimeImmutable($date);

        return $d->format('j').' '.self::MONTHS[(int) $d->format('n') - 1];
    }

    private static function km(int $meters): string
    {
        return str_replace('.', ',', (string) round($meters / 1000, $meters % 1000 === 0 ? 0 : 1));
    }

    private static function clock(int $seconds): string
    {
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return $h > 0 ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
    }
}
