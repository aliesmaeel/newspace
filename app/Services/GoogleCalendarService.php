<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\IntegrationSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class GoogleCalendarService
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const API = 'https://www.googleapis.com/calendar/v3';

    private const SCOPES = [
        'https://www.googleapis.com/auth/calendar.events',
        'https://www.googleapis.com/auth/calendar.freebusy',
        'https://www.googleapis.com/auth/userinfo.email',
    ];

    public function __construct(private IntegrationSettingsService $settings) {}

    public function isConfigured(): bool
    {
        return $this->clientId() !== '' && $this->clientSecret() !== '';
    }

    public function isConnected(): bool
    {
        return $this->isConfigured() && filled($this->settings()->google_refresh_token);
    }

    public function connectedEmail(): ?string
    {
        $email = trim((string) ($this->settings()->google_account_email ?? ''));

        return $email !== '' ? $email : null;
    }

    public function redirectUri(): string
    {
        return rtrim((string) config('app.url'), '/') . '/google/calendar/callback';
    }

    public function authorizeUrl(string $state): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    public function exchangeCode(string $code): void
    {
        $response = Http::asForm()->timeout(15)->post(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
        ]);

        if (! $response->ok()) {
            throw new RuntimeException('Google token exchange failed: ' . $response->body());
        }

        $payload = $response->json();
        $refresh = (string) ($payload['refresh_token'] ?? $this->settings()->google_refresh_token ?? '');
        if ($refresh === '') {
            throw new RuntimeException('Google did not return a refresh token. Disconnect the app in your Google account and connect again.');
        }

        $this->storeTokens(
            (string) ($payload['access_token'] ?? ''),
            $refresh,
            (int) ($payload['expires_in'] ?? 3600),
        );

        $email = $this->fetchAccountEmail();
        $this->settings()->forceFill(['google_account_email' => $email])->save();
    }

    public function disconnect(): void
    {
        $this->settings()->forceFill([
            'google_account_email' => null,
            'google_access_token' => null,
            'google_refresh_token' => null,
            'google_token_expires_at' => null,
        ])->save();

        Cache::forget($this->busyCacheKey());
    }

    public function sync(Appointment $appointment): void
    {
        if (! $this->isConnected()) {
            return;
        }

        if (! $this->shouldAppear($appointment)) {
            $this->removeAppointment($appointment);

            return;
        }

        try {
            $eventId = $appointment->google_calendar_event_id;
            $payload = $this->eventPayload($appointment);

            if ($eventId) {
                $response = $this->request('patch', $this->eventUrl($eventId), $payload);
                if ($response->status() === 404 || $response->status() === 410) {
                    $eventId = null;
                } elseif (! $response->successful()) {
                    throw new RuntimeException('Google Calendar update failed: ' . $response->body());
                }
            }

            if (! $eventId) {
                $response = $this->request('post', $this->eventsUrl(), $payload);
                if (! $response->successful()) {
                    throw new RuntimeException('Google Calendar create failed: ' . $response->body());
                }
                $eventId = (string) $response->json('id');
            }

            if ($eventId !== '' && $appointment->google_calendar_event_id !== $eventId) {
                $appointment->forceFill(['google_calendar_event_id' => $eventId])->saveQuietly();
            }

            Cache::forget($this->busyCacheKey());
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function remove(?string $eventId): void
    {
        if (! $this->isConnected() || ! $eventId) {
            return;
        }

        try {
            $response = $this->request('delete', $this->eventUrl($eventId));
            if (! $response->successful() && ! in_array($response->status(), [404, 410], true)) {
                throw new RuntimeException('Google Calendar delete failed: ' . $response->body());
            }
            Cache::forget($this->busyCacheKey());
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function removeAppointment(Appointment $appointment): void
    {
        $eventId = $appointment->google_calendar_event_id;
        $this->remove($eventId);

        if ($appointment->exists && $eventId) {
            $appointment->forceFill(['google_calendar_event_id' => null])->saveQuietly();
        }
    }

    public function syncUpcoming(): int
    {
        if (! $this->isConnected()) {
            return 0;
        }

        $count = 0;
        Appointment::query()
            ->whereIn('status', [Appointment::STATUS_APPROVED, Appointment::STATUS_PASSED])
            ->where('appointment_at', '>=', now()->subDay())
            ->orderBy('appointment_at')
            ->each(function (Appointment $appointment) use (&$count): void {
                $this->sync($appointment);
                $count++;
            });

        return $count;
    }

    public function overlaps(Carbon $start, int $minutes): bool
    {
        $end = $start->copy()->addMinutes($minutes);

        foreach ($this->busyPeriods($start->copy()->startOfDay(), $start->copy()->endOfDay()) as $period) {
            if ($start->lt($period['end']) && $end->gt($period['start'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function busyLabels(string $dateYmd, int $minutes, array $labels): array
    {
        if (! $this->isConnected()) {
            return [];
        }

        return array_values(array_filter($labels, function (string $label) use ($dateYmd, $minutes): bool {
            $start = Carbon::createFromFormat('Y-m-d g:i A', "{$dateYmd} {$label}")->startOfMinute();

            return $this->overlaps($start, $minutes);
        }));
    }

    /**
     * @return list<array{start: Carbon, end: Carbon}>
     */
    private function busyPeriods(Carbon $from, Carbon $to): array
    {
        if (! $this->isConnected()) {
            return [];
        }

        $cached = Cache::get($this->busyCacheKey(), []);
        $key = $from->toDateString();
        if (isset($cached[$key])) {
            return array_map(fn (array $period): array => [
                'start' => Carbon::parse($period['start']),
                'end' => Carbon::parse($period['end']),
            ], $cached[$key]);
        }

        try {
            $response = $this->request('post', self::API . '/freeBusy', [
                'timeMin' => $from->copy()->utc()->toRfc3339String(),
                'timeMax' => $to->copy()->utc()->toRfc3339String(),
                'items' => [['id' => $this->calendarId()]],
            ]);

            if (! $response->successful()) {
                throw new RuntimeException('Google Calendar free/busy failed: ' . $response->body());
            }

            $calendarId = $this->calendarId();
            $busy = $response->json("calendars.{$calendarId}.busy")
                ?? $response->json('calendars.primary.busy')
                ?? [];

            $periods = [];
            foreach ($busy as $period) {
                $periods[] = [
                    'start' => Carbon::parse($period['start']),
                    'end' => Carbon::parse($period['end']),
                ];
            }

            $cached[$key] = array_map(fn (array $period): array => [
                'start' => $period['start']->toIso8601String(),
                'end' => $period['end']->toIso8601String(),
            ], $periods);
            Cache::put($this->busyCacheKey(), $cached, now()->addSeconds(60));

            return $periods;
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    private function shouldAppear(Appointment $appointment): bool
    {
        return in_array($appointment->status, [Appointment::STATUS_APPROVED, Appointment::STATUS_PASSED], true)
            && $appointment->appointment_at !== null;
    }

    /**
     * @return array<string, mixed>
     */
    private function eventPayload(Appointment $appointment): array
    {
        $tz = (string) config('app.timezone');
        $start = $appointment->appointment_at->copy()->timezone($tz);
        $minutes = $appointment->subscription_id ? 60 : 30;
        $end = $start->copy()->addMinutes($minutes);
        $name = trim("{$appointment->first_name} {$appointment->last_name}");
        $program = trim((string) $appointment->program_plan_name);
        $zoom = $this->settingsServiceZoom();
        $meet = trim((string) ($appointment->google_meet_link ?: $zoom));

        $details = [
            "Customer: {$name}",
            "Email: {$appointment->email}",
            "Phone: {$appointment->phone}",
        ];
        if ($program !== '') {
            $details[] = "Session: {$program}";
        }
        if ($appointment->message) {
            $details[] = "Message: {$appointment->message}";
        }
        if ($meet !== '') {
            $details[] = "Meeting: {$meet}";
        }
        $details[] = 'Booked on the website.';

        return [
            'summary' => config('brand.name') . ' — ' . $name . ($program !== '' ? " ({$program})" : ''),
            'description' => implode("\n", $details),
            'location' => $meet !== '' ? $meet : 'Online',
            'start' => ['dateTime' => $start->toRfc3339String(), 'timeZone' => $tz],
            'end' => ['dateTime' => $end->toRfc3339String(), 'timeZone' => $tz],
        ];
    }

    private function settingsServiceZoom(): string
    {
        return $this->settings->zoomMeetingUrl();
    }

    private function fetchAccountEmail(): ?string
    {
        try {
            $response = Http::withToken($this->accessToken())->timeout(10)
                ->get('https://www.googleapis.com/oauth2/v2/userinfo');

            return $response->ok() ? ($response->json('email') ?: null) : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    private function accessToken(): string
    {
        $settings = $this->settings();
        $expires = $settings->google_token_expires_at;

        if (! $settings->google_access_token || ! $expires || $expires->lte(now()->addSeconds(30))) {
            $this->refreshAccessToken();
            $settings = $this->settings()->fresh();
        }

        $token = (string) ($settings->google_access_token ?? '');
        if ($token === '') {
            throw new RuntimeException('Google Calendar is not connected.');
        }

        return $token;
    }

    private function refreshAccessToken(): void
    {
        $refresh = (string) ($this->settings()->google_refresh_token ?? '');
        if ($refresh === '') {
            throw new RuntimeException('Google Calendar is not connected.');
        }

        $response = Http::asForm()->timeout(15)->post(self::TOKEN_URL, [
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
            'refresh_token' => $refresh,
            'grant_type' => 'refresh_token',
        ]);

        if (! $response->ok()) {
            throw new RuntimeException('Google token refresh failed: ' . $response->body());
        }

        $this->storeTokens(
            (string) $response->json('access_token'),
            $refresh,
            (int) ($response->json('expires_in') ?? 3600),
        );
    }

    private function storeTokens(string $access, string $refresh, int $expiresIn): void
    {
        $this->settings()->forceFill([
            'google_access_token' => $access,
            'google_refresh_token' => $refresh,
            'google_token_expires_at' => now()->addSeconds(max(60, $expiresIn)),
        ])->save();
    }

    private function request(string $method, string $url, array $payload = [])
    {
        $pending = Http::withToken($this->accessToken())->acceptJson()->timeout(15);

        return $payload === []
            ? $pending->{$method}($url)
            : $pending->{$method}($url, $payload);
    }

    private function eventsUrl(): string
    {
        return self::API . '/calendars/' . rawurlencode($this->calendarId()) . '/events';
    }

    private function eventUrl(string $eventId): string
    {
        return $this->eventsUrl() . '/' . rawurlencode($eventId);
    }

    private function calendarId(): string
    {
        $id = trim((string) ($this->settings()->google_calendar_id ?: config('services.google.calendar_id', 'primary')));

        return $id !== '' ? $id : 'primary';
    }

    private function clientId(): string
    {
        return trim((string) ($this->settings()->google_client_id ?: config('services.google.client_id', '')));
    }

    private function clientSecret(): string
    {
        return trim((string) ($this->settings()->google_client_secret ?: config('services.google.client_secret', '')));
    }

    private function settings(): IntegrationSetting
    {
        return $this->settings->get();
    }

    private function busyCacheKey(): string
    {
        return 'google-calendar-busy';
    }
}
