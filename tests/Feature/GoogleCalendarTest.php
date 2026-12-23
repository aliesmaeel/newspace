<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\IntegrationSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Needs MySQL (an existing migration uses SHOW INDEX) and a throwaway database:
 * DB_CONNECTION=mysql DB_DATABASE=bussinessfamily_test php artisan test
 */
class GoogleCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'mysql' || ! str_ends_with((string) getenv('DB_DATABASE'), '_test')) {
            $this->markTestSkipped('Set DB_CONNECTION=mysql and a DB_DATABASE ending in _test.');
        }

        parent::setUp();

        Mail::fake();
        config(['mail.admin_address' => 'owner@example.com']);
        $this->travelTo('2027-03-01 08:00:00');
    }

    public function test_confirmed_booking_is_added_to_the_connected_calendar(): void
    {
        $this->connectCalendar();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/freeBusy' => Http::response(['calendars' => ['primary' => ['busy' => []]]]),
            'https://www.googleapis.com/calendar/v3/calendars/*' => Http::response(['id' => 'evt_99']),
        ]);

        $this->postJson('/api/bookings', $this->bookingPayload())->assertCreated();

        $this->assertSame('evt_99', Appointment::query()->first()->google_calendar_event_id);
        Http::assertSent(fn ($request): bool => $request->method() === 'POST'
            && str_contains($request->url(), '/calendars/primary/events')
            && $request['summary'] !== '');
    }

    public function test_rejected_booking_is_removed_from_the_calendar(): void
    {
        $this->connectCalendar();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/freeBusy' => Http::response(['calendars' => ['primary' => ['busy' => []]]]),
            'https://www.googleapis.com/calendar/v3/calendars/*' => Http::sequence()
                ->push(['id' => 'evt_99'])
                ->push([], 204),
        ]);

        $this->postJson('/api/bookings', $this->bookingPayload())->assertCreated();
        Appointment::query()->first()->update(['status' => 'rejected']);

        Http::assertSent(fn ($request): bool => $request->method() === 'DELETE'
            && str_contains($request->url(), '/events/evt_99'));
        $this->assertNull(Appointment::query()->first()->google_calendar_event_id);
    }

    public function test_google_busy_time_cannot_be_booked(): void
    {
        $this->connectCalendar();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/freeBusy' => Http::response([
                'calendars' => [
                    'primary' => [
                        'busy' => [
                            ['start' => '2027-03-02T10:00:00Z', 'end' => '2027-03-02T10:30:00Z'],
                        ],
                    ],
                ],
            ]),
        ]);

        $availability = $this->getJson('/api/bookings/availability?date=2027-03-02')->assertOk()->json();
        $this->assertContains('10:00 AM', $availability['booked']);
        $this->assertNotContains('10:00 AM', $availability['available']);

        $this->postJson('/api/bookings', $this->bookingPayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('time');
        $this->assertSame(0, Appointment::query()->count());
    }

    public function test_booking_still_works_when_google_calendar_is_not_connected(): void
    {
        IntegrationSetting::query()->forceCreate(['id' => 1]);
        Http::fake();

        $this->postJson('/api/bookings', $this->bookingPayload())->assertCreated();
        Http::assertNothingSent();
    }

    public function test_admin_can_finish_google_oauth(): void
    {
        IntegrationSetting::query()->forceCreate([
            'id' => 1,
            'google_client_id' => 'client-id',
            'google_client_secret' => 'client-secret',
            'google_calendar_id' => 'primary',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access',
                'refresh_token' => 'refresh',
                'expires_in' => 3600,
            ]),
            'https://www.googleapis.com/oauth2/v2/userinfo' => Http::response(['email' => 'owner@gmail.com']),
            'https://www.googleapis.com/calendar/v3/calendars/*' => Http::response(['id' => 'evt_1']),
        ]);

        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->withSession(['google_calendar_oauth_state' => 'state-1'])
            ->get('/google/calendar/callback?code=abc&state=state-1')
            ->assertRedirect();

        $settings = IntegrationSetting::query()->first();
        $this->assertSame('refresh', $settings->google_refresh_token);
        $this->assertSame('owner@gmail.com', $settings->google_account_email);
    }

    private function connectCalendar(): void
    {
        IntegrationSetting::query()->forceCreate([
            'id' => 1,
            'google_client_id' => 'client-id',
            'google_client_secret' => 'client-secret',
            'google_calendar_id' => 'primary',
            'google_access_token' => 'access',
            'google_refresh_token' => 'refresh',
            'google_token_expires_at' => now()->addHour(),
            'google_account_email' => 'owner@gmail.com',
            'zoom_meeting_url' => 'https://zoom.test/shared',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function bookingPayload(): array
    {
        return [
            'first_name' => 'Sam',
            'last_name' => 'Lee',
            'email' => 'sam@example.com',
            'phone' => '07000000000',
            'date' => '2027-03-02',
            'time' => '10:00 AM',
        ];
    }
}
