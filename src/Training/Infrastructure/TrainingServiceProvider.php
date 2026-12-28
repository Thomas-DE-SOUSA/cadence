<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure;

use Cadence\Training\Domain\Port\ActivitySummaryProvider;
use Cadence\Training\Domain\Port\CyclePlanner;
use Cadence\Training\Domain\Port\CycleRepository;
use Cadence\Training\Domain\Port\TrainingProgramRepository;
use Cadence\Training\Infrastructure\Ai\AnthropicCyclePlanner;
use Cadence\Training\Infrastructure\Ai\FallbackCyclePlanner;
use Cadence\Training\Infrastructure\Ai\GeminiCyclePlanner;
use Cadence\Shared\Infrastructure\Ai\AnthropicClient;
use Cadence\Training\Infrastructure\Http\Controller\AssignActivityController;
use Cadence\Training\Infrastructure\Http\Controller\AssignSessionActivityController;
use Cadence\Training\Infrastructure\Http\Controller\RescheduleSessionController;
use Cadence\Training\Infrastructure\Http\Controller\CompleteCycleController;
use Cadence\Training\Infrastructure\Http\Controller\CreateProgramController;
use Cadence\Training\Infrastructure\Http\Controller\GenerateCycleController;
use Cadence\Training\Infrastructure\Http\Controller\RegenerateCycleController;
use Cadence\Training\Infrastructure\Http\Controller\ShowProgramController;
use Cadence\Training\Infrastructure\Http\Controller\ShowProgramsController;
use Cadence\Training\Infrastructure\Http\Controller\UnassignActivityController;
use Cadence\Training\Infrastructure\Persistence\Eloquent\EloquentCycleRepository;
use Cadence\Training\Infrastructure\Persistence\Eloquent\EloquentTrainingProgramRepository;
use Cadence\Training\Infrastructure\Provider\EloquentActivitySummaryProvider;
use Cadence\Training\Infrastructure\Read\ProgramView;
use Cadence\Shared\Infrastructure\Ai\GeminiClient;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

final class TrainingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TrainingProgramRepository::class, EloquentTrainingProgramRepository::class);
        $this->app->bind(ActivitySummaryProvider::class, EloquentActivitySummaryProvider::class);
        $this->app->bind(\Cadence\Training\Domain\Port\RaceCourseProvider::class, \Cadence\Training\Infrastructure\Provider\CatalogRaceCourseProvider::class);
        $this->app->bind(\Cadence\Training\Domain\Port\RunHistoryProvider::class, \Cadence\Training\Infrastructure\Provider\EloquentRunHistoryProvider::class);
        $this->app->bind(CycleRepository::class, EloquentCycleRepository::class);
        // Claude plans the cycles (up to 4 min, PHP's limit raised by the controllers); Gemini steps in when Claude cannot answer.
        $this->app->bind(CyclePlanner::class, static fn (): FallbackCyclePlanner => new FallbackCyclePlanner(
            new AnthropicCyclePlanner(new AnthropicClient(
                (string) config('services.anthropic.key', ''),
                (string) config('services.anthropic.planner_model', 'claude-sonnet-5-5'),
                budgetSeconds: 240.0,
                effort: 'medium',
                fallback: true,
            )),
            new GeminiCyclePlanner(new GeminiClient((string) config('services.gemini.key', ''), (string) config('services.gemini.model'))),
        ));
    }

    public function boot(): void
    {
        Route::middleware(['web', 'auth'])->prefix('program')->group(function (): void {
            Route::get('/', ShowProgramsController::class)->name('programs.index');
            Route::get('/new', fn () => Inertia::render('ProgramForm', ['plans' => ProgramView::plans()]))->name('programs.create');
            Route::post('/', CreateProgramController::class)->name('programs.store');
            Route::get('/{id}', ShowProgramController::class)->name('programs.show');
            Route::patch('/{id}/race', \Cadence\Training\Infrastructure\Http\Controller\TargetRaceController::class)->name('programs.race');
            Route::put('/{id}/objectives', \Cadence\Training\Infrastructure\Http\Controller\ReviseObjectivesController::class)->name('programs.objectives');
            Route::get('/{id}/race-plan', \Cadence\Training\Infrastructure\Http\Controller\ShowRacePlanController::class)->name('programs.race-plan');
            Route::put('/{id}/race-plan', \Cadence\Training\Infrastructure\Http\Controller\ReviseRacePlanController::class)->name('programs.race-plan.save');
            Route::post('/{id}/assign', AssignActivityController::class)->name('programs.assign');
            Route::post('/{id}/remove', UnassignActivityController::class)->name('programs.unassign');
            Route::post('/{id}/generate-cycle', GenerateCycleController::class)->name('programs.generate-cycle');
            Route::post('/{id}/cycles/{cycleId}/complete', CompleteCycleController::class)->name('programs.complete-cycle');
            Route::post('/{id}/cycles/{cycleId}/regenerate', RegenerateCycleController::class)->name('programs.regenerate-cycle');
            Route::post('/{id}/cycles/{cycleId}/day', AssignSessionActivityController::class)->name('programs.assign-day');
            Route::post('/{id}/cycles/{cycleId}/day/move', RescheduleSessionController::class)->name('programs.reschedule-day');
        });
    }
}
