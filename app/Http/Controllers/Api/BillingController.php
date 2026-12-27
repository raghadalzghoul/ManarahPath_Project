<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Billing\SubscriptionSync;
use App\Services\Billing\UsageLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Plan & billing: Free or Pro, this month's usage, and Stripe (Checkout to subscribe, Customer Portal to
 * change the card or cancel). The subscription is saved by asking Stripe (SubscriptionSync): no webhook
 * is needed. If a webhook is set up later (/stripe/webhook, Cashier), it keeps working too.
 */
class BillingController extends Controller
{
    /** GET /api/billing */
    public function show(Request $request, UsageLimits $limits, SubscriptionSync $sync): JsonResponse
    {
        $user = $request->user();
        $sync->refresh($user, force: $request->boolean('refresh')); // cancelled or renewed on Stripe?
        $subscription = $user->subscription('default');

        return response()->json(['data' => [
            'plan' => $limits->plan($user),
            'price_label' => config('manarah.pro_price_label'),
            'checkout_ready' => filled(config('manarah.pro_price')) && filled(config('cashier.secret')),
            'usage' => $limits->summary($user),
            'resets_at' => now()->addMonthNoOverflow()->startOfMonth()->toDateString(),
            'subscription' => $subscription ? [
                'status' => $subscription->stripe_status,
                'on_grace_period' => $subscription->onGracePeriod(), // cancelled, but Pro until ends_at
                'ends_at' => $subscription->ends_at?->toDateString(),
            ] : null,
            'free_limits' => config('manarah.plans.free'),
            'pro_limits' => config('manarah.plans.pro'),
        ]]);
    }

    /** POST /api/billing/checkout  →  { url } of a Stripe Checkout page for Pro */
    public function checkout(Request $request, UsageLimits $limits): JsonResponse
    {
        $user = $request->user();
        abort_if($limits->isPro($user), 409, 'You already have Pro.');
        abort_unless(filled(config('manarah.pro_price')), 503, 'Payments are not set up yet (STRIPE_PRO_PRICE is missing).');

        $frontend = rtrim(config('app.frontend_url', 'http://localhost:5173'), '/');

        $checkout = $user->newSubscription('default', config('manarah.pro_price'))
            ->allowPromotionCodes()
            ->checkout([
                // Stripe puts the real session id here: the page sends it back to confirm() below.
                'success_url' => "{$frontend}/dashboard/billing?checkout=success&session_id={CHECKOUT_SESSION_ID}",
                'cancel_url' => "{$frontend}/dashboard/billing?checkout=cancelled",
            ]);

        return response()->json(['url' => $checkout->url]);
    }

    /** POST /api/billing/confirm  { session_id }  →  back from Stripe Checkout: save the subscription now */
    public function confirm(Request $request, SubscriptionSync $sync): JsonResponse
    {
        $data = $request->validate(['session_id' => ['required', 'string', 'starts_with:cs_', 'max:255']]);
        $user = $request->user();

        abort_unless($user->hasStripeId(), 409, 'No payment was found for this account.');
        abort_unless($sync->fromCheckoutSession($user, $data['session_id']), 409, 'This payment isn\'t complete yet.');

        return response()->json(['message' => 'Pro is active.']);
    }

    /** POST /api/billing/portal  →  { url } of the Stripe Customer Portal (card, invoices, cancel) */
    public function portal(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasStripeId(), 409, 'There is no subscription to manage yet.');

        $frontend = rtrim(config('app.frontend_url', 'http://localhost:5173'), '/');

        return response()->json(['url' => $user->billingPortalUrl("{$frontend}/dashboard/billing")]);
    }
}
