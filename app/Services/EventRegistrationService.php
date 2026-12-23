<?php

namespace App\Services;

use App\Models\EventOccurrence;
use App\Models\EventPromoCode;
use App\Models\EventRegistration;
use App\Models\EventRegistrationHistory;
use App\Models\User;
use Illuminate\Support\Str;
use RuntimeException;

class EventRegistrationService
{
    public function __construct(
        private StripeEventCheckoutService $checkout,
        private EventRegistrationNotificationService $notifications,
        private StripeSubscriptionService $subscriptions,
    ) {}

    /**
     * @return array{status: string, message?: string, checkout_url?: string, registration_id?: int}
     */
    public function register(User $user, EventOccurrence $occurrence, ?string $promoCodeInput = null, ?string $returnBaseUrl = null): array
    {
        $occurrence->loadMissing('event.eventType');
        $event = $occurrence->event;

        if (! $event || ! $event->is_active || ! $occurrence->is_active) {
            throw new RuntimeException('This event session is not available.');
        }

        $existing = EventRegistration::query()
            ->where('event_occurrence_id', $occurrence->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing && $existing->status === 'confirmed') {
            throw new RuntimeException('You are already registered for this session.');
        }

        $subscription = $event->included_in_subscription
            ? $this->subscriptions->activeSubscriptionFor($user)
            : null;

        // A subscriber's seat needs no promo code and does not use up the first-visit-free offer.
        $promo = $subscription ? null : $this->resolvePromoCode($occurrence, $promoCodeInput);
        $isFirstTimeFree = ! $subscription
            && (bool) $event->first_time_free
            && $event->event_type_id !== null
            && ! EventRegistrationHistory::query()
                ->where('user_id', $user->id)
                ->where('event_type_id', $event->event_type_id)
                ->where('status', 'confirmed')
                ->exists();

        $isFree = $subscription !== null
            || $isFirstTimeFree
            || ($promo !== null && $promo->isFree())
            || (int) $occurrence->price_cents < 100;

        if ($existing) {
            $registration = $existing;
        } else {
            $registration = EventRegistration::create([
                'event_id' => $event->id,
                'event_occurrence_id' => $occurrence->id,
                'user_id' => $user->id,
                'status' => 'pending_payment',
                'payment_status' => 'pending',
            ]);
        }

        if ($isFree) {
            // An earlier solo checkout must not stay payable once the seat is free.
            if ($registration->stripe_checkout_session_id) {
                $this->checkout->expireSession($registration->stripe_checkout_session_id);
            }

            $registration->update([
                'subscription_id' => $subscription?->id,
                'stripe_checkout_session_id' => null,
                'status' => 'confirmed',
                'payment_status' => 'paid',
                'used_first_event_free' => $isFirstTimeFree,
                'event_promo_code_id' => $promo?->id,
                'registered_at' => now(),
            ]);

            if ($promo) {
                $promo->increment('uses_count');
            }

            $this->notifications->sendConfirmation($registration);

            return [
                'status' => 'confirmed',
                'message' => $subscription
                    ? 'This event is included in your subscription. You are registered!'
                    : ($isFirstTimeFree
                    ? 'Your first ' . ($event->eventType?->name ?? 'event') . ' event is free. You are registered!'
                    : ($promo ? 'Promo code applied. You are registered!' : 'You are registered!')),
                'registration_id' => $registration->id,
            ];
        }

        if (trim((string) $occurrence->stripe_price_id) === '') {
            throw new RuntimeException('This event session is not synced to Stripe yet. Please contact support.');
        }

        $session = $this->checkout->createSession($registration, $occurrence, $returnBaseUrl, $promo);

        $registration->update([
            'status' => 'pending_payment',
            'payment_status' => 'pending',
            'stripe_checkout_session_id' => $session->id,
            'event_promo_code_id' => $promo?->id,
            'used_first_event_free' => false,
        ]);

        return [
            'status' => 'checkout',
            'checkout_url' => $session->url,
            'registration_id' => $registration->id,
        ];
    }

    private function resolvePromoCode(EventOccurrence $occurrence, ?string $input): ?EventPromoCode
    {
        $code = Str::upper(trim((string) $input));
        if ($code === '') {
            return null;
        }

        $promo = EventPromoCode::query()
            ->where('event_occurrence_id', $occurrence->id)
            ->where('code', $code)
            ->first();

        if (! $promo || ! $promo->isValid()) {
            throw new RuntimeException('This promo code is invalid or expired.');
        }

        return $promo;
    }
}
