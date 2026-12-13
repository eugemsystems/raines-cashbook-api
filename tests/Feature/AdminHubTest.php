<?php

use App\Models\User;

it('redirects guests from the admin hub to login', function () {
    $this->get('/admin')->assertRedirect('/login');
});

it('asks a signed-in user to confirm their password before the hub', function () {
    $this->actingAs(User::factory()->create())->get('/admin')->assertRedirect(route('password.confirm'));
});

it('renders the admin hub after password confirmation', function () {
    $this->withoutVite();

    $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => now()->unix()])
        ->get('/admin')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/index'));
});
