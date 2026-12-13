<?php

use App\Models\Role;
use App\Models\Setting;
use App\Models\Todo;
use App\Models\User;
use App\UserStatus;

test('guests cannot access any todos endpoint', function () {
    $this->getJson('/api/v1/todos')->assertUnauthorized();
    $this->postJson('/api/v1/todos', ['title' => 'x'])->assertUnauthorized();
    $this->getJson('/api/v1/todos/assignable-users')->assertUnauthorized();
});

test('a user can create a todo, defaulting to pending status and self-assignment', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/todos', ['title' => 'Buy milk']);

    $response->assertCreated();
    expect($response->json('data.status'))->toBe('pending');
    expect($response->json('data.category'))->toBe('personal');
    expect($response->json('data.priority'))->toBe('medium');
    expect($response->json('data.is_favorite'))->toBeFalse();
    expect($response->json('data.assignee.id'))->toBe($user->id);
    expect($response->json('data.is_creator'))->toBeTrue();
    expect($response->json('data.is_assignee'))->toBeTrue();
});

test('a user can create a todo assigned to someone else', function () {
    $creator = User::factory()->create();
    $assignee = User::factory()->create(['status' => UserStatus::Active]);

    $response = $this->actingAs($creator)->postJson('/api/v1/todos', [
        'title' => 'Review PR',
        'category' => 'work',
        'priority' => 'high',
        'assigned_to' => $assignee->id,
    ]);

    $response->assertCreated();
    expect($response->json('data.assignee.id'))->toBe($assignee->id);
    expect($response->json('data.is_creator'))->toBeTrue();
    expect($response->json('data.is_assignee'))->toBeFalse();
});

test('a user sees only todos they created or were assigned', function () {
    $user = User::factory()->create();
    $stranger = User::factory()->create();

    $mine = Todo::factory()->for($user, 'creator')->assignedTo($user)->create();
    $assignedToMe = Todo::factory()->for($stranger, 'creator')->assignedTo($user)->create();
    Todo::factory()->for($stranger, 'creator')->assignedTo($stranger)->create();

    $response = $this->actingAs($user)->getJson('/api/v1/todos');

    $response->assertOk();
    expect($response->json('data.*.id'))->toEqualCanonicalizing([$mine->ulid, $assignedToMe->ulid]);
});

test('only the creator may fully edit a todo', function () {
    $creator = User::factory()->create();
    $assignee = User::factory()->create();
    $todo = Todo::factory()->for($creator, 'creator')->assignedTo($assignee)->create(['title' => 'Original']);

    $this->actingAs($assignee)->patchJson("/api/v1/todos/{$todo->ulid}", ['title' => 'Hijacked'])->assertForbidden();
    expect($todo->fresh()->title)->toBe('Original');

    $this->actingAs($creator)->patchJson("/api/v1/todos/{$todo->ulid}", ['title' => 'Updated'])->assertOk();
    expect($todo->fresh()->title)->toBe('Updated');
});

test('an unrelated user cannot edit, quick-update or delete a todo', function () {
    $creator = User::factory()->create();
    $stranger = User::factory()->create();
    $todo = Todo::factory()->for($creator, 'creator')->assignedTo($creator)->create();

    $this->actingAs($stranger)->patchJson("/api/v1/todos/{$todo->ulid}", ['title' => 'x'])->assertForbidden();
    $this->actingAs($stranger)->patchJson("/api/v1/todos/{$todo->ulid}/quick", ['status' => 'completed'])->assertForbidden();
    $this->actingAs($stranger)->deleteJson("/api/v1/todos/{$todo->ulid}")->assertForbidden();
});

