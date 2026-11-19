<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Public codes: what URLs show instead of numeric IDs. Five capital letters,
 * a type prefix plus four random letters, never I or O (read as 1 and 0).
 *
 *   B brand · M creator (member) · A admin · C collaboration (booking + chat) · E invitation (offer)
 */
final class PublicCode
{
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ';

    public const PATTERN = '[A-HJ-NP-Z]{5}';

    public static function isCode(string $value): bool
    {
        return (bool) preg_match('/^'.self::PATTERN.'$/', $value);
    }

    /** A code with the given prefix that no row of $model's table uses yet. */
    public static function generate(string $prefix, Model $model, string $column = 'code'): string
    {
        $last = strlen(self::ALPHABET) - 1;
        for ($try = 0; $try < 50; $try++) {
            $code = $prefix;
            for ($i = 0; $i < 4; $i++) {
                $code .= self::ALPHABET[random_int(0, $last)];
            }
            if (! $model->newQuery()->withoutGlobalScopes()->where($column, $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException("No free public code left for prefix {$prefix}.");
    }
}
