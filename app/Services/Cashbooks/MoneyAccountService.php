<?php

namespace App\Services\Cashbooks;

use App\Exceptions\BusinessRuleException;
use App\Models\Business;
use App\Models\Entry;
use App\Models\MoneyAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MoneyAccountService
{
    /**
     * @param  array<string, mixed>  $data  name, kind, currency, opening_balance_minor, opening_balance_date, institution, account_number_masked
     */
    public function create(Business $business, array $data): MoneyAccount
    {
        $this->assertNameFree($business, (string) $data['name']);

        return DB::transaction(function () use ($business, $data): MoneyAccount {
            $opening = (int) ($data['opening_balance_minor'] ?? 0);

            return MoneyAccount::create([
                'business_id' => $business->id,
                'name' => trim((string) $data['name']),
                'kind' => $data['kind'] ?? 'cash',
                'currency' => strtoupper((string) ($data['currency'] ?? $business->currency)),
                'opening_balance_minor' => $opening,
                'opening_balance_date' => $data['opening_balance_date'] ?? null,
                'institution' => $data['institution'] ?? null,
                'account_number_masked' => $data['account_number_masked'] ?? null,
                'is_default' => ! MoneyAccount::query()->forBusiness($business)->where('is_default', true)->exists(),
                'cached_balance_minor' => $opening,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Business $business, MoneyAccount $account, array $data): MoneyAccount
    {
        return DB::transaction(function () use ($business, $account, $data): MoneyAccount {
            if (isset($data['name']) && mb_strtolower(trim((string) $data['name'])) !== mb_strtolower($account->name)) {
                $this->assertNameFree($business, (string) $data['name'], $account);
            }

            if (isset($data['currency']) && strtoupper((string) $data['currency']) !== $account->currency && $this->hasEntries($account)) {
                throw new BusinessRuleException('currency_locked', 'The currency cannot change once the account has entries.');
            }

            if (array_key_exists('opening_balance_minor', $data)) {
                $delta = (int) $data['opening_balance_minor'] - $account->opening_balance_minor;
                $account->opening_balance_minor = (int) $data['opening_balance_minor'];
                $account->cached_balance_minor += $delta;
            }

            foreach (['name', 'kind', 'opening_balance_date', 'institution', 'account_number_masked', 'sort'] as $field) {
                if (array_key_exists($field, $data)) {
                    $account->{$field} = $field === 'name' ? trim((string) $data[$field]) : $data[$field];
                }
            }

            if (isset($data['currency'])) {
                $account->currency = strtoupper((string) $data['currency']);
            }

            $account->save();

            return $account;
        });
    }

    public function makeDefault(Business $business, MoneyAccount $account): MoneyAccount
    {
        if ($account->archived_at !== null) {
            throw new BusinessRuleException('account_archived', 'An archived account cannot be the default.');
        }

        DB::transaction(function () use ($business, $account): void {
            MoneyAccount::query()->forBusiness($business)->where('is_default', true)->update(['is_default' => false]);
            $account->is_default = true;
            $account->save();
        });

        return $account;
    }

    public function archive(MoneyAccount $account, bool $archived): MoneyAccount
    {
        if ($archived && $account->is_default) {
            throw new BusinessRuleException('default_account', 'Choose another default account before archiving this one.');
        }

        $account->archived_at = $archived ? now() : null;
        $account->save();

        return $account;
    }

    public function delete(MoneyAccount $account): void
    {
        if ($account->is_default) {
            throw new BusinessRuleException('default_account', 'The default account cannot be deleted.');
        }

        if ($this->hasEntries($account)) {
            throw new BusinessRuleException('account_in_use', 'This account has entries. Archive it instead.');
        }

        $account->delete();
    }

    /**
     * Balance straight from the ledger: opening + in - out, in the account currency.
     *
     * @return array{opening_balance_minor: int, cash_in_minor: int, cash_out_minor: int, balance_minor: int, currency: string}
     */
    public function balance(MoneyAccount $account): array
    {
        $row = Entry::query()->forBusiness($account->business_id)->where('account_id', $account->id)->toBase()->selectRaw(
            'coalesce(sum(case when type = 1 then amount_minor else 0 end), 0) as cash_in,'
            .' coalesce(sum(case when type = 2 then amount_minor else 0 end), 0) as cash_out'
        )->first();

        $in = (int) ($row->cash_in ?? 0);
        $out = (int) ($row->cash_out ?? 0);

        return [
            'opening_balance_minor' => $account->opening_balance_minor,
            'cash_in_minor' => $in,
            'cash_out_minor' => $out,
            'balance_minor' => $account->opening_balance_minor + $in - $out,
            'currency' => $account->currency,
        ];
    }

    private function hasEntries(MoneyAccount $account): bool
    {
        return Entry::withTrashed()->forBusiness($account->business_id)->where('account_id', $account->id)->exists();
    }

    private function assertNameFree(Business $business, string $name, ?MoneyAccount $except = null): void
    {
        $taken = MoneyAccount::query()->forBusiness($business)
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->when($except !== null, fn ($q) => $q->where('id', '!=', $except->id))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => 'You already have an account with that name.']);
        }
    }
}
