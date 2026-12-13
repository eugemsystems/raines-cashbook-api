<?php

use App\Models\ChangelogEntry;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\SupportTicketNotification;
use App\Services\Businesses\BusinessProvisioner;
use Database\Seeders\BusinessTaxonomySeeder;
use Database\Seeders\HelpContentSeeder;
use Database\Seeders\ProductContentSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->seed(BusinessTaxonomySeeder::class);
});

function p7Staff(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function p7Admin(User $as, string $method, string $uri, array $body = []): TestResponse
{
    return test()->actingAs($as)->withSession(['auth.password_confirmed_at' => now()->unix()])->json($method, $uri, $body, ['Referer' => 'http://localhost']);
}

function p7Customer(): array
{
    $user = User::factory()->create();

    return [$user, app(BusinessProvisioner::class)->create($user, ['name' => 'Acme '.$user->id])];
}

// ------------------------------------------------------------------ help & what's new

it('seeds a starter help centre including the bulk import article', function () {
    $this->seed(HelpContentSeeder::class);
    $this->seed(HelpContentSeeder::class); // idempotent

    expect(HelpCategory::query()->count())->toBe(11)->and(HelpArticle::query()->where('slug', 'how-do-i-import-entries-in-bulk')->exists())->toBeTrue();
});

it('publishes the shipped release notes once and leaves edited help alone', function () {
    $this->seed(ProductContentSeeder::class);
    HelpArticle::query()->where('slug', 'getting-started')->update(['body_md' => 'Edited by us']);
    $this->seed(ProductContentSeeder::class);

    expect(ChangelogEntry::query()->count())->toBe(count(config('release_notes')))
        ->and(HelpArticle::query()->where('slug', 'getting-started')->value('body_md'))->toBe('Edited by us');
});

it('serves published help publicly without signing in, and hides drafts', function () {
    $c = HelpCategory::create(['slug' => 'basics', 'title' => 'Basics', 'sort' => 1]);
    HelpCategory::create(['slug' => 'empty', 'title' => 'Empty', 'sort' => 2]);
    HelpArticle::create(['slug' => 'live', 'category_id' => $c->id, 'title' => 'Adding entries', 'body_md' => 'Tap **Cash in**.', 'is_published' => true]);
    HelpArticle::create(['slug' => 'draft', 'category_id' => $c->id, 'title' => 'Secret draft', 'body_md' => 'nope', 'is_published' => false]);

    $list = $this->getJson('/api/v1/public/help')->assertOk();
    expect($list->json('data'))->toHaveCount(1)->and($list->json('data.0.articles'))->toHaveCount(1);
    $this->getJson('/api/v1/public/help/live')->assertOk()->assertJsonPath('data.title', 'Adding entries')->assertJsonPath('data.category.slug', 'basics');
    $this->getJson('/api/v1/public/help/draft')->assertNotFound();
});

it('searches help by title and body, escaping wildcards', function () {
    $c = HelpCategory::create(['slug' => 'b', 'title' => 'B']);
    HelpArticle::create(['slug' => 'imp', 'category_id' => $c->id, 'title' => 'Import entries', 'body_md' => 'Upload a CSV file.', 'is_published' => true]);
    HelpArticle::create(['slug' => 'rep', 'category_id' => $c->id, 'title' => 'Reports', 'body_md' => 'Export a csv of your data.', 'is_published' => true]);
    HelpArticle::create(['slug' => 'dr', 'category_id' => $c->id, 'title' => 'Draft import', 'body_md' => 'x', 'is_published' => false]);

    $r = $this->getJson('/api/v1/public/help/search?q=import')->assertOk();
    expect(array_column($r->json('data'), 'slug'))->toBe(['imp']);
    expect(array_column($this->getJson('/api/v1/public/help/search?q=csv')->json('data'), 'slug'))->toContain('imp', 'rep');
    expect($this->getJson('/api/v1/public/help/search?q=%25%25')->json('data'))->toBe([]);
    $this->getJson('/api/v1/public/help/search?q=a')->assertStatus(422);
});

it('shows What\'s new with an unread flag until the user marks it read', function () {
    [$user] = p7Customer();
    ChangelogEntry::create(['title' => 'Bulk import', 'body_md' => 'Import CSV.', 'badge' => 'new', 'published_at' => now()->subDay()]);
    ChangelogEntry::create(['title' => 'Not yet', 'body_md' => 'later', 'published_at' => now()->addDay()]);
    ChangelogEntry::create(['title' => 'Draft', 'body_md' => 'x']);
    $this->getJson('/api/v1/whats-new')->assertUnauthorized();

    Sanctum::actingAs($user);
    $this->getJson('/api/v1/whats-new')->assertOk()->assertJsonPath('meta.unread', 1)->assertJsonCount(1, 'data');
    $this->postJson('/api/v1/whats-new/read')->assertOk();
    $this->getJson('/api/v1/whats-new')->assertJsonPath('meta.unread', 0)->assertJsonPath('data.0.unread', false);

    $this->travel(2)->hours();
    ChangelogEntry::create(['title' => 'Newer', 'body_md' => 'n', 'published_at' => now()->subMinute()]);
    $this->getJson('/api/v1/whats-new')->assertJsonPath('meta.unread', 1);
});

it('lets staff with content.articles.manage manage help and the changelog, and nobody else', function () {
    $support = p7Staff('support');
    [$customer] = p7Customer();
    $plain = User::factory()->create();

    p7Admin($customer, 'GET', '/api/v1/admin/content/help-articles')->assertForbidden();
    p7Admin($plain, 'GET', '/api/v1/admin/content/help-categories')->assertForbidden();

    $cat = p7Admin($support, 'POST', '/api/v1/admin/content/help-categories', ['slug' => 'faq', 'title' => 'FAQ'])->assertCreated()->json('data.id');
    $art = p7Admin($support, 'POST', '/api/v1/admin/content/help-articles', ['category_id' => $cat, 'slug' => 'first', 'title' => 'First', 'body_md' => 'Hello', 'is_published' => true])->assertCreated()->json('data.id');
    p7Admin($support, 'POST', '/api/v1/admin/content/help-articles', ['category_id' => $cat, 'slug' => 'first', 'title' => 'Dup', 'body_md' => 'x'])->assertStatus(422);
    p7Admin($support, 'POST', '/api/v1/admin/content/help-articles', ['category_id' => $cat, 'slug' => 'Bad Slug', 'title' => 'x', 'body_md' => 'x'])->assertStatus(422);
    $this->getJson('/api/v1/public/help/first')->assertOk();

    p7Admin($support, 'PATCH', "/api/v1/admin/content/help-articles/{$art}", ['is_published' => false])->assertOk();
    $this->getJson('/api/v1/public/help/first')->assertNotFound();

    $e = p7Admin($support, 'POST', '/api/v1/admin/content/changelog', ['title' => 'Hi', 'body_md' => 'b', 'badge' => 'new', 'published_at' => now()->toDateTimeString()])->assertCreated()->json('data.id');
    p7Admin($support, 'POST', '/api/v1/admin/content/changelog', ['title' => 'Hi', 'body_md' => 'b', 'badge' => 'weird'])->assertStatus(422);
    p7Admin($support, 'DELETE', "/api/v1/admin/content/changelog/{$e}")->assertNoContent();
    p7Admin($support, 'DELETE', "/api/v1/admin/content/help-articles/{$art}")->assertNoContent();
});

// ------------------------------------------------------------------ support tickets

it('lets a customer open, read and reply to their own tickets only', function () {
    [$user, $b] = p7Customer();
    [$other] = p7Customer();

    Sanctum::actingAs($user);
    $this->postJson('/api/v1/support/tickets', ['subject' => 'Cannot export', 'body' => 'The PDF fails.', 'business_id' => $b->ulid])->assertCreated()->assertJsonPath('data.status', 'open');
    $id = SupportTicket::query()->firstOrFail()->ulid;
    $this->getJson("/api/v1/support/tickets/{$id}")->assertOk()->assertJsonPath('data.messages.0.from', 'you');
    $this->postJson("/api/v1/support/tickets/{$id}/messages", ['body' => 'Any news?'])->assertCreated();
    $this->getJson('/api/v1/support/tickets')->assertJsonCount(1, 'data');

    Sanctum::actingAs($other);
    $this->getJson("/api/v1/support/tickets/{$id}")->assertNotFound();
    $this->postJson("/api/v1/support/tickets/{$id}/messages", ['body' => 'hi'])->assertNotFound();
    $this->getJson('/api/v1/support/tickets')->assertJsonCount(0, 'data');
    $this->postJson('/api/v1/support/tickets', ['subject' => 'Spy', 'body' => 'attach to someone else', 'business_id' => $b->ulid])->assertNotFound();
});

it('runs the staff inbox: reply, internal note hidden from the customer, assign, status', function () {
    [$user] = p7Customer();
    $agent = p7Staff('support');
    $other = p7Staff('support');
    $finance = p7Staff('finance');

    Sanctum::actingAs($user);
    $this->postJson('/api/v1/support/tickets', ['subject' => 'Billing question', 'body' => 'Charged twice?', 'priority' => 'high'])->assertCreated();
    $id = SupportTicket::query()->firstOrFail()->ulid;

    p7Admin($finance, 'GET', '/api/v1/admin/support/tickets')->assertForbidden();
    p7Admin($user, 'GET', '/api/v1/admin/support/tickets')->assertForbidden();

    p7Admin($agent, 'GET', '/api/v1/admin/support/tickets?status=open')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user.email', $user->email);
    p7Admin($agent, 'POST', "/api/v1/admin/support/tickets/{$id}/messages", ['body' => 'Checking with finance.', 'internal' => true])->assertCreated();
    expect(SupportTicket::query()->firstOrFail()->status)->toBe('open');
    p7Admin($agent, 'POST', "/api/v1/admin/support/tickets/{$id}/messages", ['body' => 'We refunded the duplicate.'])->assertCreated();
    expect(SupportTicket::query()->firstOrFail()->status)->toBe('pending');

    p7Admin($agent, 'GET', "/api/v1/admin/support/tickets/{$id}")->assertJsonCount(3, 'data.messages');
    Sanctum::actingAs($user);
    $mine = $this->getJson("/api/v1/support/tickets/{$id}")->assertOk();
    expect(array_column($mine->json('data.messages'), 'body'))->toBe(['Charged twice?', 'We refunded the duplicate.']);

    p7Admin($agent, 'PATCH', "/api/v1/admin/support/tickets/{$id}", ['assigned_to' => $other->ulid, 'status' => 'resolved', 'priority' => 'low'])->assertOk()->assertJsonPath('data.assigned_to', $other->ulid)->assertJsonPath('data.status', 'resolved');
    p7Admin($agent, 'PATCH', "/api/v1/admin/support/tickets/{$id}", ['assigned_to' => $user->ulid])->assertStatus(422);

    Sanctum::actingAs($user);
    $this->postJson("/api/v1/support/tickets/{$id}/messages", ['body' => 'Thanks, one more thing'])->assertCreated();
    expect(SupportTicket::query()->firstOrFail()->status)->toBe('open');

    p7Admin($agent, 'PATCH', "/api/v1/admin/support/tickets/{$id}", ['status' => 'closed'])->assertOk();
    Sanctum::actingAs($user);
    $this->postJson("/api/v1/support/tickets/{$id}/messages", ['body' => 'hello?'])->assertStatus(422);
});

it('shows the menu sign only for support replies the customer has not read', function () {
    Notification::fake();
    [$user] = p7Customer();
    [$other] = p7Customer();
    $agent = p7Staff('support');

    Sanctum::actingAs($user);
    $id = $this->postJson('/api/v1/support/tickets', ['subject' => 'Sign test', 'body' => 'Hello'])->json('data.id');
    $this->getJson('/api/v1/support/tickets/summary')->assertOk()->assertJsonPath('data.replies', 0)->assertJsonPath('data.ticket', null);

    p7Admin($agent, 'POST', "/api/v1/admin/support/tickets/{$id}/messages", ['body' => 'Note only', 'internal' => true])->assertCreated();
    Sanctum::actingAs($user);
    $this->getJson('/api/v1/support/tickets/summary')->assertJsonPath('data.replies', 0);

    p7Admin($agent, 'POST', "/api/v1/admin/support/tickets/{$id}/messages", ['body' => 'Answered'])->assertCreated();
    Sanctum::actingAs($user);
    $this->getJson('/api/v1/support/tickets/summary')->assertJsonPath('data.replies', 1)->assertJsonPath('data.ticket', $id);
    Sanctum::actingAs($other);
    $this->getJson('/api/v1/support/tickets/summary')->assertJsonPath('data.replies', 0);

    // Someone else asking for the ticket does not mark it read; its owner opening it does.
    Sanctum::actingAs($other);
    $this->getJson("/api/v1/support/tickets/{$id}")->assertNotFound();
    Sanctum::actingAs($user);
    $this->getJson('/api/v1/support/tickets/summary')->assertJsonPath('data.replies', 1);
    $this->getJson("/api/v1/support/tickets/{$id}")->assertOk();
    $this->getJson('/api/v1/support/tickets/summary')->assertJsonPath('data.replies', 0)->assertJsonPath('data.ticket', null);

    // A later reply brings the sign back, and closing the ticket removes it.
    p7Admin($agent, 'POST', "/api/v1/admin/support/tickets/{$id}/messages", ['body' => 'One more thing'])->assertCreated();
    Sanctum::actingAs($user);
    $this->getJson('/api/v1/support/tickets/summary')->assertJsonPath('data.replies', 1);
    $this->postJson("/api/v1/support/tickets/{$id}/close")->assertOk();
    $this->getJson('/api/v1/support/tickets/summary')->assertJsonPath('data.replies', 0);
});

it('validates ticket input', function () {
    [$user] = p7Customer();
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/support/tickets', ['subject' => 'x', 'body' => ''])->assertStatus(422);
    $this->postJson('/api/v1/support/tickets', ['subject' => 'Fine subject', 'body' => 'ok', 'priority' => 'urgent'])->assertStatus(422);
});

// ------------------------------------------------------------------ ticket files

it('stores ticket files privately and keeps internal note files away from the customer', function () {
    Storage::fake('local');
    Notification::fake();
    [$user] = p7Customer();
    [$other] = p7Customer();
    $agent = p7Staff('support');

    Sanctum::actingAs($user);
    $made = $this->post('/api/v1/support/tickets', ['subject' => 'Broken import', 'body' => 'See file', 'category' => 'import', 'files' => [UploadedFile::fake()->create('sheet.csv', 5, 'text/csv')]], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.category', 'import')->assertJsonPath('data.messages.0.files.0.name', 'sheet.csv');
    $id = $made->json('data.id');
    $mine = $made->json('data.messages.0.files.0.id');
    Notification::assertSentTo($agent, SupportTicketNotification::class);
    expect(Storage::disk('local')->allFiles("support/{$id}"))->toHaveCount(1);

    $this->get("/api/v1/support/tickets/{$id}/files/{$mine}")->assertOk()->assertDownload('sheet.csv')->assertHeader('X-Content-Type-Options', 'nosniff');

    $note = $this->actingAs($agent)->withSession(['auth.password_confirmed_at' => now()->unix()])
        ->post("/api/v1/admin/support/tickets/{$id}/messages", ['internal' => '1', 'files' => [UploadedFile::fake()->create('private.pdf', 5, 'application/pdf')]], ['Accept' => 'application/json', 'Referer' => 'http://localhost'])
        ->assertCreated()->json('data.messages.1.files.0.id');
    Notification::assertNotSentTo($user, SupportTicketNotification::class);
    p7Admin($agent, 'GET', "/api/v1/admin/support/tickets/{$id}/files/{$note}")->assertOk();
    p7Admin($agent, 'POST', "/api/v1/admin/support/tickets/{$id}/messages", ['body' => 'Fixed now'])->assertCreated();
    Notification::assertSentTo($user, SupportTicketNotification::class);

    Sanctum::actingAs($user);
    $this->get("/api/v1/support/tickets/{$id}/files/{$note}", ['Accept' => 'application/json'])->assertNotFound();
    expect($this->getJson("/api/v1/support/tickets/{$id}")->json('data.messages'))->toHaveCount(2);
    $this->postJson("/api/v1/support/tickets/{$id}/close")->assertOk()->assertJsonPath('data.status', 'closed');

    Sanctum::actingAs($other);
    $this->get("/api/v1/support/tickets/{$id}/files/{$mine}", ['Accept' => 'application/json'])->assertNotFound();
    $this->postJson("/api/v1/support/tickets/{$id}/close")->assertNotFound();
});

it('refuses dangerous, oversized or too many ticket files', function () {
    Storage::fake('local');
    [$user] = p7Customer();
    Sanctum::actingAs($user);
    $send = fn (array $files) => $this->post('/api/v1/support/tickets', ['subject' => 'Files', 'body' => 'Here', 'files' => $files], ['Accept' => 'application/json']);

    $send([UploadedFile::fake()->create('page.html', 1, 'text/html')])->assertStatus(422);
    $send([UploadedFile::fake()->create('big.pdf', 10241, 'application/pdf')])->assertStatus(422);
    $send(array_map(fn (int $i) => UploadedFile::fake()->create("{$i}.pdf", 1, 'application/pdf'), range(1, 6)))->assertStatus(422);
    $send(array_map(fn (int $i) => UploadedFile::fake()->create("{$i}.pdf", 9000, 'application/pdf'), range(1, 3)))->assertStatus(422);

    expect(SupportTicket::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles('support'))->toBe([]);
});

it('opens the staff support page only for support staff', function () {
    $session = ['auth.password_confirmed_at' => now()->unix()];

    $this->actingAs(p7Staff('support'))->withSession($session)->get('/admin/support')->assertOk();
    $this->actingAs(p7Staff('finance'))->withSession($session)->get('/admin/support')->assertForbidden();
});

it('counts super-admins as support staff even without the permission on their role', function () {
    Notification::fake();
    $boss = p7Staff('super-admin');
    [$user] = p7Customer();

    Sanctum::actingAs($user);
    $this->postJson('/api/v1/support/tickets', ['subject' => 'Help me', 'body' => 'Please'])->assertCreated();

    Notification::assertSentTo($boss, SupportTicketNotification::class);
    p7Admin($boss, 'GET', '/api/v1/admin/support/tickets')->assertOk()->assertJsonPath('meta.agents.0.id', $boss->ulid)->assertJsonPath('meta.counts.open', 1);
});
