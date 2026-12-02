<?php

use App\Models\CheckResult;
use App\Models\Project;
use App\Models\Site;
use App\Models\SiteCheckConfiguration;
use App\Models\User;
use Database\Seeders\CheckTypeSeeder;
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
    'ids together with all' => [['all' => true, 'site_ids' => [1], 'update_interval' => 300], 'site_ids'],
    'foreign project' => [['all' => true, 'project_id' => 999999, 'update_interval' => 300], 'project_id'],
    'unknown status' => [['all' => true, 'status' => 'nope', 'update_interval' => 300], 'status'],
    'empty ids' => [['site_ids' => [], 'update_interval' => 300], 'site_ids'],
    'missing interval' => [['site_ids' => [1]], 'update_interval'],
    'interval too short' => [['site_ids' => [1], 'update_interval' => 30], 'update_interval'],
    'interval too long' => [['site_ids' => [1], 'update_interval' => 90000], 'update_interval'],
]);

test('requires authentication', function () {
    $this->patchJson(route('v1.sites.bulk-interval'), ['site_ids' => [1], 'update_interval' => 300], $this->headers)
        ->assertUnauthorized();
});

function withLatestStatus(Site $site, string $status): Site
{
    $config = SiteCheckConfiguration::factory()->create(['site_id' => $site->id]);
    CheckResult::factory()->create([
        'site_id' => $site->id,
        'configuration_id' => $config->id,
        'status' => $status,
        'checked_at' => now(),
    ]);

    return $site;
}

test('all mode updates every own site, not just one page, and leaves other users alone', function () {
    $user = User::factory()->create();
    $own = Site::factory()->count(30)->for($user)->create(['update_interval' => 60]);
    $foreign = Site::factory()->create(['update_interval' => 60]);
    Sanctum::actingAs($user);

    $this->patchJson(route('v1.sites.bulk-interval'), ['all' => true, 'update_interval' => 1800], $this->headers)
        ->assertOk()
        ->assertExactJson(['updated' => 30, 'update_interval' => 1800]);

    expect(Site::whereKey($own->modelKeys())->where('update_interval', 1800)->count())->toBe(30)
        ->and($foreign->fresh()->update_interval)->toBe(60);
});

test('all mode respects exclude_ids', function () {
    $user = User::factory()->create();
    [$a, $b, $c] = Site::factory()->count(3)->for($user)->create(['update_interval' => 60])->all();
    Sanctum::actingAs($user);

    $this->patchJson(route('v1.sites.bulk-interval'), [
        'all' => true,
        'exclude_ids' => [$b->id],
        'update_interval' => 3600,
    ], $this->headers)->assertOk()->assertJsonPath('updated', 2);

    expect($a->fresh()->update_interval)->toBe(3600)
        ->and($b->fresh()->update_interval)->toBe(60)
        ->and($c->fresh()->update_interval)->toBe(3600);
});

test('all mode applies the same project, status and search filters as the list', function () {
    $this->seed(CheckTypeSeeder::class);
    $user = User::factory()->create();
    $project = Project::factory()->for($user)->create();

    $match = withLatestStatus(Site::factory()->for($user)->create(['project_id' => $project->id, 'name' => 'Shop EU', 'update_interval' => 60]), 'down');
    $wrongStatus = withLatestStatus(Site::factory()->for($user)->create(['project_id' => $project->id, 'name' => 'Shop US', 'update_interval' => 60]), 'up');
    $wrongSearch = withLatestStatus(Site::factory()->for($user)->create(['project_id' => $project->id, 'name' => 'Blog', 'url' => 'https://blog.test', 'update_interval' => 60]), 'down');
    $wrongProject = withLatestStatus(Site::factory()->for($user)->create(['name' => 'Shop PL', 'update_interval' => 60]), 'down');
    Sanctum::actingAs($user);

    $filters = ['project_id' => $project->id, 'status' => 'down', 'search' => 'shop'];

    $listed = $this->getJson(route('v1.sites.index', $filters), $this->headers)->assertOk();
    expect($listed->json('meta.total'))->toBe(1);

    $this->patchJson(route('v1.sites.bulk-interval'), [...$filters, 'all' => true, 'update_interval' => 900], $this->headers)
        ->assertOk()
        ->assertJsonPath('updated', 1);

    expect($match->fresh()->update_interval)->toBe(900)
        ->and($wrongStatus->fresh()->update_interval)->toBe(60)
        ->and($wrongSearch->fresh()->update_interval)->toBe(60)
        ->and($wrongProject->fresh()->update_interval)->toBe(60);
});

test('sites list searches by name and url across all pages', function () {
    $user = User::factory()->create();
    Site::factory()->count(25)->for($user)->create(['name' => 'Other', 'url' => 'https://other.test']);
    Site::factory()->for($user)->create(['name' => 'Needle shop', 'url' => 'https://a.test']);
    Site::factory()->for($user)->create(['name' => 'Plain', 'url' => 'https://needle.test']);
    Sanctum::actingAs($user);

    $response = $this->getJson(route('v1.sites.index', ['search' => 'NEEDLE', 'per_page' => 10]), $this->headers)->assertOk();

    expect($response->json('meta.total'))->toBe(2)
        ->and(collect($response->json('data'))->pluck('name')->sort()->values()->all())->toBe(['Needle shop', 'Plain']);
});

test('search treats LIKE wildcards literally', function () {
    $user = User::factory()->create();
    Site::factory()->for($user)->create(['name' => '100% uptime']);
    Site::factory()->for($user)->create(['name' => '100 sites']);
    Sanctum::actingAs($user);

    $this->getJson(route('v1.sites.index', ['search' => '100%']), $this->headers)
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});
