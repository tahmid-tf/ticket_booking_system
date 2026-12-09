<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUlids;

/**
 * Keeps the integer primary key for joins, and adds a public `ulid` column
 * used in URLs, API payloads and ticket codes so IDs are not guessable.
 */
trait HasPublicUlid
{
    use HasUlids;

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }
}
