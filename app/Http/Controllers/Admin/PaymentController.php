<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Billing\BillingDesk;
use App\Domain\Billing\Currency;
use App\Domain\Billing\Invoice;
use App\Domain\Billing\PlanException;
use App\Domain\Billing\StripeException;
use App\Domain\Billing\Subscription;
use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Every invoice of every brand: money back, a card tried once more, an invoice cancelled, all at Stripe. */
class PaymentController extends Controller
{
    public const STATES = ['all' => 'All', 'paid' => 'Paid', 'open' => 'Not paid', 'refunded' => 'Refunded', 'void' => 'Cancelled'];

    public function __construct(private readonly BillingDesk $desk) {}

    public function index(Request $request): View
    {
        $state = (string) $request->query('state', 'all');
        $state = array_key_exists($state, self::STATES) ? $state : 'all';
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        return view('admin.payments.index', [
            'invoices' => self::in(Invoice::query()->with('brand.user'), $state)
                ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w->where('number', 'ilike', $like)->orWhereHas('brand', fn (Builder $x) => $x->where('business_name', 'ilike', $like))))
                ->latest('issued_at')->paginate(30)->withQueryString(),
            'counts' => collect(self::STATES)->map(fn (string $l, string $s) => self::in(Invoice::query(), $s)->count()),
            'sums' => [
                'This month' => self::sum(Invoice::query()->real()->where('status', 'paid')->where('issued_at', '>=', now()->startOfMonth())),
                'Last month' => self::sum(Invoice::query()->real()->where('status', 'paid')->whereBetween('issued_at', [now()->subMonthNoOverflow()->startOfMonth(), now()->startOfMonth()])),
                'Not paid' => self::sum(Invoice::query()->real()->where('status', 'open')),
                'Gone back' => self::sum(Invoice::query()->real()->where('refunded_cents', '>', 0), 'refunded_cents'),
            ],
            'tests' => $tests = Subscription::query()->where('live', false)->pluck('brand_profile_id')->all(),
            'hasTests' => Invoice::query()->whereIn('brand_profile_id', $tests)->exists(),
            'state' => $state,
            'q' => $q,
        ]);
    }

    /** @param Builder<Invoice> $of @return Builder<Invoice> */
    private static function in(Builder $of, string $state): Builder
    {
        return match ($state) {
            'paid' => $of->where('status', 'paid'),
            'open' => $of->whereIn('status', ['open', 'uncollectible']),
            'refunded' => $of->where('refunded_cents', '>', 0),
            'void' => $of->where('status', 'void'),
            default => $of,
        };
    }

    /** Each currency for itself, never added up. @param Builder<Invoice> $of */
    private static function sum(Builder $of, string $column = ''): string
    {
        $all = $of->selectRaw('currency, sum('.($column ?: 'total_cents - refunded_cents').') as cents')->groupBy('currency')->pluck('cents', 'currency');

        return collect(Currency::cases())->map(fn (Currency $in) => [$in, (int) ($all[$in->value] ?? 0)])->filter(fn (array $of) => $of[0] === Currency::Eur || $of[1] > 0)->map(fn (array $of) => $of[0]->money($of[1]))->implode(' + ');
    }

    public function refund(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'decimal:0,2', 'min:0.01']]);

        return $this->try(function () use ($invoice, $data) {
            $cents = (int) round(((float) $data['amount']) * 100);
            $this->desk->refund($invoice, $cents);

            return $invoice->money($cents)." of {$invoice->number} is on its way back to {$invoice->brand->business_name}, and they have been told.";
        });
    }

    public function retry(Invoice $invoice): RedirectResponse
    {
        return $this->try(fn () => $this->desk->retry($invoice)->status === 'paid' ? "{$invoice->number} is paid." : "{$invoice->number} is still not paid.");
    }

    public function void(Invoice $invoice): RedirectResponse
    {
        return $this->try(function () use ($invoice) {
            $this->desk->void($invoice);

            return "{$invoice->number} is cancelled. Nobody has to pay it.";
        });
    }

    /** @param Closure(): string $do */
    private function try(Closure $do): RedirectResponse
    {
        try {
            return back()->with('admin_success', $do());
        } catch (StripeException|PlanException $e) {
            return back()->with('admin_error', $e->getMessage());
        }
    }
}
