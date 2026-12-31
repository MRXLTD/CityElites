<?php

namespace App\Domain\Billing;

use App\Models\BrandProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A brand's invoice, made and kept by Stripe; here only what a list needs. */
class Invoice extends Model
{
    protected $table = 'brand_invoices';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'emailed_at' => 'datetime', 'total_cents' => 'integer', 'refunded_cents' => 'integer'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(BrandProfile::class, 'brand_profile_id');
    }

    /** Money that was really paid: what is tried out in Stripe's test account is no income (user decision 2026-12-31). @param Builder<self> $of */
    public function scopeReal(Builder $of): void
    {
        $of->whereIn('brand_profile_id', Subscription::query()->where('live', true)->select('brand_profile_id'));
    }

    /** What could still go back. */
    public function left(): int
    {
        return $this->status === 'paid' ? max(0, $this->total_cents - $this->refunded_cents) : 0;
    }

    public function money(int $cents): string
    {
        return Currency::of($this->currency)->money($cents);
    }

    /** @return array{0: string, 1: string} in words, and its tone */
    public function state(): array
    {
        return match (true) {
            $this->status === 'paid' && $this->refunded_cents >= $this->total_cents && $this->total_cents > 0 => [w('Refunded'), ''],
            $this->status === 'paid' && $this->refunded_cents > 0 => [w('Partly refunded'), 'info'],
            $this->status === 'paid' => [w('Paid'), 'success'],
            $this->status === 'open' => [w('Not paid'), 'danger'],
            $this->status === 'uncollectible' => [w('Given up'), 'warning'],
            $this->status === 'void' => [w('Cancelled'), ''],
            default => [ucfirst($this->status), ''],
        };
    }
}
