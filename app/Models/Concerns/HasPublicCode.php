<?php

namespace App\Models\Concerns;

use App\Support\PublicCode;

/**
 * Gives a model a `code` column (see App\Support\PublicCode), filled on
 * create. Routes opt in per parameter with {model:code}; legacy routes keep
 * numeric IDs.
 */
trait HasPublicCode
{
    abstract public function publicCodePrefix(): string;

    public static function bootHasPublicCode(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->code)) {
                $model->code = PublicCode::generate($model->publicCodePrefix(), $model);
            }
        });
    }
}
