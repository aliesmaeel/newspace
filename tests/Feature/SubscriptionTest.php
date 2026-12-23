<?php

namespace Tests\Feature;

use App\Mail\NewSubscriberMail;
use App\Models\Briefing;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\IntegrationSetting;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;
use Tests\TestCase;

/**
 * Needs MySQL (an existing migration uses SHOW INDEX) and a throwaway database:
 * DB_CONNECTION=mysql DB_DATABASE=bussinessfamily_test php artisan test
 */
class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private FakeStripe $stripe;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'mysql' || ! str_ends_with((string) getenv('DB_DATABASE'), '_test')) {
            $this->markTestSkipped('Set DB_CONNECTION=mysql and a DB_DATABASE ending in _test.');
        }

        parent::setUp();

        Mail::fake();
        config(['mail.admin_address' => 'owner@example.com']);
        IntegrationSetting::query()->forceCreate([
            'id' => 1,
            'stripe_secret_key' => 'sk_test_fake',
            'zoom_meeting_url' => 'https://zoom.test/shared',
        ]);
        ApiRequestor::setHttpClient($this->stripe = new FakeStripe);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(CurlClient::instance());
        parent::tearDown();
    }

    public function test_checkout_then_return_activates_the_subscription_once(): void
    {
        SubscriptionPlan::current()->update(['price_cents' => 120000, 'stripe_price_id' => 'price_1']);
        $user = $this->user();

        $this->actingAs($user)->postJson('/api/subscription/checkout', $this->address())
            ->assertOk()->assertJsonPath('checkout_url', 'https://stripe.test/pay');

        $this->stripe->sessionStatus = 'complete';
        $this->stripeGet($user)->assertJsonPath('subscription.active', true);
        $this->stripeGet($user)->assertJsonPath('subscription.coaching.remaining', 4);

        $this->assertSame(1, Transaction::query()->where('type', 'subscription_checkout')->count());
        Mail::assertSent(NewSubscriberMail::class, 1);
        $this->actingAs($user)->postJson('/api/subscription/checkout', $this->address())->assertStatus(422);
    }

    public function test_checkout_is_closed_until_a_price_is_synced(): void
    {
        $this->actingAs($this->user())->postJson('/api/subscription/checkout', $this->address())->assertStatus(422);
    }

    public function test_billing_portal_returns_to_this_site(): void
    {
        $user = $this->subscriber([
            'stripe_customer_id' => 'cus_1',
            'stripe_subscription_id' => 'sub_1',
        ]);

        $this->actingAs($user)
            ->postJson('/api/subscription/billing-portal', ['return_base_url' => 'https://evil.example'])
            ->assertOk()
            ->assertJsonPath('url', 'https://stripe.test/portal');

        $this->assertNotNull($this->stripe->portalReturnUrl);
        $this->assertStringStartsWith('http://localhost', $this->stripe->portalReturnUrl);
        $this->assertStringEndsWith('/subscription?billing=return', $this->stripe->portalReturnUrl);
        $this->assertStringNotContainsString('evil.example', $this->stripe->portalReturnUrl);
    }

    public function test_a_scheduled_cancellation_is_saved_when_the_subscription_page_loads(): void
    {
        $user = $this->subscriber([
            'stripe_customer_id' => 'cus_1',
            'stripe_subscription_id' => 'sub_1',
            'cancel_at_period_end' => false,
        ]);
        $this->stripe->cancelAt = now()->addYear()->timestamp;

        $this->stripeGet($user)
            ->assertJsonPath('subscription.active', true)
            ->assertJsonPath('subscription.cancel_at_period_end', true);
    }

    public function test_changing_the_price_requires_a_new_stripe_sync(): void
    {
        $plan = SubscriptionPlan::current();
        $plan->update(['price_cents' => 1000, 'stripe_price_id' => 'price_1']);
        $plan->update(['price_cents' => 2000]);

        $this->assertNull($plan->fresh()->stripe_price_id);
    }

    public function test_coaching_is_limited_to_four_per_subscription_year(): void
    {
        $this->travelTo('2027-03-01 08:00:00');
        $user = $this->subscriber();

        foreach (['2027-03-02', '2027-03-03', '2027-03-04', '2027-03-05'] as $date) {
            $this->book($user, $date)->assertCreated();
        }
        $this->book($user, '2027-03-08')->assertStatus(422)->assertJsonValidationErrors('date');

        // Rejecting a session in the dashboard gives it back.
        $user->subscription->coachingSessions()->first()->updateQuietly(['status' => 'rejected']);
        $this->book($user, '2027-03-08')->assertCreated();
    }

    public function test_coaching_can_be_booked_anywhere_in_the_subscription_year(): void
    {
        $this->travelTo('2027-03-01 08:00:00');
        $user = $this->subscriber();

        $this->book($user, '2028-02-28')->assertCreated();
        $this->book($user, '2028-03-02')->assertStatus(422)->assertJsonValidationErrors('date');
        $this->stripeGet($user)
            ->assertJsonPath('subscription.coaching.last_bookable_date', '2028-02-29')
            ->assertJsonPath('subscription.coaching.sessions.0.iso_date', '2028-02-28');
    }

    public function test_coaching_needs_a_subscription_and_a_free_slot(): void
    {
        $this->travelTo('2027-03-01 08:00:00');
        $this->book($this->user(), '2027-03-02')->assertForbidden();

        $this->book($this->subscriber(), '2027-03-02')->assertCreated();
        $this->book($this->subscriber(), '2027-03-02')->assertStatus(422)->assertJsonValidationErrors('time');
    }

    public function test_included_event_is_free_for_subscribers_only(): void
    {
        [$event, $occurrence] = $this->event(included: true);
        $url = "/api/events/{$event->slug}/register";
        $payload = ['occurrence_id' => $occurrence->id];

        $subscriber = $this->subscriber();
        $this->actingAs($subscriber)->postJson($url, $payload)->assertOk()->assertJsonPath('status', 'confirmed');
        $this->assertSame($subscriber->subscription->id, $occurrence->registrations()->first()->subscription_id);

        // A solo buyer goes to Stripe checkout.
        $this->actingAs($this->user())->postJson($url, $payload)->assertOk()->assertJsonPath('status', 'checkout');
    }

    public function test_other_events_are_still_paid_for_subscribers(): void
    {
        [$event, $occurrence] = $this->event(included: false);

        $this->actingAs($this->subscriber())
            ->postJson("/api/events/{$event->slug}/register", ['occurrence_id' => $occurrence->id])
            ->assertOk()->assertJsonPath('status', 'checkout');
    }

    public function test_briefings_are_for_subscribers(): void
    {
        Briefing::create(['title' => 'March', 'link_url' => 'https://example.com/march', 'briefing_month' => '2027-03-01', 'is_published' => true]);

        $subscriber = $this->subscriber();
        $this->stripeGet($this->user())->assertJsonCount(0, 'briefings');
        $this->stripeGet($subscriber)
            ->assertJsonCount(1, 'briefings')
            ->assertJsonPath('briefings.0.link_url', 'https://example.com/march');

        Briefing::query()->first()->update(['title' => 'April', 'link_url' => 'https://example.com/april']);
        $this->stripeGet($subscriber)->assertJsonPath('briefings.0.link_url', 'https://example.com/april');

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        Briefing::create(['title' => 'May', 'link_url' => 'https://example.com/may', 'briefing_month' => '2027-05-01', 'is_published' => true]);
    }

    public function test_lapsed_subscription_loses_access(): void
    {
        $user = $this->subscriber(['status' => 'canceled']);

        $this->travelTo('2027-03-01 08:00:00');
        $this->book($user, '2027-03-02')->assertForbidden();
    }

    public function test_coaching_slots_are_hourly_with_an_hour_break(): void
    {
        $this->travelTo('2027-03-01 08:00:00');
        $this->book($this->subscriber(), '2027-03-02', '1:00 PM')->assertCreated();

        $other = $this->subscriber();
        $slots = $this->actingAs($other)->getJson('/api/subscription/coaching/slots?date=2027-03-02')->assertOk()->json('slots');
        $taken = collect($slots)->where('available', false)->pluck('time')->all();

        $this->assertSame(['10:00 AM', '11:00 AM', '12:00 PM', '1:00 PM', '2:00 PM', '3:00 PM', '4:00 PM', '5:00 PM'], array_column($slots, 'time'));
        $this->assertSame(['12:00 PM', '1:00 PM', '2:00 PM'], $taken);
        $this->book($other, '2027-03-02', '2:00 PM')->assertStatus(422);
        $this->book($other, '2027-03-02', '10:30 AM')->assertStatus(422);
        $this->book($other, '2027-03-02', '3:00 PM')->assertCreated();
    }

    public function test_public_booking_respects_the_coaching_break(): void
    {
        $this->travelTo('2027-03-01 08:00:00');
        $this->book($this->subscriber(), '2027-03-02', '11:00 AM')->assertCreated();

        $this->assertSame(
            ['11:00 AM', '11:30 AM', '12:00 PM', '12:30 PM'],
            $this->getJson('/api/bookings/availability?date=2027-03-02')->json('booked'),
        );
        $this->postJson('/api/bookings', [
            'first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.com', 'phone' => '1',
            'date' => '2027-03-02', 'time' => '12:00 PM',
        ])->assertStatus(422)->assertJsonValidationErrors('time');
    }

    public function test_address_can_be_saved_only_once(): void
    {
        $user = $this->subscriber();

        $this->actingAs($user)->putJson('/api/subscription/address', $this->address())->assertOk();
        $this->actingAs($user->fresh())->putJson('/api/subscription/address', ['city' => 'York'] + $this->address())->assertForbidden();

        $this->assertSame('Leeds', $user->subscription->fresh()->city);
        Mail::assertSent(NewSubscriberMail::class, 1);
    }

    public function test_subscriber_sees_the_event_link_without_registering(): void
    {
        [$event, $occurrence] = $this->event(included: true);
        $occurrence->update(['virtual_link' => 'https://zoom.test/game']);
        $url = "/api/events/{$event->slug}";

        $this->getJson($url)->assertJsonMissingPath('event.occurrences.0.virtual_link');
        $this->actingAs($this->user())->getJson($url)->assertJsonMissingPath('event.occurrences.0.virtual_link');
        $this->actingAs($this->subscriber())->getJson($url)
            ->assertJsonPath('event.occurrences.0.virtual_link', 'https://zoom.test/game');
    }

    private function user(): User
    {
        return User::factory()->create();
    }

    private function subscriber(array $attributes = []): User
    {
        $user = $this->user();
        Subscription::create($attributes + [
            'user_id' => $user->id,
            'subscription_plan_id' => SubscriptionPlan::current()->id,
            'status' => 'active',
            'started_at' => now(),
        ]);

        return $user->load('subscription');
    }

    private function address(): array
    {
        return ['shipping_name' => 'A Person', 'address_line1' => '1 Road', 'city' => 'Leeds', 'postal_code' => 'LS1', 'country' => 'UK'];
    }

    private function book(User $user, string $date, string $time = '10:00 AM')
    {
        return $this->actingAs($user)->postJson('/api/subscription/coaching', ['date' => $date, 'time' => $time]);
    }

    private function stripeGet(User $user)
    {
        return $this->actingAs($user->fresh())->getJson('/api/subscription')->assertOk();
    }

    private function event(bool $included): array
    {
        $event = Event::create(['slug' => 'game', 'title' => 'Game', 'is_active' => true, 'included_in_subscription' => $included]);
        $occurrence = EventOccurrence::create([
            'event_id' => $event->id,
            'location_type' => 'virtual',
            'price_cents' => 5000,
            'stripe_price_id' => 'price_event',
            'starts_at' => now()->addMonth(),
        ]);

        return [$event, $occurrence];
    }
}

