<?php

use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->headers = ['X-Frontend-Key' => config('app.frontend_key'), 'Accept' => 'application/json'];
});

test('user can change the check interval of several own sites at once', function () {
    $user = User::factory()->create();
    $selected = Site::factory()->count(3)->for($user)->create(['update_interval' => 60]);
    $other = Site::factory()->for($user)->create(['update_interval' => 60]);
    Sanctum::actingAs($user);

    $this->patchJson(route('v1.sites.bulk-interval'), [
        'site_ids' => $selected->modelKeys(),
        'update_interval' => 900,
    ], $this->headers)
        ->assertOk()
        ->assertExactJson(['updated' => 3, 'update_interval' => 900]);

    $selected->each(fn (Site $site) => expect($site->fresh()->update_interval)->toBe(900));
    expect($other->fresh()->update_interval)->toBe(60)
        ->and(Cache::get("user_sites_gen:{$user->id}"))->toBe(1);
});

test('foreign sites are ignored', function () {
    $user = User::factory()->create();
    $own = Site::factory()->for($user)->create(['update_interval' => 60]);
    $foreign = Site::factory()->create(['update_interval' => 60]);
    Sanctum::actingAs($user);

    $this->patchJson(route('v1.sites.bulk-interval'), [
        'site_ids' => [$own->id, $foreign->id],
        'update_interval' => 3600,
    ], $this->headers)
        ->assertOk()
        ->assertJsonPath('updated', 1);

    expect($own->fresh()->update_interval)->toBe(3600)
        ->and($foreign->fresh()->update_interval)->toBe(60);
});

test('validates the payload', function (array $payload, string $field) {
    Sanctum::actingAs(User::factory()->create());

    $this->patchJson(route('v1.sites.bulk-interval'), $payload, $this->headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing ids' => [['update_interval' => 300], 'site_ids'],
    'empty ids' => [['site_ids' => [], 'update_interval' => 300], 'site_ids'],
    'missing interval' => [['site_ids' => [1]], 'update_interval'],
    'interval too short' => [['site_ids' => [1], 'update_interval' => 30], 'update_interval'],
    'interval too long' => [['site_ids' => [1], 'update_interval' => 90000], 'update_interval'],
]);

test('requires authentication', function () {
    $this->patchJson(route('v1.sites.bulk-interval'), ['site_ids' => [1], 'update_interval' => 300], $this->headers)
        ->assertUnauthorized();
});
