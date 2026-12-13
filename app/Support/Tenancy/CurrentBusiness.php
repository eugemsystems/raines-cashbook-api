<?php

namespace App\Support\Tenancy;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Which business (tenant) the code is currently acting for. A singleton:
 * the `business.member` middleware (Phase 1) sets it for a request, and jobs,
 * commands and tests set it explicitly — nothing outside a request ever
 * "just knows" a tenant.
 *
 * Holds only the numeric id so it works before the Business model exists and
 * never keeps a model alive between requests (Octane/queue workers).
 * BelongsToBusiness reads it to scope every ledger table.
 */
class CurrentBusiness
{
    private ?int $id = null;

    public function id(): ?int
    {
        return $this->id;
    }

    public function isSet(): bool
    {
        return $this->id !== null;
    }

    public function set(int|Model $business): void
    {
        $this->id = $business instanceof Model ? (int) $business->getKey() : $business;
    }

    public function clear(): void
    {
        $this->id = null;
    }

    /**
     * Runs a callback as a given business and always restores the previous one,
     * even if the callback throws — the safe way to act for a tenant in a job.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(int|Model $business, Closure $callback): mixed
    {
        $previous = $this->id;
        $this->set($business);

        try {
            return $callback();
        } finally {
            $this->id = $previous;
        }
    }
}
