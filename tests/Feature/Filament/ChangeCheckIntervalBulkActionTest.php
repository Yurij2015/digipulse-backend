<?php

use App\Filament\Admin\Resources\Sites\Pages\ListSites;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.admin_email' => 'admin@example.com']);

    $this->actingAs(User::factory()->create(['email' => 'admin@example.com']));
});

it('changes the check interval for the selected sites only', function () {
    $owner = User::factory()->create();
    $selected = Site::factory()->count(3)->for($owner)->create(['update_interval' => 60]);
    $untouched = Site::factory()->for($owner)->create(['update_interval' => 60]);

    Livewire::test(ListSites::class)
        ->callTableBulkAction('changeCheckInterval', $selected, data: ['update_interval' => 3600])
        ->assertHasNoTableBulkActionErrors()
        ->assertNotified();

    $selected->each(fn (Site $site) => expect($site->fresh()->update_interval)->toBe(3600));
    expect($untouched->fresh()->update_interval)->toBe(60);
});

it('invalidates the sites cache of every affected owner', function () {
    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $sites = Site::factory()->count(2)->for($ownerA)->create()
        ->push(Site::factory()->for($ownerB)->create());

    Livewire::test(ListSites::class)
        ->callTableBulkAction('changeCheckInterval', $sites, data: ['update_interval' => 900]);

    expect(Cache::get("user_sites_gen:{$ownerA->id}"))->toBe(1)
        ->and(Cache::get("user_sites_gen:{$ownerB->id}"))->toBe(1);
});

it('requires an interval to be chosen', function () {
    $sites = Site::factory()->count(2)->create(['update_interval' => 300]);

    Livewire::test(ListSites::class)
        ->callTableBulkAction('changeCheckInterval', $sites, data: ['update_interval' => null])
        ->assertHasTableBulkActionErrors(['update_interval' => 'required']);

    $sites->each(fn (Site $site) => expect($site->fresh()->update_interval)->toBe(300));
});
