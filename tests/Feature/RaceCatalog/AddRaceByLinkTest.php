<?php

declare(strict_types=1);

use Cadence\RaceCatalog\Application\Port\ExtractedRace;
use Cadence\RaceCatalog\Application\Port\RaceExtractor;
use Cadence\RaceCatalog\Infrastructure\Geo\GeoplateformeGeocoder;
use Cadence\RaceCatalog\Infrastructure\Link\HttpRacePageReader;
use Cadence\Shared\Clock\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Fakes\FixedClock;
use Tests\Support\Fakes\StubRaceExtractor;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->app->instance(Clock::class, FixedClock::at('2026-12-27T10:00:00+00:00'));
    config(['cadence.trailfinder.admins' => ['test@example.test']]);
    $this->app->instance(RaceExtractor::class, new StubRaceExtractor(new ExtractedRace('Trail des Chaos', '2027-05-30', 'Huelgoat', '29', null, null, [
        ['name' => '', 'distanceMeters' => 15000, 'elevationGainMeters' => 420, 'kind' => 'TRAIL', 'priceCents' => 1500],
    ], 'MEDIUM')));
    Http::fake([
        'https://chaos.example/robots.txt' => Http::response("User-agent: *\nDisallow: /admin/"),
        'https://chaos.example/app' => Http::response('<html><head><title>Chaos</title><script src="/app.js"></script></head><body><div id="root"></div></body></html>'),
        'https://chaos.example/*' => Http::response('<html><head><title>Trail des Chaos 2027</title></head><body><p>'.str_repeat('Le Trail des Chaos, dimanche 30 mai 2027 à Huelgoat : 15 km, 420 m D+. ', 4).'</p></body></html>'),
        GeoplateformeGeocoder::ENDPOINT.'*' => Http::response(['features' => [['geometry' => ['coordinates' => [-3.7464, 48.3622]], 'properties' => ['context' => '29, Finistère, Bretagne']]]]),
    ]);
});

describe('Feature: "Ajouter une course" by link', function (): void {
    it('analyses the page, then adds the draft and opens the race', function (): void {
        $this->postJson('/races/link/analyse', ['url' => 'https://chaos.example/trail'])
            ->assertOk()
            ->assertJsonPath('race.name', 'Trail des Chaos')
            ->assertJsonPath('race.events.0.name', '15 km')
            ->assertJsonPath('race.confidence', 'MEDIUM')
            ->assertJsonPath('race.duplicateOf', null);
        Http::assertSent(fn (HttpRequest $r): bool => $r->url() === 'https://chaos.example/trail' && $r->hasHeader('User-Agent', HttpRacePageReader::USER_AGENT));

        $response = $this->post('/races/link');
        $raceId = (string) DB::table('races')->value('id');
        $response->assertRedirect("/races/{$raceId}/2027-05-30");

        $this->get("/races/{$raceId}/2027-05-30")->assertInertia(fn (Assert $p) => $p
            ->where('race.name', 'Trail des Chaos')
            ->where('race.officialUrl', 'https://chaos.example/trail')
            ->where('race.sources.0', ['name' => 'Lien ajouté', 'url' => 'https://chaos.example/trail', 'readAt' => null]));
        $this->post('/races/link')->assertSessionHasErrors('url');
    });

    it('never reads a page its robots.txt disallows', function (): void {
        $this->postJson('/races/link/analyse', ['url' => 'https://chaos.example/admin/race'])
            ->assertStatus(422)->assertJsonPath('message', 'Ce site ne permet pas de lire ses pages automatiquement. Colle plutôt le lien du site officiel de la course.');
        Http::assertNotSent(fn (HttpRequest $r): bool => str_contains($r->url(), '/admin/'));
    });

    it('says when a site blocks robots, and points to the official site', function (): void {
        Http::fake(['https://blocked.example/*' => fn (HttpRequest $r) => str_ends_with($r->url(), 'robots.txt') ? Http::response('', 404) : Http::response('Security Checkpoint', 429)]);

        $this->postJson('/races/link/analyse', ['url' => 'https://blocked.example/event/1'])
            ->assertStatus(422)->assertJsonPath('message', 'Ce site ne permet pas de lire ses pages automatiquement. Colle plutôt le lien du site officiel de la course.');
    });

    it('says when the page is drawn by JavaScript and has nothing to read', function (): void {
        $this->postJson('/races/link/analyse', ['url' => 'https://chaos.example/app'])->assertStatus(422)->assertJsonPath('message', fn (string $m): bool => str_contains($m, 'JavaScript'));
    });

    it('is for the catalogue admins only', function (): void {
        config(['cadence.trailfinder.admins' => []]);
        $this->postJson('/races/link/analyse', ['url' => 'https://chaos.example/trail'])->assertForbidden();
        $this->post('/races/link')->assertForbidden();
    });
});

it('keeps the page text and its structured data', function (): void {
    $text = HttpRacePageReader::text('<html><head><title>X &amp; Y</title><script type="application/ld+json">{"@type":"Event","startDate":"2027-05-30"}</script><style>p{}</style></head><body><script>var a=1</script><h1>Trail</h1><p>32&nbsp;km</p></body></html>');

    expect($text)->toContain('Titre : X & Y')->toContain('"startDate":"2027-05-30"')->toContain("Trail\n32 km")->not->toContain('var a');
});
