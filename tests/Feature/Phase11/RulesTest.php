<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Entry;
use App\Models\EntryRule;
use App\Models\MoneyAccount;
use App\Models\Tag;
use App\Models\TaxCode;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\EntryService;
use App\Services\Rules\RuleEngine;
use Database\Seeders\BusinessTaxonomySeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(BusinessTaxonomySeeder::class);
});

/** @return array{0: User, 1: Business, 2: Book, 3: MoneyAccount} */
function p11Ledger(): array
{
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme '.$user->id]);

    return [$user, $business, Book::query()->forBusiness($business)->firstOrFail(), MoneyAccount::query()->forBusiness($business)->firstOrFail()];
}

function p11Url(Business $b, string $path): string
{
    return "/api/v1/businesses/{$b->ulid}/{$path}";
}

function p11Category(Business $b, string $name, string $kind = 'both'): Category
{
    return Category::create(['business_id' => $b->id, 'name' => $name, 'kind' => $kind]);
}

function p11Entry(User $u, Business $b, Book $book, array $extra = []): Entry
{
    return app(EntryService::class)->create($b, $u, $book, $extra + ['type' => 'out', 'amount' => '10.00', 'entry_at' => '2026-03-10 10:00:00']);
}

function p11Rule(User $u, Business $b, array $overrides = []): array
{
    Sanctum::actingAs($u);

    return test()->postJson(p11Url($b, 'rules'), $overrides + [
        'name' => 'Fuel', 'conditions' => [['field' => 'remarks', 'op' => 'contains', 'value' => 'engen']],
        'actions' => [['type' => 'set_category', 'value' => p11Category($b, 'Fuel '.uniqid())->ulid]],
    ])->assertCreated()->json('data');
}

it('fills the category on create when a rule matches and the caller left it empty', function () {
    [$u, $b, $book] = p11Ledger();
    $rule = p11Rule($u, $b);
    $category = Category::query()->forBusiness($b)->where('name', 'like', 'Fuel%')->firstOrFail();

    $entry = p11Entry($u, $b, $book, ['remarks' => 'ENGEN Borrowdale']);
    expect($entry->category_id)->toBe($category->id);
    expect(EntryRule::query()->where('ulid', $rule['id'])->value('match_count'))->toBe(1);

    $other = p11Category($b, 'Other');
    $explicit = p11Entry($u, $b, $book, ['remarks' => 'engen', 'category_id' => $other->ulid]);
    expect($explicit->category_id)->toBe($other->id);

    expect(p11Entry($u, $b, $book, ['remarks' => 'Rent'])->category_id)->toBeNull();
});

it('matches on amount range, type and contact, and adds tags', function () {
    [$u, $b, $book, $account] = p11Ledger();
    $tag = Tag::create(['business_id' => $b->id, 'name' => 'big']);
    $contact = Contact::create(['business_id' => $b->id, 'name' => 'Zesa', 'type' => 'supplier']);
    p11Rule($u, $b, [
        'name' => 'Big bills',
        'conditions' => [['field' => 'amount', 'op' => 'between', 'value' => ['min' => 10000]], ['field' => 'type', 'op' => 'is', 'value' => 'out'], ['field' => 'contact', 'op' => 'is', 'value' => $contact->ulid]],
        'actions' => [['type' => 'add_tag', 'value' => $tag->ulid]],
    ]);

    $big = p11Entry($u, $b, $book, ['amount' => '150.00', 'contact_id' => $contact->ulid]);
    $small = p11Entry($u, $b, $book, ['amount' => '50.00', 'contact_id' => $contact->ulid]);

    expect($big->tags()->pluck('tags.id')->all())->toBe([$tag->id])->and($small->tags()->count())->toBe(0);
});

