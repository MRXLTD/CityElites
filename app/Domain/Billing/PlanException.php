<?php

namespace App\Domain\Billing;

use RuntimeException;

/** A refusal to do with plans and payment, with a code for the apps. */
class PlanException extends RuntimeException
{
    /** @param array<string, mixed> $context */
    private function __construct(public readonly string $reason, string $message, public readonly int $status = 409, public readonly array $context = [])
    {
        parent::__construct($message);
    }

    /** The brand's plan doesn't include it, or not another one. */
    public static function limit(Feature $feature, Plan $plan, ?int $limit): self
    {
        return new self('plan_limit', $plan->refusal($feature), 403, ['feature' => $feature->value, 'limit' => $limit, 'plan' => $plan->name]);
    }

    public static function notOpen(): self
    {
        return new self('payments_closed', w('Paying for a plan opens soon.'));
    }

    public static function notOffered(): self
    {
        return new self('plan_not_offered', w('This plan is no longer offered.'));
    }

    public static function noSubscription(): self
    {
        return new self('no_subscription', w('There is no subscription to change.'));
    }

    public static function alreadySubscribed(): self
    {
        return new self('already_subscribed', w('You have a plan already. Change it instead.'));
    }

    /** Stripe said no, or nothing at all. */
    public static function provider(): self
    {
        return new self('payment_provider', w('We can’t reach our payment provider right now. Please try again in a minute.'), 502);
    }
}
