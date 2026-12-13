<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\BusinessMember;
use App\Models\Entry;
use App\Models\User;
use App\Notifications\DailySummaryNotification;
use App\Services\Businesses\BusinessProvisioner;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function stSetup(): array
{
    Date::setTestNow('2026-12-10 10:00:00');
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Stock '.$user->id]);
    $business->forceFill(['timezone' => 'Africa/Harare', 'currency' => 'USD'])->save();
    Sanctum::actingAs($user);
    $api = "/api/v1/businesses/{$business->ulid}";
    $book = Book::query()->forBusiness($business)->firstOrFail();
    $move = fn (string $product, array $body) => test()->postJson("{$api}/products/{$product}/moves", $body, ['Idempotency-Key' => (string) Str::uuid()]);

    return [$user, $business, $api, $book, $move];
}

it('keeps what is on hand, the average cost and the profit on each sale', function () {
    [, $business, $api, $book, $move] = stSetup();

    $id = $this->postJson("{$api}/products", ['name' => 'Roof sheet 3m', 'price' => '9.50', 'unit' => 'sheet', 'low_at' => '5', 'opening_qty' => '10', 'opening_cost' => '6'])
        ->assertCreated()->assertJsonPath('data.on_hand', '10')->assertJsonPath('data.cost.formatted', '6.00')->json('data.id');

    // 10 at 6.00, then 10 at 8.00: an average of 7.00.
    $move($id, ['kind' => 'purchase', 'qty' => '10', 'unit_cost' => '8', 'book_id' => $book->ulid])->assertCreated()
        ->assertJsonPath('data.on_hand', '20')->assertJsonPath('data.cost.formatted', '7.00');
    expect(Entry::query()->forBusiness($business)->where('type', 2)->sum('amount_minor'))->toBe(8000);

    $move($id, ['kind' => 'sale', 'qty' => '4', 'book_id' => $book->ulid])->assertCreated()
        ->assertJsonPath('data.on_hand', '16')->assertJsonPath('data.moves.0.unit_price.formatted', '9.50')->assertJsonPath('data.moves.0.in_cashbook', true);
    $move($id, ['kind' => 'sale', 'qty' => '2.5', 'unit_price' => '10'])->assertCreated()->assertJsonPath('data.on_hand', '13.5');
    expect(Entry::query()->forBusiness($business)->where('type', 1)->sum('amount_minor'))->toBe(3800); // 4 × 9.50, and the second sale was not put in a book

    $this->getJson("{$api}/products")->assertOk()
        ->assertJsonPath('data.summary.stock_value.formatted', '94.50') // 13.5 × 7.00
        ->assertJsonPath('data.summary.retail_value.formatted', '128.25')
        ->assertJsonPath('data.summary.month_sales.formatted', '63.00') // 38.00 + 25.00
        ->assertJsonPath('data.summary.month_profit.formatted', '17.50') // 63.00 − 6.5 × 7.00
        ->assertJsonPath('data.summary.low', 0);

    $move($id, ['kind' => 'adjust', 'qty' => '-9', 'note' => 'Damaged in the rain'])->assertCreated()->assertJsonPath('data.on_hand', '4.5');
    $this->getJson("{$api}/products")->assertJsonPath('data.products.0.low', true)->assertJsonPath('data.summary.low', 1);
});

it('refuses to sell what is not there, and undoes a movement with its cash entry', function () {
    [, $business, $api, $book, $move] = stSetup();
    $id = $this->postJson("{$api}/products", ['name' => 'Soap', 'price' => '1', 'opening_qty' => '3', 'opening_cost' => '0.40'])->assertCreated()->json('data.id');

    $move($id, ['kind' => 'sale', 'qty' => '4'])->assertStatus(422)->assertJsonPath('code', 'not_enough_stock');
    $move($id, ['kind' => 'sale', 'qty' => '0'])->assertUnprocessable();
    $move($id, ['kind' => 'sale', 'qty' => 'abc'])->assertUnprocessable();
    $move($id, ['kind' => 'purchase', 'qty' => '5', 'unit_cost' => '1.00'])->assertCreated();
    $sale = $move($id, ['kind' => 'sale', 'qty' => '2', 'book_id' => $book->ulid])->assertCreated()->json('data.moves.0.id');
    expect(Entry::query()->forBusiness($business)->count())->toBe(1);

    $this->deleteJson("{$api}/products/{$id}/moves/{$sale}")->assertNoContent();
    expect(Entry::query()->forBusiness($business)->count())->toBe(0);
    $this->getJson("{$api}/products/{$id}")->assertJsonPath('data.on_hand', '8');

    // Stock that was already sold cannot be taken back.
    $moves = $this->getJson("{$api}/products/{$id}")->json('data.moves');
    $purchase = collect($moves)->firstWhere('kind', 'purchase')['id'];
    $move($id, ['kind' => 'sale', 'qty' => '7'])->assertCreated();
    $this->deleteJson("{$api}/products/{$id}/moves/{$purchase}")->assertStatus(422)->assertJsonPath('code', 'stock_would_go_negative');
});

