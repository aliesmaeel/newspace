<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\AdminBookingCreatedMail;
use App\Mail\CustomerBookingApprovedMail;
use App\Mail\NewSubscriberMail;
use App\Models\Appointment;
use App\Models\BookingUnavailability;
use App\Models\Briefing;
use App\Models\Event;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\IntegrationSettingsService;
use App\Services\StripeSubscriptionService;
use App\Support\CoachingSlots;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

class SubscriptionController extends Controller
{
    private const COACHING_NAME = 'One-to-one executive leadership coaching';
    private const COACHING_KEY = 'executive-coaching';

    public function __construct(private StripeSubscriptionService $stripe) {}

    public function show(Request $request): JsonResponse
    {
        $plan = SubscriptionPlan::current();
        $subscription = $request->user()?->subscription;

        if ($subscription && ($subscription->stripe_checkout_session_id || $subscription->stripe_subscription_id)) {
            $subscription = $this->stripe->refresh($subscription);
        }

        $active = (bool) $subscription?->isActive();

        return response()->json([
            'plan' => $plan ? [
                'name' => $plan->name,
                'description' => $plan->description,
                'price_label' => $plan->priceLabel(),
                'available' => $plan->isPurchasable(),
                'coaching_sessions_per_year' => $plan->coaching_sessions_per_year,
            ] : null,
            'subscription' => $subscription ? $this->subscriptionPayload($subscription) : null,
            'events' => $this->includedEvents(),
            'briefings' => $active ? $this->briefings() : [],
        ]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $addressLocked = $request->user()->subscription?->address_confirmed_at !== null;
        $validated = $request->validate(($addressLocked ? [] : $this->addressRules()) + [
            'return_base_url' => ['nullable', 'url:http,https'],
        ]);

        $plan = SubscriptionPlan::current();
        if (! $plan?->isPurchasable()) {
            return response()->json(['message' => 'Subscriptions are not open yet.'], 422);
        }

        $subscription = Subscription::query()->firstOrCreate(
            ['user_id' => $request->user()->id],
            ['subscription_plan_id' => $plan->id],
        );

        if ($subscription->stripe_checkout_session_id || $subscription->stripe_subscription_id) {
            $subscription = $this->stripe->refresh($subscription);
        }

        if ($subscription->isActive() || in_array($subscription->status, ['past_due', 'unpaid'], true)) {
            return response()->json(['message' => 'You already have a subscription.'], 422);
        }

        unset($validated['return_base_url']);
        // A previous, ended Stripe subscription must not block matching the new one.
        $subscription->update($validated + [
            'status' => Subscription::STATUS_PENDING,
            'stripe_subscription_id' => null,
        ]);

        try {
            $url = $this->stripe->createCheckoutUrl(
                $subscription,
                $plan,
                (string) ($request->input('return_base_url') ?: config('app.url')),
            );
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Could not start the payment. Please try again later.'], 422);
        }

        return response()->json(['checkout_url' => $url]);
    }

    /** The subscriber can save the address once. */
    public function updateAddress(Request $request, IntegrationSettingsService $settings): JsonResponse
    {
        $validated = $request->validate($this->addressRules());

        $subscription = $request->user()->subscription;
        abort_unless($subscription !== null, 404);

        $previous = $subscription->formattedAddress();

        // Conditional update, so two quick submits cannot both get through.
        $saved = Subscription::query()
            ->whereKey($subscription->id)
            ->whereNull('address_confirmed_at')
            ->update($validated + ['address_confirmed_at' => now()]);

        if ($saved === 0) {
            return response()->json(['message' => 'Your address is already saved. Please contact us to change it.'], 403);
        }

        $subscription->refresh();
        $adminEmail = $settings->mailAdminAddress();

        // The owner was emailed the checkout address, so tell them if it changed.
        if ($adminEmail && $subscription->isActive() && $subscription->formattedAddress() !== $previous) {
            try {
                Mail::to($adminEmail)->send(new NewSubscriberMail($subscription, addressChanged: true));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return response()->json(['message' => 'Address saved.']);
    }

    public function billingPortal(Request $request): JsonResponse
    {
        $subscription = $request->user()->subscription;
        abort_unless($subscription?->stripe_customer_id !== null, 404);

        try {
            // Use the host the browser is on, including the port, so Stripe's return link lands back on this site.
            $url = $this->stripe->billingPortalUrl(
                $subscription,
                $request->getSchemeAndHttpHost(),
            );
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Billing management is unavailable. Please contact us.'], 422);
        }

        return response()->json(['url' => $url]);
    }

    public function coachingSlots(Request $request): JsonResponse
    {
        $validated = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        if (! $this->stripe->activeSubscriptionFor($request->user())) {
            return response()->json(['message' => 'An active subscription is required.'], 403);
        }

        return response()->json(['slots' => CoachingSlots::forDate($validated['date'])]);
    }

    public function bookCoaching(Request $request, IntegrationSettingsService $settings): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'string', 'in:' . implode(',', CoachingSlots::labels())],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $user = $request->user();
        $subscription = $this->stripe->activeSubscriptionFor($user);
        if (! $subscription) {
            return response()->json(['message' => 'An active subscription is required.'], 403);
        }

        $at = CoachingSlots::at($validated['date'], $validated['time']);

        if ($at->lt(now()) || $at->gt($this->lastBookableDate($subscription))) {
            throw ValidationException::withMessages(['date' => 'Choose a date within your current subscription year.']);
        }

        // One booking per day at a time, so two people cannot take neighbouring slots at once.
        $appointment = Cache::lock("coaching-booking:{$validated['date']}", 10)->block(5, fn (): Appointment => DB::transaction(function () use ($subscription, $user, $at, $validated): Appointment {
            // Serialises concurrent bookings by the same subscriber so the yearly limit holds.
            $locked = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            if ($locked->coachingSessionsUsed($at) >= $this->sessionLimit($locked)) {
                throw ValidationException::withMessages(['date' => 'You have used all your coaching sessions for that subscription year.']);
            }

            if (! CoachingSlots::isAvailable($validated['date'], $validated['time'])) {
                throw ValidationException::withMessages(['time' => 'This time slot is no longer available.']);
            }

            [$firstName, $lastName] = array_pad(preg_split('/\s+/', trim($user->name), 2), 2, '');

            return Appointment::create([
                'subscription_id' => $locked->id,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $user->email,
                'phone' => (string) ($user->phone ?: $locked->shipping_phone),
                'message' => $validated['message'] ?? null,
                'appointment_at' => $at,
                'appointment_date' => $at->toDateString(),
                'appointment_time' => $at->format('H:i:s'),
                'program_plan_key' => self::COACHING_KEY,
                'program_plan_name' => self::COACHING_NAME,
                'requires_payment' => false,
                'payment_status' => 'unpaid',
                'status' => Appointment::STATUS_APPROVED,
                'approved_at' => now(),
            ]);
        }));

        try {
            Mail::to($user->email)->send(new CustomerBookingApprovedMail($appointment));

            if ($adminEmail = $settings->mailAdminAddress()) {
                $dashboardUrl = rtrim(config('app.url'), '/') . "/admin/appointments/{$appointment->id}/edit";
                Mail::to($adminEmail)->send(new AdminBookingCreatedMail($appointment, $dashboardUrl, 'New coaching session booked'));
            }
        } catch (Throwable $e) {
            report($e);
        }

        return response()->json(['message' => 'Your coaching session is booked.'], 201);
    }

    private function sessionLimit(Subscription $subscription): int
    {
        return (int) ($subscription->plan?->coaching_sessions_per_year ?? 4);
    }

    /** The end of the current coaching year, or earlier if the subscription is being cancelled. */
    private function lastBookableDate(Subscription $subscription): Carbon
    {
        $last = Carbon::instance($subscription->coachingYear(now())[1])->subDay()->endOfDay();

        if ($subscription->cancel_at_period_end && $subscription->current_period_end?->lt($last)) {
            return Carbon::instance($subscription->current_period_end);
        }

        return $last;
    }

    /**
     * Days the admin has closed completely.
     *
     * @return list<string>
     */
    private function closedDates(Carbon $until): array
    {
        return BookingUnavailability::query()
            ->where('is_full_day', true)
            ->whereDate('blocked_date', '>=', now()->toDateString())
            ->whereDate('blocked_date', '<=', $until->toDateString())
            ->get()
            ->map(fn (BookingUnavailability $block): string => $block->blocked_date->toDateString())
            ->all();
    }

    /**
     * @return array<string, list<string>>
     */
    private function addressRules(): array
    {
        return [
            'shipping_name' => ['required', 'string', 'max:255'],
            'address_line1' => ['required', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'postal_code' => ['required', 'string', 'max:32'],
            'country' => ['required', 'string', 'max:255'],
            'shipping_phone' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function subscriptionPayload(Subscription $subscription): array
    {
        $active = $subscription->isActive();

        $data = [
            'status' => $subscription->status,
            'active' => $active,
            'current_period_end' => $subscription->current_period_end?->toIso8601String(),
            'cancel_at_period_end' => $subscription->cancel_at_period_end,
            'can_manage_billing' => $subscription->stripe_customer_id !== null,
            'journal_sent_at' => $subscription->journal_sent_at?->toIso8601String(),
            'address_locked' => $subscription->address_confirmed_at !== null,
            'address' => $subscription->only(array_keys($this->addressRules())),
        ];

        if ($active) {
            $limit = $this->sessionLimit($subscription);
            $used = $subscription->coachingSessionsUsed(now());

            $data['coaching'] = [
                'limit' => $limit,
                'used' => $used,
                'remaining' => max(0, $limit - $used),
                'year_starts_on' => $subscription->coachingYear(now())[0]->toDateString(),
                'year_ends_on' => $subscription->coachingYear(now())[1]->toDateString(),
                'closed_dates' => $this->closedDates($this->lastBookableDate($subscription)),
                'last_bookable_date' => $this->lastBookableDate($subscription)->toDateString(),
                'meeting_url' => app(IntegrationSettingsService::class)->zoomMeetingUrl(),
                'sessions' => $subscription->coachingSessions()
                    ->where('status', '!=', Appointment::STATUS_REJECTED)
                    ->orderByDesc('appointment_at')
                    ->get()
                    ->map(fn (Appointment $a): array => [
                        'id' => $a->id,
                        'iso_date' => $a->appointment_at->toDateString(),
                        'date' => $a->appointment_at->format('D, j M Y'),
                        'time' => $a->appointment_at->format('g:i A'),
                        'upcoming' => $a->appointment_at->isFuture(),
                    ])
                    ->all(),
            ];
        }

        return $data;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function includedEvents(): array
    {
        return Event::query()
            ->where('is_active', true)
            ->where('included_in_subscription', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Event $event): array => ['slug' => $event->slug, 'title' => $event->title])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function briefings(): array
    {
        $briefing = Briefing::query()->where('is_published', true)->latest('id')->first();

        if (! $briefing) {
            return [];
        }

        return [[
            'id' => $briefing->id,
            'title' => $briefing->title,
            'month' => $briefing->briefing_month->format('F Y'),
            'link_url' => $briefing->link_url,
            'body' => $briefing->body,
        ]];
    }
}
