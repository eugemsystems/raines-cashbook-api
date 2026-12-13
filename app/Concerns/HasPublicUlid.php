<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUlids;

/** Bigint primary key, `ulid` column as the public identifier (same convention as User/Note). */
trait HasPublicUlid
{
    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }
}
