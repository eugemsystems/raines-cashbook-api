<?php

namespace App\Console\Commands;

use App\Models\BankConnection;
use App\Services\BankFeeds\BankFeedSync;
use Illuminate\Console\Command;

class SyncBankFeeds extends Command
{
    protected $signature = 'bank-feeds:sync';

    protected $description = 'Pull new lines from every active bank connection into bank statements';

    public function handle(BankFeedSync $sync): int
    {
        $lines = 0;

        foreach (BankConnection::query()->where('status', 'active')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->orderBy('id')->cursor() as $c) {
            try {
                $lines += $sync->sync($c)['imported'] ?? 0;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $this->info("Imported {$lines} bank lines.");

        return self::SUCCESS;
    }
}
