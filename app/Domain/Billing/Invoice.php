<?php

namespace App\Domain\Billing;

use App\Models\BrandProfile;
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
            $this->status === 'paid' && $this->refunded_cents >= $this->total_cents && $this->total_cents > 0 => ['Refunded', ''],
            $this->status === 'paid' && $this->refunded_cents > 0 => ['Partly refunded', 'info'],
            $this->status === 'paid' => ['Paid', 'success'],
            $this->status === 'open' => ['Not paid', 'danger'],
            $this->status === 'uncollectible' => ['Given up', 'warning'],
            $this->status === 'void' => ['Cancelled', ''],
            default => [ucfirst($this->status), ''],
        };
    }
}
