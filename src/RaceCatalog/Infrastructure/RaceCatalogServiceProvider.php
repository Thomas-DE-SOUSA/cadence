<?php

declare(strict_types=1);

namespace Cadence\RaceCatalog\Infrastructure;

use Cadence\RaceCatalog\Application\Port\AthleteRuns;
use Cadence\RaceCatalog\Application\Port\ElevationLookup;
use Cadence\RaceCatalog\Application\Port\Geocoder;
use Cadence\RaceCatalog\Application\Port\SyncRequests;
use Cadence\RaceCatalog\Application\UseCase\RecordListing\RecordListingUseCase;
use Cadence\RaceCatalog\Application\UseCase\SyncCatalog\SyncCatalogUseCase;
use Cadence\RaceCatalog\Domain\Port\RaceRepository;
use Cadence\RaceCatalog\Domain\Port\SyncRunRepository;
use Cadence\RaceCatalog\Infrastructure\Console\SyncRacesCommand;
use Cadence\RaceCatalog\Infrastructure\Console\TidyCityNamesCommand;
use Cadence\RaceCatalog\Domain\Port\ParticipationRepository;
use Cadence\RaceCatalog\Domain\Port\RaceTrackRepository;
use Cadence\RaceCatalog\Infrastructure\Http\Controller\RecordParticipationController;
use Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent\EloquentParticipationRepository;
use Cadence\RaceCatalog\Infrastructure\Provider\ActivityAthleteRuns;
use Cadence\RaceCatalog\Infrastructure\Geo\GeoplateformeElevation;
use Cadence\RaceCatalog\Infrastructure\Geo\GeoplateformeGeocoder;
use Cadence\RaceCatalog\Application\Port\RaceExtractor;
use Cadence\RaceCatalog\Application\Port\RacePageReader;
use Cadence\RaceCatalog\Application\Port\TrackLinkReader;
use Cadence\RaceCatalog\Infrastructure\Http\Controller\AddRaceByLinkController;
use Cadence\RaceCatalog\Infrastructure\Http\Controller\AttachTrackController;
use Cadence\RaceCatalog\Infrastructure\Http\Controller\AttachTrackFromLinkController;
use Cadence\RaceCatalog\Infrastructure\Link\AnthropicRaceExtractor;
use Cadence\RaceCatalog\Infrastructure\Link\HttpRacePageReader;
use Cadence\RaceCatalog\Infrastructure\Link\HttpTrackLinkReader;
use Cadence\RaceCatalog\Infrastructure\Source\AiElevationGains;
use Cadence\Shared\Infrastructure\Ai\AnthropicClient;
use Cadence\RaceCatalog\Infrastructure\Http\Controller\CorrectRaceController;
use Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent\EloquentRaceTrackRepository;
use Cadence\RaceCatalog\Infrastructure\Http\Controller\SuggestPlacesController;
use Cadence\RaceCatalog\Infrastructure\Http\Controller\ShowSourcesController;
use Cadence\RaceCatalog\Infrastructure\Http\Controller\ShowRaceController;
use Cadence\RaceCatalog\Infrastructure\Http\Controller\SearchRacesController;
use Cadence\RaceCatalog\Infrastructure\Http\Controller\RemoveTrackController;
use Cadence\RaceCatalog\Infrastructure\Http\Controller\RequestSyncController;
use Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent\EloquentRaceRepository;
use Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent\EloquentSyncRunRepository;
use Cadence\RaceCatalog\Infrastructure\Provider\CacheSyncRequests;
use Cadence\RaceCatalog\Infrastructure\Source\DataTourisme\DataTourismeSource;
use Cadence\RaceCatalog\Infrastructure\Source\Klikego\KlikegoSource;
use Cadence\RaceCatalog\Infrastructure\Source\Adeorun\AdeorunSource;
use Cadence\RaceCatalog\Infrastructure\Source\Finishers\FinishersDiscoverySource;
use Cadence\RaceCatalog\Infrastructure\Source\Protiming\ProtimingSource;
use Cadence\Shared\Clock\Clock;
use Cadence\Shared\Identifier\IdGenerator;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Trailfinder — the race catalogue and its nightly sync. */
final class RaceCatalogServiceProvider extends ServiceProvider
{
    /** Every source the sync reads, in order. Each must respect its site's robots.txt and terms. */
    private const SOURCES = [DataTourismeSource::class, KlikegoSource::class, ProtimingSource::class, AdeorunSource::class, FinishersDiscoverySource::class];

