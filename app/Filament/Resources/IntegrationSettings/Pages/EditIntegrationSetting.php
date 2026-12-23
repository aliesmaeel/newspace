<?php

namespace App\Filament\Resources\IntegrationSettings\Pages;

use App\Filament\Resources\IntegrationSettings\IntegrationSettingResource;
use App\Services\GoogleCalendarService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditIntegrationSetting extends EditRecord
{
    protected static string $resource = IntegrationSettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('connectGoogleCalendar')
                ->label('Connect Google Calendar')
                ->icon('heroicon-m-calendar')
                ->url(fn (): string => route('google.calendar.redirect'))
                ->visible(fn (): bool => app(GoogleCalendarService::class)->isConfigured()
                    && ! app(GoogleCalendarService::class)->isConnected()),
            Action::make('syncGoogleCalendar')
                ->label('Sync upcoming appointments')
                ->icon('heroicon-m-arrow-path')
                ->visible(fn (): bool => app(GoogleCalendarService::class)->isConnected())
                ->action(function (): void {
                    $count = app(GoogleCalendarService::class)->syncUpcoming();
                    Notification::make()->title("Synced {$count} appointment(s) to Google Calendar.")->success()->send();
                }),
            Action::make('disconnectGoogleCalendar')
                ->label('Disconnect Google Calendar')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (): bool => app(GoogleCalendarService::class)->isConnected())
                ->action(function (): void {
                    app(GoogleCalendarService::class)->disconnect();
                    Notification::make()->title('Google Calendar disconnected.')->success()->send();
                }),
        ];
    }
}
