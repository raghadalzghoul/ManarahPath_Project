<?php

namespace App\Services\Billing;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Subscription;
use Stripe\Subscription as StripeSubscription;
use Throwable;

/**
 * Keeps Cashier's subscriptions table in sync by ASKING Stripe (no webhook needed, so it also works on
 * localhost): right after Checkout (with the session id), and when the Plan page opens (cancel/renew done
 * in the Customer Portal). If a webhook is set up later, Cashier's /stripe/webhook keeps working too.
 */
class SubscriptionSync
{
    /** After Stripe Checkout: check the session really belongs to this user and is paid, then save it. */
    public function fromCheckoutSession(User $user, string $sessionId): bool
    {
        $session = Cashier::stripe()->checkout->sessions->retrieve($sessionId, ['expand' => ['subscription']]);

        $paid = $session->mode === 'subscription'
            && $session->status === 'complete'
            && $session->customer === $user->stripe_id
            && $session->subscription instanceof StripeSubscription;

        if (! $paid) {
            return false;
        }

        $this->save($user, $session->subscription);

        return true;
    }

    /** Refresh the user's subscriptions from Stripe (at most once a minute per user, to stay fast). */
    public function refresh(User $user, bool $force = false): void
    {
        if (! $user->hasStripeId() || (! $force && ! Cache::add("billing-sync:{$user->id}", true, 60))) {
            return;
        }

        try {
            $subscriptions = Cashier::stripe()->subscriptions->all([
                'customer' => $user->stripe_id,
                'status' => 'all',
                'limit' => 10,
            ]);

            foreach ($subscriptions->data as $stripeSubscription) {
                $this->save($user, $stripeSubscription);
            }
        } catch (Throwable $e) {
            report($e); // Stripe unreachable: keep what we have
        }
    }

    /** Create or update Cashier's rows (subscription + its items) from a Stripe subscription. */
    public function save(User $user, StripeSubscription $stripe): Subscription
    {
        $item = $stripe->items->data[0] ?? null;

        // The period end moved from the subscription to its items in newer Stripe API versions.
        $periodEnd = $stripe->current_period_end ?? $item?->current_period_end ?? null;

        $endsAt = match (true) {
            in_array($stripe->status, ['canceled', 'incomplete_expired'], true) => $stripe->ended_at ?? $stripe->canceled_at ?? time(),
            (bool) $stripe->cancel_at => $stripe->cancel_at,
            (bool) $stripe->cancel_at_period_end => $periodEnd,
            default => null,
        };

        $subscription = $user->subscriptions()->updateOrCreate(
            ['stripe_id' => $stripe->id],
            [
                'type' => $stripe->metadata['type'] ?? $stripe->metadata['name'] ?? 'default',
                'stripe_status' => $stripe->status,
                'stripe_price' => count($stripe->items->data) === 1 ? $item?->price->id : null,
                'quantity' => count($stripe->items->data) === 1 ? ($item?->quantity ?? null) : null,
                'trial_ends_at' => $stripe->trial_end ? Carbon::createFromTimestamp($stripe->trial_end) : null,
                'ends_at' => $endsAt ? Carbon::createFromTimestamp($endsAt) : null,
            ]
        );

        foreach ($stripe->items->data as $stripeItem) {
            $subscription->items()->updateOrCreate(
                ['stripe_id' => $stripeItem->id],
                [
                    'stripe_product' => is_string($stripeItem->price->product) ? $stripeItem->price->product : $stripeItem->price->product->id,
                    'stripe_price' => $stripeItem->price->id,
                    'quantity' => $stripeItem->quantity ?? null,
                ]
            );
        }

        return $subscription;
    }
}
