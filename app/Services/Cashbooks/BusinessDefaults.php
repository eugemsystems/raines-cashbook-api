<?php

namespace App\Services\Cashbooks;

use App\Models\Book;
use App\Models\Business;
use App\Models\Category;
use App\Models\CategoryTemplate;
use App\Models\MoneyAccount;
use App\Models\PaymentMode;
use App\Models\PaymentModeTemplate;
use App\Models\User;

/**
 * What a brand-new business starts with: a default money account, a first book and the
 * categories / payment modes from the templates for its business category. Idempotent.
 */
class BusinessDefaults
{
    public function seed(Business $business, User $creator): Book
    {
        if (! MoneyAccount::query()->forBusiness($business)->exists()) {
            MoneyAccount::create([
                'business_id' => $business->id,
                'name' => 'Cash',
                'kind' => 'cash',
                'currency' => $business->currency,
                'is_default' => true,
                'opening_balance_date' => now($business->timezone)->toDateString(),
            ]);
        }

        $book = Book::query()->forBusiness($business)->oldest('id')->first()
            ?? Book::create(['business_id' => $business->id, 'currency' => $business->currency, 'name' => 'Business Book', 'created_by' => $creator->id]);

        $this->copyTemplates($business);
        DefaultTaxCodes::seedFor($business->id);

        return $book;
    }

    /**
     * Adds the suggested categories for the business's type that it does not have yet (never changes or removes anything).
     *
     * @return int how many were added
     */
    public function addSuggestedCategories(Business $business): int
    {
        return $this->copyTemplates($business);
    }

    private function copyTemplates(Business $business): int
    {
        $added = 0;

        $applies = fn ($q) => $q->whereNull('business_category_id')
            ->when($business->business_category_id !== null, fn ($w) => $w->orWhere('business_category_id', $business->business_category_id));

        $have = Category::query()->forBusiness($business)->pluck('name')->map(fn ($n) => mb_strtolower((string) $n))->all();

        foreach (CategoryTemplate::query()->where($applies)->orderBy('sort')->orderBy('id')->get() as $template) {
            if (in_array(mb_strtolower($template->name), $have, true)) {
                continue;
            }

            Category::create(['business_id' => $business->id, 'name' => $template->name, 'kind' => $template->kind, 'is_seeded' => true, 'sort' => $template->sort]);
            $have[] = mb_strtolower($template->name);
            $added++;
        }

        $haveModes = PaymentMode::query()->forBusiness($business)->pluck('name')->map(fn ($n) => mb_strtolower((string) $n))->all();

        foreach (PaymentModeTemplate::query()->where($applies)->orderBy('sort')->orderBy('id')->get() as $template) {
            if (in_array(mb_strtolower($template->name), $haveModes, true)) {
                continue;
            }

            PaymentMode::create(['business_id' => $business->id, 'name' => $template->name, 'is_seeded' => true, 'sort' => $template->sort]);
            $haveModes[] = mb_strtolower($template->name);
        }

        return $added;
    }
}