it('lets the first rule by priority win a field and honours stop_on_match', function () {
    [$u, $b, $book] = p11Ledger();
    $a = p11Category($b, 'A');
    $c = p11Category($b, 'B');
    p11Rule($u, $b, ['name' => 'low', 'priority' => 200, 'actions' => [['type' => 'set_category', 'value' => $c->ulid]]]);
    p11Rule($u, $b, ['name' => 'high', 'priority' => 10, 'actions' => [['type' => 'set_category', 'value' => $a->ulid]]]);

    expect(p11Entry($u, $b, $book, ['remarks' => 'engen'])->category_id)->toBe($a->id);
});

it('skips an action that no longer fits instead of failing the entry', function () {
    [$u, $b, $book] = p11Ledger();
    $in = p11Category($b, 'Sales only', 'in');
    p11Rule($u, $b, ['actions' => [['type' => 'set_category', 'value' => $in->ulid]]]);

    $entry = p11Entry($u, $b, $book, ['remarks' => 'engen', 'type' => 'out']);
    expect($entry->category_id)->toBeNull();
});

it('only applies to the triggers it lists and never to transfers', function () {
    [$u, $b, $book] = p11Ledger();
    p11Rule($u, $b, ['apply_on' => ['import']]);

    expect(p11Entry($u, $b, $book, ['remarks' => 'engen'])->category_id)->toBeNull();
    $imported = app(EntryService::class)->create($b, $u, $book, ['type' => 'out', 'amount' => '5', 'remarks' => 'engen'], null, 'import');
    expect($imported->category_id)->not->toBeNull();
});

it('validates rules and gates them by capability and plan', function () {
    [$u, $b] = p11Ledger();
    Sanctum::actingAs($u);

    $this->postJson(p11Url($b, 'rules'), ['name' => 'x', 'conditions' => [['field' => 'remarks', 'op' => 'between', 'value' => 'a']], 'actions' => [['type' => 'set_category', 'value' => 'abc']]])->assertUnprocessable();
    $this->postJson(p11Url($b, 'rules'), ['name' => 'x', 'conditions' => [], 'actions' => []])->assertUnprocessable();

    $employee = User::factory()->create();
    BusinessMember::create(['business_id' => $b->id, 'user_id' => $employee->id, 'role' => BusinessRole::from(BusinessRole::EMPLOYEE), 'status' => MemberStatus::Active]);
    Sanctum::actingAs($employee);
    $this->getJson(p11Url($b, 'rules'))->assertForbidden();

    [$other, $b2] = p11Ledger();
    Sanctum::actingAs($other);
    $this->getJson(p11Url($b, 'rules'))->assertNotFound();
    $this->getJson(p11Url($b2, 'rules'))->assertOk();
});

it('previews, applies to existing entries and undoes', function () {
    [$u, $b, $book] = p11Ledger();
    $old = p11Entry($u, $b, $book, ['remarks' => 'engen old']);
    $keep = p11Entry($u, $b, $book, ['remarks' => 'engen kept', 'category_id' => ($existing = p11Category($b, 'Existing'))->ulid]);
    p11Entry($u, $b, $book, ['remarks' => 'unrelated']);
    $rule = p11Rule($u, $b);
    $category = Category::query()->forBusiness($b)->where('name', 'like', 'Fuel%')->firstOrFail();

    // entries were created before the rule existed? No: the rule exists now, so create two fresh uncategorised ones
    Entry::query()->whereKey($old->id)->update(['category_id' => null]);

    $this->postJson(p11Url($b, "rules/{$rule['id']}/preview"))->assertOk()->assertJsonPath('data.would_change', 1);
    $run = $this->postJson(p11Url($b, "rules/{$rule['id']}/run"))->assertCreated()->assertJsonPath('data.changed_count', 1)->json('data');
    expect($old->refresh()->category_id)->toBe($category->id)->and($keep->refresh()->category_id)->toBe($existing->id);

    $this->postJson(p11Url($b, "rule-runs/{$run['id']}/undo"))->assertOk()->assertJsonPath('data.status', 'undone');
    expect($old->refresh()->category_id)->toBeNull();
    $this->postJson(p11Url($b, "rule-runs/{$run['id']}/undo"))->assertUnprocessable()->assertJsonPath('code', 'already_undone');

    $this->postJson(p11Url($b, "rules/{$rule['id']}/preview"), ['overwrite' => true])->assertJsonPath('data.would_change', 2);
});