class FakeStripe implements ClientInterface
{
    public string $sessionStatus = 'open';

    public ?int $cancelAt = null;

    public ?string $portalReturnUrl = null;

    private array $metadata = [];

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = parse_url($absUrl, PHP_URL_PATH);

        if ($method === 'post' && $path === '/v1/checkout/sessions') {
            $this->metadata = $params['metadata'];
        }

        if ($method === 'post' && $path === '/v1/billing_portal/sessions') {
            $this->portalReturnUrl = $params['return_url'] ?? null;

            return [json_encode([
                'id' => 'bps_1',
                'object' => 'billing_portal.session',
                'url' => 'https://stripe.test/portal',
                'return_url' => $this->portalReturnUrl,
            ]), 200, []];
        }

        $body = str_starts_with($path, '/v1/subscriptions/')
            ? [
                'id' => 'sub_1',
                'object' => 'subscription',
                'status' => 'active',
                'customer' => 'cus_1',
                'cancel_at_period_end' => false,
                'cancel_at' => $this->cancelAt,
                'metadata' => $this->metadata,
                'items' => ['object' => 'list', 'data' => [['current_period_end' => now()->addYear()->timestamp]]],
            ]
            : [
                'id' => 'cs_test_1',
                'object' => 'checkout.session',
                'url' => 'https://stripe.test/pay',
                'status' => $this->sessionStatus,
                'subscription' => $this->sessionStatus === 'complete' ? 'sub_1' : null,
                'amount_total' => 120000,
                'currency' => 'gbp',
                'metadata' => $this->metadata,
            ];

        return [json_encode($body), 200, []];
    }
}
