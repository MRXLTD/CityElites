<?php

namespace App\Domain\Ops;

use Illuminate\Database\Eloquent\Model;

/** One kind of error: how often it happened, where, and what it looked like the last time. */
class ErrorReport extends Model
{
    public const SOURCES = ['server' => 'Server', 'web' => 'Website', 'iphone' => 'iPhone app'];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sample' => 'array', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'resolved_at' => 'datetime'];
    }
}
