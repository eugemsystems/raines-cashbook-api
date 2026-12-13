<?php

use App\Models\User;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

it('serves every new admin page to staff with the permission', function (string $url, string $component) {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->unix()])
        ->get($url)->assertOk()->assertInertia(fn ($page) => $page->component($component));
})->with([
    ['/admin/fx-rates', 'admin/fx-rates'],
]);

it('keeps the new admin pages away from users without the permission', function (string $url) {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->unix()])->get($url)->assertForbidden();
})->with(['/admin/fx-rates']);
