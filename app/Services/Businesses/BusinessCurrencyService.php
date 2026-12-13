<?php

namespace App\Services\Businesses;

use App\Exceptions\BusinessRuleException;
use App\Models\Business;
use App\Support\Money\Currency;
use Illuminate\Support\Facades\DB;

/**
 * The business's main currency. Once the books have amounts it is locked: changing it would relabel every amount
 * without converting it (USD 1,000 would silently become ZiG 1,000). A business that works in another currency adds
 * it under "Other currencies used" and creates a cashbook in it instead.
 *
 * The only way past the lock is relabel(): for a business that entered everything in the wrong currency. It needs
 * the business name typed out, relabels only the main-currency records (never cashbooks or accounts in their own
 * currency) and is written to the activity log by the caller.
 */
class BusinessCurrencyService
{
    /** True once anything in the business carries an amount: entries, invoices or quotes, credit, cash-ups, budgets, stock, or money in an account. */
    public function hasData(Business $business): bool
    {
        $any = fn (string $table): bool => DB::table($table)->where('business_id', $business->id)->exists();

        return $any('entries') || $any('sales_documents') || $any('credit_records') || $any('cash_ups') || $any('budgets') || $any('products')
            || DB::table('money_accounts')->where('business_id', $business->id)->where(fn ($q) => $q->where('opening_balance_minor', '!=', 0)->orWhere('cached_balance_minor', '!=', 0))->exists();
    }

    /**
     * Sets the main currency of a business with no amounts yet.
     *
     * @throws BusinessRuleException when the books already have amounts
     */
    public function change(Business $business, string $currency): void
    {
        $old = $business->currency;
        $new = Currency::of($currency);

        if ($new->code === $old) {
            return;
        }

        if ($this->hasData($business)) {
            throw new BusinessRuleException('currency_locked', "Your books already have amounts in {$old}. To work in another currency, add it under Other currencies used and create a cashbook for it.");
        }

        $this->relabelRows($business, $old, $new->code);
    }

    /**
     * "I entered everything in the wrong currency": relabels the main-currency records, after the person typed the
     * business name. Amounts are not converted.
     *
     * @throws BusinessRuleException when the name does not match, or the books also hold other currencies
     */
    public function relabel(Business $business, string $currency, string $typedName): void
    {
        $old = $business->currency;
        $new = Currency::of($currency);

        if ($new->code === $old) {
            return;
        }

        if (mb_strtolower(trim($typedName)) !== mb_strtolower(trim($business->name))) {
            throw new BusinessRuleException('currency_confirm', 'Type the business name exactly to confirm the change.');
        }

        // Entries in another currency carry an exchange rate into the old one, which relabelling would falsify.
        if (DB::table('entries')->where('business_id', $business->id)->where('currency', '!=', $old)->exists()) {
            throw new BusinessRuleException('currency_locked', 'The main currency cannot be relabelled because some cashbooks are in another currency.');
        }

        // Minor units mean something else when the number of decimal places differs.
        if (Currency::of($old)->exponent !== $new->exponent) {
            throw new BusinessRuleException('currency_locked', "The currency cannot change from {$old} to {$new->code} once there are amounts.");
        }

        $this->relabelRows($business, $old, $new->code);
    }

    private function relabelRows(Business $business, string $old, string $new): void
    {
        DB::transaction(function () use ($business, $old, $new): void {
            foreach (['entries', 'credit_records', 'sales_documents', 'cash_ups', 'money_accounts'] as $table) {
                DB::table($table)->where('business_id', $business->id)->where('currency', $old)->update(['currency' => $new]);
            }

            DB::table('books')->where('business_id', $business->id)->where(fn ($q) => $q->where('currency', $old)->orWhereNull('currency'))->update(['currency' => $new]);
            $extra = array_values(array_diff((array) ($business->extra_currencies ?? []), [$new]));
            $business->forceFill(['currency' => $new, 'extra_currencies' => $extra])->save();
        });
    }
}
