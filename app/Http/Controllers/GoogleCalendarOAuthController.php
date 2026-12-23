<?php

namespace App\Http\Controllers;

use App\Filament\Resources\IntegrationSettings\IntegrationSettingResource;
use App\Services\GoogleCalendarService;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class GoogleCalendarOAuthController extends Controller
{
    public function redirect(Request $request, GoogleCalendarService $google)
    {
        abort_unless($request->user()?->is_admin, 403);

        if (! $google->isConfigured()) {
            Notification::make()->title('Add the Google client ID and secret, then save.')->danger()->send();

            return redirect($this->settingsUrl());
        }

        $state = Str::random(40);
        $request->session()->put('google_calendar_oauth_state', $state);

        return redirect()->away($google->authorizeUrl($state));
    }

    public function callback(Request $request, GoogleCalendarService $google)
    {
        abort_unless($request->user()?->is_admin, 403);

        $expected = (string) $request->session()->pull('google_calendar_oauth_state', '');
        $state = (string) $request->query('state', '');
        if ($expected === '' || ! hash_equals($expected, $state)) {
            Notification::make()->title('Google Calendar connection was cancelled or expired. Try again.')->danger()->send();

            return redirect($this->settingsUrl());
        }

        if ($request->query('error')) {
            Notification::make()->title('Google Calendar was not connected.')->danger()->send();

            return redirect($this->settingsUrl());
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            Notification::make()->title('Google did not return an authorization code.')->danger()->send();

            return redirect($this->settingsUrl());
        }

        try {
            $google->exchangeCode($code);
            $synced = $google->syncUpcoming();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('Google Calendar connection failed.')->body($e->getMessage())->danger()->send();

            return redirect($this->settingsUrl());
        }

        $email = $google->connectedEmail();
        Notification::make()
            ->title('Google Calendar connected' . ($email ? " as {$email}" : '') . '.')
            ->body($synced > 0 ? "{$synced} upcoming appointment(s) were added to the calendar." : 'New bookings will appear on this calendar.')
            ->success()
            ->send();

        return redirect($this->settingsUrl());
    }

    private function settingsUrl(): string
    {
        return IntegrationSettingResource::getUrl('edit', ['record' => 1]);
    }
}