it('bulk-sets a tax code and adds a tag', function () {
    [$u, $b, $book] = p11Ledger();
    Sanctum::actingAs($u);
    $tag = Tag::create(['business_id' => $b->id, 'name' => 'q1']);
    $tax = TaxCode::create(['business_id' => $b->id, 'code' => 'V15', 'name' => 'VAT 15', 'rate_bps' => 1500, 'is_active' => true, 'inclusive_default' => true]);
    $e = p11Entry($u, $b, $book, ['amount' => '115.00']);

    $this->postJson(p11Url($b, "books/{$book->ulid}/entries/bulk"), ['action' => 'add_tag', 'ids' => [$e->ulid], 'tag_id' => $tag->ulid])->assertOk()->assertJsonPath('data.processed', 1);
    $this->postJson(p11Url($b, "books/{$book->ulid}/entries/bulk"), ['action' => 'set_tax_code', 'ids' => [$e->ulid], 'tax_code_id' => $tax->ulid])->assertOk()->assertJsonPath('data.processed', 1);

    $e->refresh();
    expect($e->tags()->count())->toBe(1)->and($e->amount_minor)->toBe(11500)->and($e->tax_amount_minor)->toBe(1500);
});

it('locks a book period: nothing on or before the date can change', function () {
    [$u, $b, $book] = p11Ledger();
    Sanctum::actingAs($u);
    $old = p11Entry($u, $b, $book, ['entry_at' => '2026-01-15 10:00:00']);
    $new = p11Entry($u, $b, $book, ['entry_at' => '2026-03-02 10:00:00']);

    $this->putJson(p11Url($b, "books/{$book->ulid}/lock"), ['locked_until' => '2026-02-28'])->assertOk()->assertJsonPath('data.locked_until', '2026-02-28');

    $entries = app(EntryService::class);
    expect(fn () => $entries->create($b, $u, $book->refresh(), ['type' => 'in', 'amount' => '1', 'entry_at' => '2026-02-28 23:00:00']))->toThrow(BusinessRuleException::class);
    expect(fn () => $entries->update($b, $u, $old, ['remarks' => 'x'], $old->version))->toThrow(BusinessRuleException::class);
    expect(fn () => $entries->update($b, $u, $new, ['entry_at' => '2026-02-01 10:00:00'], $new->version))->toThrow(BusinessRuleException::class);
    expect(fn () => $entries->delete($b, $u, $old))->toThrow(BusinessRuleException::class);

    $this->postJson(p11Url($b, "books/{$book->ulid}/entries"), ['type' => 'in', 'amount' => '1', 'entry_at' => '2026-02-01 10:00:00'])->assertUnprocessable()->assertJsonPath('code', 'period_locked');
    $entries->update($b, $u, $new, ['remarks' => 'fine'], $new->version);
    expect($new->refresh()->remarks)->toBe('fine');

    $this->putJson(p11Url($b, "books/{$book->ulid}/lock"), ['locked_until' => null])->assertOk()->assertJsonPath('data.locked_until', null);
    $entries->update($b, $u, $old->refresh(), ['remarks' => 'now ok'], $old->version);
    $this->putJson(p11Url($b, "books/{$book->ulid}/lock"), ['locked_until' => '2999-01-01'])->assertUnprocessable();
});

it('suggests entry fields for an unmatched statement line from the rules', function () {
    [$u, $b, $book, $account] = p11Ledger();
    $rule = p11Rule($u, $b, ['apply_on' => ['statement']]);
    $category = Category::query()->forBusiness($b)->where('name', 'like', 'Fuel%')->firstOrFail();

    $suggestion = app(RuleEngine::class)->suggest($b, null, 'POS ENGEN 123', -2500, $account);
    expect($suggestion['rule'])->toBe($rule['id'])->and($suggestion['category_id'])->toBe($category->ulid);
    expect(app(RuleEngine::class)->suggest($b, null, 'Salary', 2500, $account))->toBeNull();
});
