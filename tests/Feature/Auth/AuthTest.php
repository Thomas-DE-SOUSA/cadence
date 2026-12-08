<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

/** Drop the in-memory user the global beforeEach signs in, to test as a guest. */
function asGuest(): void
{
    Auth::forgetGuards();
}

describe('Feature: Authentication & multi-account', function (): void {
    it('redirects guests to the login page', function (): void {
        asGuest();

        $this->get('/')->assertRedirect('/login');
        $this->get('/program')->assertRedirect('/login');
        $this->get('/paces')->assertRedirect('/login');
    });

    it('keeps sign-up closed: accounts are created by the owner only', function (): void {
        asGuest();

        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Mallory',
            'email' => 'mallory@example.test',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertNotFound();

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'mallory@example.test']);
    });

    it('logs a user in with valid credentials and rejects bad ones', function (): void {
        asGuest();
        User::factory()->create([
            'email' => 'bob@example.test',
            'password' => Hash::make('secret1234'),
            'tenant_id' => 'tenant-bob',
        ]);

        $this->post('/login', ['email' => 'bob@example.test', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => 'bob@example.test', 'password' => 'secret1234'])
            ->assertRedirect('/');
        $this->assertAuthenticated();
    });

    it('locks an email out after five failed attempts, even with the right password', function (): void {
        asGuest();
        User::factory()->create([
            'email' => 'carol@example.test',
            'password' => Hash::make('secret1234'),
            'tenant_id' => 'tenant-carol',
        ]);

        foreach (range(1, 5) as $_) {
            $this->post('/login', ['email' => 'carol@example.test', 'password' => 'wrong'])
                ->assertSessionHasErrors('email');
        }

        $this->post('/login', ['email' => 'carol@example.test', 'password' => 'secret1234'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    });

    it('resets the failed-attempt counter after a successful login', function (): void {
        asGuest();
        User::factory()->create([
            'email' => 'dave@example.test',
            'password' => Hash::make('secret1234'),
            'tenant_id' => 'tenant-dave',
        ]);

        foreach (range(1, 4) as $_) {
            $this->post('/login', ['email' => 'dave@example.test', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'dave@example.test', 'password' => 'secret1234'])
            ->assertRedirect('/');
        $this->post('/logout');

        foreach (range(1, 4) as $_) {
            $this->post('/login', ['email' => 'dave@example.test', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'dave@example.test', 'password' => 'secret1234'])
            ->assertRedirect('/');
        $this->assertAuthenticated();
    });

    it('isolates activity data between accounts', function (): void {
        $alice = User::factory()->create(['tenant_id' => 'tenant-alice']);
        $bob = User::factory()->create(['tenant_id' => 'tenant-bob']);

        // Alice records an activity — it must land under HER tenant, not the fallback.
        $this->actingAs($alice)->post('/activities', [
            'occurred_at' => '2026-08-19T18:00:00+00:00',
            'source' => 'MANUAL',
            'distance_meters' => 10010,
            'moving_seconds' => 2555,
            'elapsed_seconds' => 2653,
            'elevation_gain_meters' => 32,
        ])->assertRedirect();

        $this->assertDatabaseHas('activities', ['tenant_id' => 'tenant-alice']);
        $this->assertDatabaseMissing('activities', ['tenant_id' => 'tenant-bob']);

        // Bob's dashboard sees none of Alice's data.
        $this->actingAs($bob)->get('/')->assertInertia(
            fn ($page) => $page->component('History')->where('activities', [])
        );
    });
});
