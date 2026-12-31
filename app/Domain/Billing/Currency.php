<?php

namespace App\Domain\Billing;

/**
 * What a brand can pay in (user decision 2026-12-30). It chooses with its first
 * paid plan and stays with that one. On screen by name, never by the sign.
 */
enum Currency: string
{
    case Eur = 'eur';
    case Gbp = 'gbp';

    public function label(): string
    {
        return match ($this) {
            self::Eur => w('Euro'),
            self::Gbp => w('British Pound'),
        };
    }

    public function sign(): string
    {
        return match ($this) {
            self::Eur => '€',
            self::Gbp => '£',
        };
    }

    /** "€69", "£59.50". */
    public function money(int $cents): string
    {
        return $this->sign().number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    /** Stripe's word for it; anything we don't sell in counts as euros. */
    public static function of(?string $code): self
    {
        return self::tryFrom(strtolower((string) $code)) ?? self::Eur;
    }
}
