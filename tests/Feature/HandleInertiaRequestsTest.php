<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('the shared auth.user prop is a flat user object, not a wrapped resource', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.id', $user->id)
            ->where('auth.user.name', $user->name)
            ->where('auth.user.email', $user->email)
            ->missing('auth.user.data'),
        );
});

test('the shared auth.user prop is null for a guest', function () {
    $this->get('/login')
        ->assertInertia(fn (Assert $page) => $page->where('auth.user', null));
});

test('the home page sends everyone to the sign-in page', function () {
    $this->get('/')->assertRedirect('/login');
});
