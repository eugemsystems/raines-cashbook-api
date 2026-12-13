<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Models\Book;
use App\Models\BusinessMember;
use App\Models\Entry;
use App\Models\IncomingPayment;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use Database\Seeders\BusinessTaxonomySeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(BusinessTaxonomySeeder::class);
    config(['services.raines.secret' => 'shh']);
});

function ipSetup(): array
{
    $owner = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($owner, ['name' => 'Shop '.$owner->id]);
    config(['services.raines.business' => $business->ulid]);

    return [$owner, $business, Book::query()->forBusiness($business)->firstOrFail()];
}

function ipEvent(array $over = []): array
{
    return array_replace_recursive([
        'event' => 'order.cash_received', 'id' => 'order-1-pay-1', 'occurred_at' => '2027-01-10 09:30:00',
        'order' => ['number' => 'RN-1001', 'total' => 50, 'currency' => 'USD', 'items_count' => 2, 'items' => [['name' => 'Kettle', 'qty' => 1], ['name' => 'Toaster', 'qty' => 1]], 'customer' => 'Tendai M', 'branch' => 'Harare', 'payment_method' => 'cod'],
        'payment' => ['amount' => 50, 'currency' => 'USD', 'method' => 'cod', 'office' => true],
    ], $over);
}

function ipSend($t, array $body, ?string $secret = 'shh')
{
    $raw = json_encode($body);

    return $t->call('POST', '/api/v1/webhooks/raines', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SIGNATURE' => 'sha256='.hash_hmac('sha256', $raw, (string) $secret)], $raw);
}

it('refuses a report that is not signed by the shop', function () {
    ipSetup();
    ipSend($this, ipEvent(), 'wrong')->assertStatus(401);
    expect(IncomingPayment::count())->toBe(0);
});

it('stores a cash order with the full order information and ignores a repeat', function () {
    ipSetup();
    ipSend($this, ipEvent())->assertCreated();
    ipSend($this, ipEvent())->assertOk();

    $p = IncomingPayment::firstOrFail();
    expect(IncomingPayment::count())->toBe(1)
        ->and($p->status)->toBe('pending')->and($p->direction)->toBe('in')->and($p->method)->toBe('cash')
        ->and($p->description)->toContain('Order #RN-1001')->toContain('2 items')->toContain('Kettle x1')->toContain('Tendai M')->toContain('Harare')->toContain('office');
});

it('flags an order paid two ways, and one that does not add up', function () {
    ipSetup();
    ipSend($this, ipEvent(['payment' => ['amount' => 30]]))->assertCreated(); // 30 of 50, cash: short
    expect(IncomingPayment::first()->status)->toBe('flagged');

    ipSend($this, ipEvent(['id' => 'order-1-pay-2', 'event' => 'order.payment_received', 'payment' => ['amount' => 20, 'method' => 'yoco', 'office' => false]]))->assertCreated();
    $all = IncomingPayment::all();
    expect($all->pluck('status')->unique()->all())->toBe(['flagged'])
        ->and($all->first()->flag_reason)->toContain('Split payment');
});

it('records a bank refund as money out and a layby instalment as money in', function () {
    ipSetup();
    ipSend($this, ipEvent(['id' => 'refund-9', 'event' => 'refund.paid', 'payment' => ['amount' => 50, 'method' => 'bank'], 'refund' => ['reason' => 'Faulty']]))->assertCreated();
    ipSend($this, ipEvent(['id' => 'layby-4', 'event' => 'layby.payment_received', 'order' => ['number' => 'LB-7', 'total' => 400], 'payment' => ['amount' => 25, 'method' => 'cod'], 'layby' => ['number' => 'LBA-7']]))->assertCreated();

    expect(IncomingPayment::where('event', 'refund.paid')->first()->direction)->toBe('out')
        ->and(IncomingPayment::where('event', 'layby.payment_received')->first())->status->toBe('pending');
});

it('posts nothing until an accountant approves it into a chosen cashbook', function () {
    [$owner, $business, $book] = ipSetup();
    ipSend($this, ipEvent(['id' => 'order-2', 'order' => ['number' => 'RN-2'], 'payment' => ['method' => 'bank_transfer', 'reference' => 'TRX9']]))->assertCreated();
    $p = IncomingPayment::firstOrFail();
    expect(Entry::count())->toBe(0);

    Sanctum::actingAs($owner);
    $this->getJson("/api/v1/businesses/{$business->ulid}/incoming-payments")->assertOk()->assertJsonPath('meta.pending', 1);
    $this->postJson("/api/v1/businesses/{$business->ulid}/incoming-payments/{$p->ulid}/approve", [])->assertStatus(422);
    $this->postJson("/api/v1/businesses/{$business->ulid}/incoming-payments/{$p->ulid}/approve", ['book_id' => $book->ulid])->assertOk()->assertJsonPath('data.status', 'approved');

    $entry = Entry::firstOrFail();
    expect(Entry::count())->toBe(1)->and($entry->remarks)->toContain('Order #RN-2')
        ->and($p->refresh()->entry_id)->toBe($entry->id);
    $this->postJson("/api/v1/businesses/{$business->ulid}/incoming-payments/{$p->ulid}/approve", ['book_id' => $book->ulid])->assertStatus(422);
});

it('posts a shop payment under Sales with the payment method of the order, and lets the accountant choose others', function () {
    [$owner, $business, $book] = ipSetup();
    Sanctum::actingAs($owner);
    $url = fn ($p) => "/api/v1/businesses/{$business->ulid}/incoming-payments/{$p->ulid}/approve";

    ipSend($this, ipEvent(['id' => 'm-1', 'order' => ['number' => 'RN-M1'], 'payment' => ['method' => 'bank_transfer']]))->assertCreated();
    ipSend($this, ipEvent(['id' => 'm-2', 'order' => ['number' => 'RN-M2'], 'payment' => ['method' => 'cod']]))->assertCreated();
    ipSend($this, ipEvent(['id' => 'm-3', 'order' => ['number' => 'RN-M3'], 'payment' => ['method' => 'pesepay']]))->assertCreated();
    ipSend($this, ipEvent(['id' => 'm-4', 'order' => ['number' => 'RN-M4'], 'payment' => ['method' => 'ecocash']]))->assertCreated();

    foreach (['m-1', 'm-2', 'm-3', 'm-4'] as $id) {
        $this->postJson($url(IncomingPayment::where('external_id', $id)->firstOrFail()), ['book_id' => $book->ulid])->assertOk();
    }

    $entry = fn (string $id) => Entry::findOrFail(IncomingPayment::where('external_id', $id)->value('entry_id'));
    $name = fn (Entry $e) => [$e->category?->name, $e->paymentMode?->name];

    expect($name($entry('m-1')))->toBe(['Sales', 'Bank'])
        ->and($name($entry('m-2')))->toBe(['Sales', 'Cash'])
        ->and($name($entry('m-3')))->toBe(['Sales', 'Mobile wallet'])
        ->and($name($entry('m-4')))->toBe(['Sales', 'EcoCash']);
    // One "Sales" and one "Mobile wallet" for the business, however many payments.
    expect(\App\Models\Category::query()->forBusiness($business)->whereRaw("lower(name) = 'sales'")->count())->toBe(1);

    // An accountant's own choice wins.
    ipSend($this, ipEvent(['id' => 'm-5', 'order' => ['number' => 'RN-M5'], 'payment' => ['method' => 'cod']]))->assertCreated();
    $other = \App\Models\Category::query()->forBusiness($business)->where('name', 'Services income')->firstOrFail();
    $card = \App\Models\PaymentMode::query()->forBusiness($business)->where('name', 'Card')->firstOrFail();
    $this->postJson($url(IncomingPayment::where('external_id', 'm-5')->firstOrFail()), ['book_id' => $book->ulid, 'category_id' => $other->ulid, 'payment_mode_id' => $card->ulid])->assertOk();
    expect($name($entry('m-5')))->toBe(['Services income', 'Card']);
});

it('makes the accountant write what they found before approving a flagged payment', function () {
    [$owner, $business, $book] = ipSetup();
    ipSend($this, ipEvent(['payment' => ['amount' => 10]]))->assertCreated();
    $p = IncomingPayment::firstOrFail();
    Sanctum::actingAs($owner);
    $url = "/api/v1/businesses/{$business->ulid}/incoming-payments/{$p->ulid}/approve";

    $this->postJson($url, ['book_id' => $book->ulid])->assertStatus(422)->assertJsonValidationErrors('note');
    $this->postJson($url, ['book_id' => $book->ulid, 'note' => 'Customer paid the rest at the till'])->assertOk();
    $this->postJson("/api/v1/businesses/{$business->ulid}/incoming-payments/{$p->ulid}/reject", [])->assertStatus(422);
});

it('keeps rejected payments with the reason and lets an accountant accept one that was rejected by mistake', function () {
    [$owner, $business, $book] = ipSetup();
    ipSend($this, ipEvent())->assertCreated();
    $p = IncomingPayment::firstOrFail();
    Sanctum::actingAs($owner);
    $base = "/api/v1/businesses/{$business->ulid}/incoming-payments";

    $this->postJson("$base/{$p->ulid}/reject", [])->assertStatus(422)->assertJsonValidationErrors('note');
    $this->postJson("$base/{$p->ulid}/reject", ['note' => 'Looks like a duplicate'])->assertOk();

    $list = $this->getJson("$base?status=rejected")->assertOk();
    expect($list->json('data.0.review_note'))->toBe('Looks like a duplicate')
        ->and($list->json('data.0.decided_by'))->toBe($owner->name)
        ->and($list->json('meta.rejected'))->toBe(1);

    $this->postJson("$base/{$p->ulid}/approve", ['book_id' => $book->ulid])->assertStatus(422)->assertJsonValidationErrors('note');
    $this->postJson("$base/{$p->ulid}/approve", ['book_id' => $book->ulid, 'note' => 'Checked the till, it was real'])->assertOk()->assertJsonPath('data.status', 'approved');
    expect($p->fresh()->entry_id)->not->toBeNull();
    $this->postJson("$base/{$p->ulid}/approve", ['book_id' => $book->ulid, 'note' => 'again'])->assertStatus(422); // already approved: cannot post twice
});

it('keeps this list to people allowed to review shop payments', function () {
    [, $business] = ipSetup();
    $clerk = User::factory()->create();
    BusinessMember::create(['business_id' => $business->id, 'user_id' => $clerk->id, 'role' => BusinessRole::from(BusinessRole::EMPLOYEE), 'status' => MemberStatus::Active, 'joined_at' => now()]);
    Sanctum::actingAs($clerk);

    $this->getJson("/api/v1/businesses/{$business->ulid}/incoming-payments")->assertForbidden();
});

it('holds each part of a split payment, marked as split, and replaces a waiting full-amount report', function () {
    ipSetup();
    ipSend($this, ipEvent(['id' => 'order-1-full']))->assertCreated(); // the whole order, as the shop first reported it
    $part = fn (string $id, string $event, float $amount, string $method, int $n) => ipEvent(['id' => $id, 'event' => $event, 'payment' => ['amount' => $amount, 'method' => $method, 'office' => $method === 'cash'], 'split' => ['part' => $n, 'of_recorded' => 2, 'order_total' => 50]]);
    ipSend($this, $part('order-1-split-1', 'order.cash_received', 20, 'cash', 1))->assertCreated();
    ipSend($this, $part('order-1-split-2', 'order.payment_received', 30, 'card', 2))->assertCreated();

    expect(IncomingPayment::where('external_id', 'order-1-full')->first()->status)->toBe('rejected');
    $parts = IncomingPayment::whereIn('external_id', ['order-1-split-1', 'order-1-split-2'])->get();
    expect($parts->pluck('status')->unique()->all())->toBe(['flagged'])
        ->and($parts->first()->flag_reason)->toContain('Split payment')
        ->and($parts->first()->description)->toStartWith('SPLIT PAYMENT');
});

it('replaces a whole layby payment or refund with its split parts, marked as split', function () {
    ipSetup();
    ipSend($this, ipEvent(['id' => 'layby-payment-9', 'event' => 'layby.payment_received', 'payment' => ['amount' => 100, 'method' => 'cash', 'office' => true]]))->assertCreated();
    ipSend($this, ipEvent(['id' => 'refund-3', 'event' => 'refund.paid', 'payment' => ['amount' => 40, 'method' => 'bank_transfer']]))->assertCreated();

    $part = fn (string $id, string $event, float $amount, string $method, string $replaces, string $kind, float $total) => ipEvent(['id' => $id, 'event' => $event, 'payment' => ['amount' => $amount, 'method' => $method], 'split' => ['part' => 1, 'of_recorded' => 2, 'order_total' => $total, 'replaces' => $replaces, 'kind' => $kind]]);
    ipSend($this, $part('layby-payment-9-split-1', 'layby.payment_received', 60, 'cash', 'layby-payment-9', 'layby', 100))->assertCreated();
    ipSend($this, $part('refund-3-split-1', 'refund.paid', 15, 'cash', 'refund-3', 'refund', 40))->assertCreated();

    expect(IncomingPayment::where('external_id', 'layby-payment-9')->first()->status)->toBe('rejected')
        ->and(IncomingPayment::where('external_id', 'refund-3')->first()->status)->toBe('rejected');
    $layby = IncomingPayment::where('external_id', 'layby-payment-9-split-1')->first();
    $refund = IncomingPayment::where('external_id', 'refund-3-split-1')->first();
    expect($layby->status)->toBe('flagged')->and($layby->flag_reason)->toContain('a layby payment')->and($layby->description)->toStartWith('SPLIT PAYMENT')
        ->and($refund->status)->toBe('flagged')->and($refund->direction)->toBe('out')->and($refund->flag_reason)->toContain('a refund');
});

it('replaces a waiting report when the shop sends the same order again after an edit', function () {
    [, $business] = ipSetup();
    ipSend($this, ipEvent())->assertCreated();
    ipSend($this, ipEvent(['id' => 'order-1-pay-2', 'payment' => ['amount' => 60, 'method' => 'card'], 'order' => ['total' => 60]]))->assertCreated();

    expect(IncomingPayment::where('external_id', 'order-1-pay-1')->value('status'))->toBe('rejected')
        ->and(IncomingPayment::where('external_id', 'order-1-pay-1')->value('review_note'))->toContain('total changed')
        ->and(IncomingPayment::where('external_id', 'order-1-pay-2')->value('status'))->toBeIn(['pending', 'flagged']);
});

it('rejects a waiting report the shop reverses, and raises an opposite item for one already posted', function () {
    [$owner, $business, $book] = ipSetup();
    ipSend($this, ipEvent())->assertCreated();
    ipSend($this, ipEvent(['id' => 'order-2-pay-1', 'order' => ['number' => 'RN-1002']]))->assertCreated();

    ipSend($this, ['event' => 'payment.reversed', 'id' => 'rev-1', 'reverses' => 'order-1-pay-1', 'reason' => 'payment failed'])->assertOk()->assertJsonPath('data.result', 'rejected');
    expect(IncomingPayment::where('external_id', 'order-1-pay-1')->value('status'))->toBe('rejected');

    Sanctum::actingAs($owner);
    $pid = IncomingPayment::where('external_id', 'order-2-pay-1')->value('ulid');
    $this->postJson("/api/v1/businesses/{$business->ulid}/incoming-payments/{$pid}/approve", ['book_id' => $book->ulid])->assertOk();

    ipSend($this, ['event' => 'payment.reversed', 'id' => 'rev-2', 'reverses' => 'order-2-pay-1', 'reason' => 'order deleted'])->assertCreated()->assertJsonPath('data.result', 'raised')->assertJsonPath('data.status', 'flagged');
    $item = IncomingPayment::where('external_id', 'rev-2')->first();
    expect($item->direction)->toBe('out')->and($item->flag_reason)->toContain('already posted')->and(Entry::count())->toBe(1);
    ipSend($this, ['event' => 'payment.reversed', 'id' => 'rev-2', 'reverses' => 'order-2-pay-1'])->assertOk()->assertJsonPath('data.result', 'repeat');
    ipSend($this, ['event' => 'payment.reversed', 'id' => 'rev-3', 'reverses' => 'nope'])->assertOk()->assertJsonPath('data.result', 'unknown');
});

it('tells the shop which of its ids it has never received', function () {
    ipSetup();
    ipSend($this, ipEvent())->assertCreated();
    $raw = json_encode(['ids' => ['order-1-pay-1', 'order-9-pay-1']]);
    $this->call('POST', '/api/v1/webhooks/raines/check', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SIGNATURE' => 'sha256='.hash_hmac('sha256', $raw, 'shh')], $raw)
        ->assertOk()->assertExactJson(['unknown' => ['order-9-pay-1']]);
    $this->call('POST', '/api/v1/webhooks/raines/check', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SIGNATURE' => 'sha256=bad'], $raw)->assertStatus(401);
});

it('sends the accountant decision back to the shop, signed', function () {
    \Illuminate\Support\Facades\Http::fake(['shop.test/*' => \Illuminate\Support\Facades\Http::response(['ok' => true])]);
    config(['services.raines.callback_url' => 'http://shop.test/api/cashbook/decision']);
    [$owner, $business, $book] = ipSetup();
    ipSend($this, ipEvent())->assertCreated();
    Sanctum::actingAs($owner);
    $pid = IncomingPayment::first()->ulid;
    $this->postJson("/api/v1/businesses/{$business->ulid}/incoming-payments/{$pid}/approve", ['book_id' => $book->ulid])->assertOk();

    \Illuminate\Support\Facades\Http::assertSent(function ($r) {
        return $r->url() === 'http://shop.test/api/cashbook/decision' && $r['id'] === 'order-1-pay-1' && $r['status'] === 'approved'
            && $r->header('X-Signature')[0] === 'sha256='.hash_hmac('sha256', $r->body(), 'shh');
    });
});
