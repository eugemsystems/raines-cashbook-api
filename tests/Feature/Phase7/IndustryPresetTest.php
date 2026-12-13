<?php

use App\Models\BusinessCategory;
use App\Models\Category;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use Database\Seeders\BusinessTaxonomySeeder;
use Laravel\Sanctum\Sanctum;

it('starts a farm with farming categories and a shop with shop ones', function () {
    $this->seed(BusinessTaxonomySeeder::class);
    $farm = BusinessCategory::query()->where('name', 'Agriculture')->firstOrFail();
    $shop = BusinessCategory::query()->where('name', 'Retail & Wholesale')->firstOrFail();
    $owner = User::factory()->create();

    $a = app(BusinessProvisioner::class)->create($owner, ['name' => 'Farm', 'business_category_id' => $farm->id]);
    $b = app(BusinessProvisioner::class)->create($owner, ['name' => 'Shop', 'business_category_id' => $shop->id]);

    $names = fn ($business) => Category::query()->forBusiness($business)->pluck('name')->all();
    expect($names($a))->toContain('Seeds', 'Fertiliser', 'Crop sales', 'Sales')
        ->not->toContain('Packaging')
        ->and($names($b))->toContain('Packaging', 'Wholesale sales', 'Sales')
        ->not->toContain('Seeds');
});

it('lets an existing business add its suggested categories without touching what it has', function () {
    $this->seed(BusinessTaxonomySeeder::class);
    $owner = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($owner, ['name' => 'Plain']);
    Sanctum::actingAs($owner);
    $api = "/api/v1/businesses/{$business->ulid}";

    $this->postJson("{$api}/categories/suggested")->assertOk()->assertJsonPath('data.added', 0); // no business type chosen yet

    $business->forceFill(['business_category_id' => BusinessCategory::query()->where('name', 'Food & Hospitality')->value('id')])->save();
    $before = Category::query()->forBusiness($business)->count();
    Category::query()->forBusiness($business)->where('name', 'Sales')->update(['name' => 'My own sales']);

    // The general "Sales" that was renamed comes back in this first call too; nothing existing is removed or changed.
    $first = $this->postJson("{$api}/categories/suggested")->assertOk()->json('data.added');
    expect($first)->toBeGreaterThan(3)
        ->and(Category::query()->forBusiness($business)->pluck('name')->all())->toContain('Ingredients', 'My own sales');
    $this->postJson("{$api}/categories/suggested")->assertOk()->assertJsonPath('data.added', 0);
    expect(Category::query()->forBusiness($business)->count())->toBeGreaterThan($before);
});
