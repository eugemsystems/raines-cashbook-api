<?php

use App\Concerns\BelongsToBusiness;
use App\Support\Tenancy\CurrentBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class Phase0Widget extends Model
{
    use BelongsToBusiness;

    protected $table = 'phase0_widgets';

    protected $guarded = [];
}

beforeEach(function () {
    Schema::create('phase0_widgets', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('business_id');
        $table->string('name');
        $table->timestamps();
    });
});

function widgetsFor(int $business, array $names): void
{
    foreach ($names as $name) {
        Phase0Widget::query()->withoutBusinessScope()->create(['business_id' => $business, 'name' => $name]);
    }
}

it('only shows the current business its own rows', function () {
    widgetsFor(1, ['a1', 'a2']);
    widgetsFor(2, ['b1']);

    app(CurrentBusiness::class)->set(1);

    expect(Phase0Widget::query()->pluck('name')->all())->toEqualCanonicalizing(['a1', 'a2'])
        ->and(Phase0Widget::query()->where('name', 'b1')->exists())->toBeFalse()
        ->and(Phase0Widget::query()->count())->toBe(2);
});

it('applies no read filter when no business is set, and withoutBusinessScope sees everything', function () {
    widgetsFor(1, ['a']);
    widgetsFor(2, ['b']);

    expect(Phase0Widget::query()->count())->toBe(2);

    app(CurrentBusiness::class)->set(1);

    expect(Phase0Widget::query()->count())->toBe(1)
        ->and(Phase0Widget::query()->withoutBusinessScope()->count())->toBe(2);
});

it('forBusiness scopes explicitly and ignores the current business', function () {
    widgetsFor(1, ['a']);
    widgetsFor(2, ['b1', 'b2']);

    app(CurrentBusiness::class)->set(1);

    expect(Phase0Widget::query()->forBusiness(2)->count())->toBe(2);
});

it('fills business_id from the current business on create', function () {
    app(CurrentBusiness::class)->set(7);

    $widget = Phase0Widget::query()->create(['name' => 'x']);

    expect($widget->business_id)->toBe(7);
});

it('fails closed: refuses to create a row with no business at all', function () {
    Phase0Widget::query()->create(['name' => 'orphan']);
})->throws(LogicException::class, 'cannot be created without a business');

it('does not let a row be moved to another business', function () {
    app(CurrentBusiness::class)->set(1);
    $widget = Phase0Widget::query()->create(['name' => 'x']);

    $widget->business_id = 2;
    $widget->save();
})->throws(LogicException::class, 'another business');

it('cannot find or update another tenant\'s row by id', function () {
    widgetsFor(2, ['b']);
    $otherId = Phase0Widget::query()->withoutBusinessScope()->value('id');

    app(CurrentBusiness::class)->set(1);

    expect(Phase0Widget::query()->find($otherId))->toBeNull()
        ->and(Phase0Widget::query()->whereKey($otherId)->update(['name' => 'hacked']))->toBe(0);
});

it('run() restores the previous business even when the callback throws', function () {
    $current = app(CurrentBusiness::class);
    $current->set(1);

    try {
        $current->run(2, function () use ($current) {
            expect($current->id())->toBe(2);

            throw new RuntimeException('boom');
        });
    } catch (RuntimeException) {
        // expected
    }

    expect($current->id())->toBe(1);

    $result = $current->run(3, fn () => $current->id());
    expect($result)->toBe(3)->and($current->id())->toBe(1);

    $current->clear();
    expect($current->isSet())->toBeFalse()->and($current->id())->toBeNull();
});

it('is scoped to the container so a business never leaks between requests', function () {
    app(CurrentBusiness::class)->set(5);
    app()->forgetScopedInstances();

    expect(app(CurrentBusiness::class)->id())->toBeNull();
});