    public function register(): void
    {
        $this->app->bind(RaceRepository::class, EloquentRaceRepository::class);
        $this->app->bind(SyncRunRepository::class, EloquentSyncRunRepository::class);
        $this->app->bind(Geocoder::class, GeoplateformeGeocoder::class);
        $this->app->bind(SyncRequests::class, CacheSyncRequests::class);
        $this->app->bind(RaceTrackRepository::class, EloquentRaceTrackRepository::class);
        $this->app->bind(ElevationLookup::class, GeoplateformeElevation::class);
        $this->app->bind(ParticipationRepository::class, EloquentParticipationRepository::class);
        $this->app->bind(\Cadence\RaceCatalog\Domain\Port\WeatherSource::class, \Cadence\RaceCatalog\Infrastructure\Weather\OpenMeteoWeather::class);
        $this->app->bind(\Cadence\RaceCatalog\Domain\Port\RaceFollowRepository::class, \Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent\EloquentRaceFollowRepository::class);
        $this->app->bind(\Cadence\RaceCatalog\Domain\Port\RaceAlertRepository::class, \Cadence\RaceCatalog\Infrastructure\Persistence\Eloquent\EloquentRaceAlertRepository::class);
        $this->app->bind(AthleteRuns::class, ActivityAthleteRuns::class);
        $this->app->bind(RacePageReader::class, HttpRacePageReader::class);
        $this->app->bind(TrackLinkReader::class, HttpTrackLinkReader::class);
        $this->app->bind(AiElevationGains::class, fn (Application $app): AiElevationGains => new AiElevationGains(
            new AnthropicClient((string) config('services.anthropic.key', ''), (string) config('services.anthropic.model', 'claude-haiku-4-5')),
            $app->make(\Illuminate\Contracts\Cache\Repository::class),
        ));
        $this->app->bind(RaceExtractor::class, fn (): AnthropicRaceExtractor => new AnthropicRaceExtractor(new AnthropicClient(
            (string) config('services.anthropic.key', ''),
            (string) config('services.anthropic.model', 'claude-haiku-4-5'),
        )));
        $this->app->when([ProtimingSource::class, KlikegoSource::class, HttpTrackLinkReader::class])->needs('$pauseMs')->giveConfig('cadence.trailfinder.pause_ms');
        // Adeorun asks for 10 s between pages (robots.txt crawl-delay); tests set the pause to 0.
        $this->app->when(AdeorunSource::class)->needs('$pauseMs')->give(static fn (): int => (int) config('cadence.trailfinder.pause_ms') > 0 ? 10_000 : 0);
        // Discovery through Finishers: 3 s between its pages, a few official sites read per night.
        $this->app->when(FinishersDiscoverySource::class)->needs('$pauseMs')->give(static fn (): int => (int) config('cadence.trailfinder.pause_ms') > 0 ? 3000 : 0);
        $this->app->when(FinishersDiscoverySource::class)->needs('$perNight')->giveConfig('cadence.trailfinder.discoveries_per_night');
        $this->app->tag(self::SOURCES, 'race-catalog.sources');
        $this->app->bind(SyncCatalogUseCase::class, fn (Application $app): SyncCatalogUseCase => new SyncCatalogUseCase(
            $app->tagged('race-catalog.sources'),
            $app->make(RecordListingUseCase::class),
            $app->make(SyncRunRepository::class),
            $app->make(IdGenerator::class),
            $app->make(Clock::class),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([SyncRacesCommand::class, TidyCityNamesCommand::class, \Cadence\RaceCatalog\Infrastructure\Console\WatchFollowedRacesCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('races:sync')->dailyAt((string) config('cadence.trailfinder.sync_at'))->withoutOverlapping()->onOneServer();
            $schedule->command('races:sync --if-requested')->everyMinute()->withoutOverlapping()->onOneServer();
        });

        Route::middleware(['web', 'auth'])->prefix('races')->group(function (): void {
            Route::get('/', SearchRacesController::class)->name('races.index');
            Route::get('/places', SuggestPlacesController::class)->name('races.places');
            Route::post('/alerts/{alertId}/read', [\Cadence\RaceCatalog\Infrastructure\Http\Controller\FollowRaceController::class, 'read'])->name('races.alerts.read');
            Route::get('/prep', \Cadence\RaceCatalog\Infrastructure\Http\Controller\PrepRacesController::class)->name('races.prep');
            Route::get('/find', \Cadence\RaceCatalog\Infrastructure\Http\Controller\FindRacesController::class)->name('races.find');
            Route::get('/sources', ShowSourcesController::class)->name('races.sources');
            Route::post('/sync', RequestSyncController::class)->name('races.sync');
            Route::post('/link/analyse', [AddRaceByLinkController::class, 'analyse'])->name('races.link.analyse');
            Route::post('/link', [AddRaceByLinkController::class, 'store'])->name('races.link.store');
            Route::post('/{raceId}/{date}/participation', [RecordParticipationController::class, 'store'])->where('date', '\\d{4}-\\d{2}-\\d{2}')->name('races.participation.store');
            Route::delete('/{raceId}/{date}/participation', [RecordParticipationController::class, 'destroy'])->where('date', '\\d{4}-\\d{2}-\\d{2}')->name('races.participation.destroy');
            Route::get('/{raceId}/{date}/weather', \Cadence\RaceCatalog\Infrastructure\Http\Controller\RaceWeatherController::class)->where('date', '\d{4}-\d{2}-\d{2}')->name('races.weather');
            Route::post('/{raceId}/{date}/follow', [\Cadence\RaceCatalog\Infrastructure\Http\Controller\FollowRaceController::class, 'follow'])->where('date', '\d{4}-\d{2}-\d{2}')->name('races.follow');
            Route::delete('/{raceId}/{date}/follow', [\Cadence\RaceCatalog\Infrastructure\Http\Controller\FollowRaceController::class, 'unfollow'])->where('date', '\d{4}-\d{2}-\d{2}')->name('races.unfollow');
            Route::post('/{raceId}/{date}/tracks', AttachTrackController::class)->where('date', '\\d{4}-\\d{2}-\\d{2}')->name('races.tracks.attach');
            Route::post('/{raceId}/{date}/tracks/link', AttachTrackFromLinkController::class)->where('date', '\d{4}-\d{2}-\d{2}')->name('races.tracks.link');
            Route::delete('/{raceId}/{date}/tracks/{event}', RemoveTrackController::class)->where(['date' => '\d{4}-\d{2}-\d{2}', 'event' => '\d+'])->name('races.tracks.remove');
            Route::patch('/{raceId}/{date}', CorrectRaceController::class)->where('date', '\\d{4}-\\d{2}-\\d{2}')->name('races.correct');
            Route::get('/{raceId}/{date}', ShowRaceController::class)->where('date', '\\d{4}-\\d{2}-\\d{2}')->name('races.show');
        });
    }
}
