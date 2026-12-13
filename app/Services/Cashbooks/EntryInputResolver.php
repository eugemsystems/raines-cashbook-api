<?php

namespace App\Services\Cashbooks;

use App\Enums\EntryType;
use App\Exceptions\BusinessRuleException;
use App\Models\Book;
use App\Models\Business;
use App\Models\Category;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\MoneyAccount;
use App\Models\PaymentMode;
use App\Models\Tag;
use App\Models\TaxCode;
use Illuminate\Validation\ValidationException;

/**
 * Turns the public ids in an entry request into rows of THIS business (never another's),
 * and validates custom-field values against the field definitions.
 */
class EntryInputResolver
{
    /**
     * With `$currency` (the cashbook's), the account must be in that currency. No account named: the default account
     * in that currency, else the first one, else a new "Cash ZWG"-style account, so a new cashbook in another
     * currency works straight away.
     */
    public function account(Business $business, ?string $ulid, ?string $currency = null): MoneyAccount
    {
        $query = MoneyAccount::query()->forBusiness($business)->when($currency !== null && $ulid === null, fn ($q) => $q->where('currency', $currency));
        $account = $ulid === null
            ? (clone $query)->whereNull('archived_at')->where('is_default', true)->first() ?? (clone $query)->whereNull('archived_at')->orderBy('id')->first()
            : (clone $query)->where('ulid', $ulid)->first();

        if ($account === null && $ulid === null && $currency !== null && $currency !== $business->currency) {
            $account = MoneyAccount::create([
                'business_id' => $business->id, 'name' => "Cash {$currency}", 'kind' => 'cash', 'currency' => $currency,
                'opening_balance_minor' => 0, 'cached_balance_minor' => 0, 'is_default' => false,
            ]);
        }

        if ($account === null) {
            throw ValidationException::withMessages(['account_id' => 'Choose a valid account.']);
        }

        if ($account->archived_at !== null) {
            throw new BusinessRuleException('account_archived', 'That account is archived.');
        }

        if ($currency !== null && $account->currency !== $currency) {
            throw ValidationException::withMessages(['account_id' => "This cashbook is in {$currency}, so choose an account in {$currency}. {$account->name} is in {$account->currency}."]);
        }

        return $account;
    }

    /**
     * @param  array<string, mixed>|null  $inline  {name, phone?, type?} to create on the fly
     */
    public function contact(Business $business, ?string $ulid, ?array $inline): ?Contact
    {
        if ($ulid !== null) {
            return Contact::query()->forBusiness($business)->where('ulid', $ulid)->first()
                ?? throw ValidationException::withMessages(['contact_id' => 'Unknown contact.']);
        }

        if ($inline === null || blank($inline['name'] ?? null)) {
            return null;
        }

        $name = trim((string) $inline['name']);
        $existing = Contact::query()->forBusiness($business)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        return $existing ?? Contact::create([
            'business_id' => $business->id,
            'name' => $name,
            'phone_e164' => $inline['phone'] ?? null,
            'type' => in_array($inline['type'] ?? null, ['customer', 'supplier'], true) ? $inline['type'] : 'customer',
        ]);
    }

    public function category(Business $business, string $ulid, EntryType $type): Category
    {
        $category = Category::query()->forBusiness($business)->where('ulid', $ulid)->first()
            ?? throw ValidationException::withMessages(['category_id' => 'Unknown category.']);

        if ($category->archived_at !== null) {
            throw new BusinessRuleException('category_archived', 'That category is archived.');
        }

        if ($category->kind !== 'both' && $category->kind !== $type->key()) {
            throw ValidationException::withMessages(['category_id' => 'That category is not for '.($type === EntryType::CashIn ? 'cash in' : 'cash out').' entries.']);
        }

        return $category;
    }

    public function paymentMode(Business $business, string $ulid): PaymentMode
    {
        $mode = PaymentMode::query()->forBusiness($business)->where('ulid', $ulid)->first()
            ?? throw ValidationException::withMessages(['payment_mode_id' => 'Unknown payment mode.']);

        if ($mode->archived_at !== null) {
            throw new BusinessRuleException('payment_mode_archived', 'That payment mode is archived.');
        }

        return $mode;
    }

    public function taxCode(Business $business, string $ulid): TaxCode
    {
        $tax = TaxCode::query()->forBusiness($business)->where('ulid', $ulid)->first()
            ?? throw ValidationException::withMessages(['tax_code_id' => 'Unknown tax code.']);

        if (! $tax->is_active) {
            throw new BusinessRuleException('tax_code_inactive', 'That tax code is not active.');
        }

        return $tax;
    }

    /**
     * @param  list<string>  $ulids
     * @return list<int>
     */
    public function tagIds(Business $business, array $ulids): array
    {
        $ids = Tag::query()->forBusiness($business)->whereIn('ulid', $ulids)->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $ids = array_values($ids);

        if (count($ids) !== count(array_unique($ulids))) {
            throw ValidationException::withMessages(['tag_ids' => 'Unknown tag.']);
        }

        return $ids;
    }

    /**
     * Validates custom values against the fields that apply to the book. Keys are field ulids.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function customValues(Business $business, Book $book, array $values): array
    {
        $fields = CustomField::query()->forBusiness($business)->whereNull('archived_at')
            ->where(fn ($q) => $q->whereNull('book_id')->orWhere('book_id', $book->id))->get()->keyBy('ulid');

        $errors = [];
        $clean = [];

        foreach (array_diff_key($values, $fields->all()) as $key => $unused) {
            $errors["custom.{$key}"] = 'Unknown custom field.';
        }

        foreach ($fields as $ulid => $field) {
            $value = $values[$ulid] ?? null;

            if ($value === null || $value === '') {
                if ($field->required) {
                    $errors["custom.{$ulid}"] = "{$field->label} is required.";
                }

                continue;
            }

            $problem = $this->checkValue($field, $value);

            if ($problem !== null) {
                $errors["custom.{$ulid}"] = $problem;

                continue;
            }

            $clean[$ulid] = $field->type === 'number' ? $value + 0 : $value;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    private function checkValue(CustomField $field, mixed $value): ?string
    {
        return match ($field->type) {
            'text' => is_string($value) && mb_strlen($value) <= 500 ? null : "{$field->label} must be text up to 500 characters.",
            'number' => is_numeric($value) ? null : "{$field->label} must be a number.",
            'date' => is_string($value) && strtotime($value) !== false ? null : "{$field->label} must be a date.",
            'select' => is_string($value) && in_array($value, $field->options ?? [], true) ? null : "{$field->label} must be one of the listed options.",
            'checkbox' => is_bool($value) ? null : "{$field->label} must be true or false.",
            default => "{$field->label} has an unsupported type.",
        };
    }
}
