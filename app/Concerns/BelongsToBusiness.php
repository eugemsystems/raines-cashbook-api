<?php

namespace App\Concerns;

use App\Support\Tenancy\CurrentBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Scopes a ledger model to the business currently being acted for
 * (CurrentBusiness) — the tenant-isolation mechanism of docs/SAAS-BACKEND-PLAN.md §4.2.
 *
 * Precisely:
 *  - READS: when a current business is set, only its rows are visible. When none
 *    is set the scope adds no filter (admin console, console commands, migrations
 *    and seeders legitimately span tenants) — so code on those paths must scope by
 *    business explicitly (`forBusiness()`), exactly as the plan's services do.
 *  - WRITES fail closed: a row cannot be created without a business_id. It is
 *    filled from CurrentBusiness when not given; if neither exists a LogicException
 *    is thrown rather than silently creating an orphan or cross-tenant row.
 *  - A row's business_id is immutable once saved.
 *
 * This is the belt; services also pass `business_id` explicitly (the braces), and the
 * route middleware (`business.member`, Phase 1) is what actually authorises access.
 *
 * @mixin Model
 */
trait BelongsToBusiness
{
    protected static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope('business', function (Builder $builder): void {
            $id = app(CurrentBusiness::class)->id();

            if ($id !== null) {
                $builder->where($builder->getModel()->getTable().'.business_id', $id);
            }
        });

        static::creating(function (Model $model): void {
            if ($model->getAttribute('business_id') === null) {
                $model->setAttribute('business_id', app(CurrentBusiness::class)->id());
            }

            if ($model->getAttribute('business_id') === null) {
                throw new LogicException(static::class.' cannot be created without a business: set CurrentBusiness or pass business_id.');
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('business_id')) {
                throw new LogicException(static::class.' cannot be moved to another business.');
            }
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scopeWithoutBusinessScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('business');
    }

    /**
     * Explicit scoping for code that runs outside a request (it ignores CurrentBusiness).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scopeForBusiness(Builder $query, int|Model $business): Builder
    {
        $id = $business instanceof Model ? $business->getKey() : $business;

        return $query->withoutGlobalScope('business')->where($this->getTable().'.business_id', $id);
    }
}
