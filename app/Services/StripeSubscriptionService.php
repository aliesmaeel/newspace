<?php

namespace App\Services;

use App\Mail\NewSubscriberMail;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\NewSubscriberCreated;
use App\Support\AdminNotifications;
use App\Support\StripeCurrentMode;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Stripe\BillingPortal\Session as BillingPortalSession;
use Stripe\Checkout\Session;
use Stripe\Price;
use Stripe\Product;
use Stripe\Stripe;
use Stripe\Subscription as StripeSubscription;
use Throwable;

class StripeSubscriptionService
{
    public function __construct(
        private IntegrationSettingsService $settings,
        private StripeTransactionRecorder $transactions,
    ) {}

    public function syncPlan(SubscriptionPlan $plan): void
    {
        if ($plan->price_cents < 100) {
            throw new RuntimeException('Set a price of at least 100 cents before syncing to Stripe.');
        }

        $this->useStripeKey();

        $productId = StripeCurrentMode::existingProductId($plan->stripe_product_id);
        if ($productId === null) {
            $productId = Product::create(['name' => $plan->name])->id;
        } else {
            Product::update($productId, ['name' => $plan->name]);
        }

        $price = Price::create([
            'product' => $productId,
            'unit_amount' => $plan->price_cents,
            'currency' => config('services.stripe.currency', 'gbp'),
            'recurring' => ['interval' => 'month', 'interval_count' => $plan->billing_interval_months],
        ]);

        $plan->update(['stripe_product_id' => $productId, 'stripe_price_id' => $price->id]);
    }

    public function createCheckoutUrl(Subscription $subscription, SubscriptionPlan $plan, string $returnBaseUrl): string
    {
        $this->useStripeKey();

        // Close any earlier, unfinished checkout so the customer cannot pay twice.
        if ($subscription->stripe_checkout_session_id) {
            try {
                Session::retrieve($subscription->stripe_checkout_session_id)->expire();
            } catch (Throwable) {
                // Already completed or expired.
            }
        }

        $appUrl = rtrim($returnBaseUrl, '/');
        $metadata = ['subscription_record_id' => (string) $subscription->id];

        $session = Session::create([
            'mode' => 'subscription',
            'success_url' => "{$appUrl}/subscription?checkout=success",
            'cancel_url' => "{$appUrl}/subscription?checkout=cancelled",
            'customer_email' => $subscription->user->email,
            'line_items' => [['quantity' => 1, 'price' => $plan->stripe_price_id]],
            'metadata' => $metadata,
            'subscription_data' => ['metadata' => $metadata],
        ]);

        $subscription->update([
            'subscription_plan_id' => $plan->id,
            'stripe_checkout_session_id' => $session->id,
        ]);

        return $session->url;
    }

    public function billingPortalUrl(Subscription $subscription, string $returnBaseUrl): string
    {
        $this->useStripeKey();

        $returnUrl = rtrim($returnBaseUrl, '/') . '/subscription?billing=return';

        return BillingPortalSession::create([
            'customer' => $subscription->stripe_customer_id,
            'return_url' => $returnUrl,
        ])->url;
    }

    /**
     * Pull the latest state from Stripe. Covers a missed or unconfigured webhook.
     */
    public function refresh(Subscription $subscription): Subscription
    {
        try {
            $this->useStripeKey();

            // Only an unlinked checkout is applied, so an old payment is never recorded twice.
            if ($subscription->stripe_checkout_session_id && ! $subscription->stripe_subscription_id) {
                $session = Session::retrieve($subscription->stripe_checkout_session_id);
                if ($session->status === 'complete') {
                    $this->applyCheckoutSession($session);

                    return $subscription->refresh();
                }
            }

            if ($subscription->stripe_subscription_id) {
                $this->apply($subscription, StripeSubscription::retrieve($subscription->stripe_subscription_id));
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $subscription->refresh();
    }

    public function applyCheckoutSession(object $session): void
    {
        $subscription = Subscription::query()->find((int) ($session->metadata->subscription_record_id ?? 0));
        $stripeSubscriptionId = (string) ($session->subscription ?? '');

        if (! $subscription || $stripeSubscriptionId === '') {
            return;
        }

        $this->useStripeKey();
        $subscription->update(['stripe_subscription_id' => $stripeSubscriptionId]);
        $this->apply($subscription, StripeSubscription::retrieve($stripeSubscriptionId));

        $this->transactions->recordCheckoutSession(
            $session,
            $subscription->user->email,
            'paid',
            'subscription_checkout',
        );
    }

    /** Handles customer.subscription.* webhook events. */
    public function applyStripeSubscription(object $stripeSubscription): void
    {
        $subscription = Subscription::query()->where('stripe_subscription_id', $stripeSubscription->id)->first();

        if (! $subscription) {
            // The event can arrive before checkout.session.completed.
            $subscription = Subscription::query()
                ->whereNull('stripe_subscription_id')
                ->find((int) ($stripeSubscription->metadata->subscription_record_id ?? 0));
        }

        if ($subscription) {
            $this->apply($subscription, $stripeSubscription);
        }
    }

    private function apply(Subscription $subscription, object $stripeSubscription): void
    {
        // Newer Stripe API versions report the period on the subscription item.
        $periodEnd = $stripeSubscription->items->data[0]->current_period_end
            ?? $stripeSubscription->current_period_end
            ?? null;

        $subscription->update([
            'status' => (string) $stripeSubscription->status,
            'stripe_subscription_id' => (string) $stripeSubscription->id,
            'stripe_customer_id' => (string) $stripeSubscription->customer,
            'current_period_end' => $periodEnd ? Carbon::createFromTimestamp($periodEnd, config('app.timezone')) : null,
            'cancel_at_period_end' => (bool) ($stripeSubscription->cancel_at_period_end ?? false)
                || ! empty($stripeSubscription->cancel_at),
        ]);

        if (! in_array($subscription->status, Subscription::ACTIVE_STATUSES, true)) {
            return;
        }

        // Atomic, so a webhook and a page load cannot both announce the new subscriber.
        $isNew = Subscription::query()
            ->whereKey($subscription->id)
            ->whereNull('started_at')
            ->update(['started_at' => now()]) > 0;

        if ($isNew) {
            $subscription = $subscription->refresh();
            AdminNotifications::send(new NewSubscriberCreated($subscription));
            $this->notifyOwner($subscription);
        }
    }

    private function notifyOwner(Subscription $subscription): void
    {
        $adminEmail = $this->settings->mailAdminAddress();
        if (! $adminEmail) {
            return;
        }

        try {
            Mail::to($adminEmail)->send(new NewSubscriberMail($subscription));
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function useStripeKey(): void
    {
        $secretKey = (string) $this->settings->stripe('secret_key');
        if ($secretKey === '') {
            throw new RuntimeException('Stripe secret key is missing in Integration Settings.');
        }

        Stripe::setApiKey($secretKey);
    }

    public function activeSubscriptionFor(?User $user): ?Subscription
    {
        $subscription = $user?->subscription()->first();
        if (! $subscription) {
            return null;
        }

        $stale = $subscription->status === Subscription::STATUS_PENDING
            ? $subscription->stripe_checkout_session_id !== null
            : $subscription->current_period_end?->isPast();

        if ($stale) {
            $subscription = $this->refresh($subscription);
        }

        return $subscription->isActive() ? $subscription : null;
    }
}