test('the creator or the assignee may toggle status and favorite, and completing sets completed_at', function () {
    $creator = User::factory()->create();
    $assignee = User::factory()->create();
    $todo = Todo::factory()->for($creator, 'creator')->assignedTo($assignee)->create();

    $this->actingAs($assignee)
        ->patchJson("/api/v1/todos/{$todo->ulid}/quick", ['status' => 'completed'])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');
    expect($todo->fresh()->completed_at)->not->toBeNull();

    $this->actingAs($creator)
        ->patchJson("/api/v1/todos/{$todo->ulid}/quick", ['status' => 'pending'])
        ->assertOk();
    expect($todo->fresh()->completed_at)->toBeNull();

    $this->actingAs($assignee)
        ->patchJson("/api/v1/todos/{$todo->ulid}/quick", ['is_favorite' => true])
        ->assertOk()
        ->assertJsonPath('data.is_favorite', true);
});

test('only the creator may delete a todo', function () {
    $creator = User::factory()->create();
    $assignee = User::factory()->create();
    $todo = Todo::factory()->for($creator, 'creator')->assignedTo($assignee)->create();

    $this->actingAs($assignee)->deleteJson("/api/v1/todos/{$todo->ulid}")->assertForbidden();
    $this->actingAs($creator)->deleteJson("/api/v1/todos/{$todo->ulid}")->assertNoContent();
    expect(Todo::find($todo->id))->toBeNull();
});

test('the assignable users list only includes active users', function () {
    $user = User::factory()->create(['status' => UserStatus::Active]);
    $suspended = User::factory()->create(['status' => UserStatus::Suspended, 'name' => 'Suspended Person']);

    $response = $this->actingAs($user)->getJson('/api/v1/todos/assignable-users');

    $response->assertOk();
    $names = collect($response->json('data'))->pluck('name');
    expect($names)->toContain($user->name);
    expect($names)->not->toContain($suspended->name);
});

test('restricting assignment to a role hides everyone else from the assignable list', function () {
    Role::create(['name' => 'ops', 'guard_name' => 'web']);
    Setting::set('todos.assignable_roles', 'ops');

    $opsUser = User::factory()->create(['status' => UserStatus::Active]);
    $opsUser->assignRole('ops');
    $plainUser = User::factory()->create(['status' => UserStatus::Active]);

    $response = $this->actingAs($plainUser)->getJson('/api/v1/todos/assignable-users');

    $response->assertOk();
    expect($response->json('data'))->toBeEmpty();

    $response = $this->actingAs($opsUser)->getJson('/api/v1/todos/assignable-users');
    $names = collect($response->json('data'))->pluck('name');
    expect($names)->toContain($opsUser->name);
    expect($names)->not->toContain($plainUser->name);
});

test('restricting assignment to a role blocks assigning to others outside it, even by a direct request', function () {
    Role::create(['name' => 'ops', 'guard_name' => 'web']);
    Setting::set('todos.assignable_roles', 'ops');

    $opsUser = User::factory()->create(['status' => UserStatus::Active]);
    $opsUser->assignRole('ops');
    $plainUser = User::factory()->create(['status' => UserStatus::Active]);
    $anotherPlainUser = User::factory()->create(['status' => UserStatus::Active]);

    // A plain user (not in the restricted role) may still only create a
    // todo for themselves — assigning to anyone else, even another plain
    // user, is refused.
    $this->actingAs($plainUser)
        ->postJson('/api/v1/todos', ['title' => 'x', 'assigned_to' => $anotherPlainUser->id])
        ->assertForbidden();

    // An ops user may assign to another ops user...
    $secondOpsUser = User::factory()->create(['status' => UserStatus::Active]);
    $secondOpsUser->assignRole('ops');

    $this->actingAs($opsUser)
        ->postJson('/api/v1/todos', ['title' => 'y', 'assigned_to' => $secondOpsUser->id])
        ->assertCreated();

    // ...but not to someone outside the restricted role, even though ops
    // itself is allowed to assign to others.
    $this->actingAs($opsUser)
        ->postJson('/api/v1/todos', ['title' => 'z', 'assigned_to' => $plainUser->id])
        ->assertForbidden();
});
