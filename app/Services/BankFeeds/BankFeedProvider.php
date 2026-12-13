<?php

namespace App\Services\BankFeeds;

use App\Models\BankConnection;
use Carbon\CarbonImmutable;

/**
 * An open-banking aggregator or bank API. Implementations only read: they return statement lines, which BankFeedSync stores
 * as a bank statement for reconciliation. Which aggregators cover the target countries is still an open question (docs §21.2),
 * so none is bundled; register one in config('bank_feeds.providers').
 */
interface BankFeedProvider
{
    /**
     * @return array{opening_balance: string, closing_balance: string, lines: list<array{date: string, description: string, amount: string, reference?: string|null, balance?: string|null}>}
     *
     * @throws BankFeedFailed
     */
    public function fetch(BankConnection $connection, CarbonImmutable $from, CarbonImmutable $to): array;
}