it('keeps product names unique and archives instead of deleting', function () {
    [, , $api] = stSetup();
    $id = $this->postJson("{$api}/products", ['name' => 'Bread'])->assertCreated()->json('data.id');
    $this->postJson("{$api}/products", ['name' => 'bread'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->patchJson("{$api}/products/{$id}", ['price' => '1.20', 'low_at' => '10'])->assertOk()->assertJsonPath('data.price.formatted', '1.20')->assertJsonPath('data.low', true);
    $this->postJson("{$api}/products/{$id}/archive")->assertOk()->assertJsonPath('data.archived', true);
    expect($this->getJson("{$api}/products")->json('data.products'))->toHaveCount(0);
    expect($this->getJson("{$api}/products?include_archived=1")->json('data.products'))->toHaveCount(1);
});

it('lets staff sell without seeing costs, but not set up or receive stock', function () {
    [, $business, $api, $book, $move] = stSetup();
    $id = $this->postJson("{$api}/products", ['name' => 'Eggs', 'price' => '3', 'opening_qty' => '30', 'opening_cost' => '2'])->assertCreated()->json('data.id');

    $employee = User::factory()->create();
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $employee->id, 'role' => BusinessRole::EMPLOYEE, 'status' => MemberStatus::Active->value]);
    BookMember::query()->create(['book_id' => $book->id, 'user_id' => $employee->id, 'role' => 'operator', 'can_view_totals' => false]);
    Sanctum::actingAs($employee);

    $list = $this->getJson("{$api}/products")->assertOk()->assertJsonPath('data.can_see_costs', false)->assertJsonPath('data.summary', null)->assertJsonPath('data.products.0.cost', null);
    expect($list->json('data.products.0.value'))->toBeNull();
    $move($id, ['kind' => 'sale', 'qty' => '2', 'book_id' => $book->ulid])->assertCreated()->assertJsonPath('data.on_hand', '28')->assertJsonPath('data.moves.0.unit_cost', null);
    $move($id, ['kind' => 'purchase', 'qty' => '5', 'unit_cost' => '1'])->assertForbidden();
    $move($id, ['kind' => 'adjust', 'qty' => '-1'])->assertForbidden();
    $this->postJson("{$api}/products", ['name' => 'Milk'])->assertForbidden();
    $this->patchJson("{$api}/products/{$id}", ['price' => '1'])->assertForbidden();

    $other = User::factory()->create();
    $theirs = app(BusinessProvisioner::class)->create($other, ['name' => 'Other '.$other->id]);
    Sanctum::actingAs($other);
    $this->getJson("/api/v1/businesses/{$theirs->ulid}/products/{$id}")->assertNotFound();
});

it('names the products running low in the evening summary', function () {
    Notification::fake();
    [$user, , $api] = stSetup();
    $this->postJson("{$api}/products", ['name' => 'Candles', 'low_at' => '5', 'opening_qty' => '2', 'opening_cost' => '1'])->assertCreated();
    $this->postJson("{$api}/products", ['name' => 'Matches', 'low_at' => '5', 'opening_qty' => '50', 'opening_cost' => '1'])->assertCreated();
    $this->putJson("{$api}/daily-summary", ['hour' => 18, 'skip_quiet' => false])->assertOk();

    Date::setTestNow('2026-12-10 16:00:00');
    $this->artisan('summaries:send-daily')->assertSuccessful();
    Notification::assertSentTo($user, DailySummaryNotification::class, fn (DailySummaryNotification $n) => in_array('Running low on stock: Candles (2 left)', $n->lines, true));
});
