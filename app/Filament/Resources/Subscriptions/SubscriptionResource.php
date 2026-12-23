<?php

namespace App\Filament\Resources\Subscriptions;

use App\Filament\Resources\Subscriptions\Pages\ManageSubscriptions;
use App\Models\Subscription;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class SubscriptionResource extends Resource
{
    protected static ?string $model = Subscription::class;

    protected static ?string $navigationLabel = 'Subscribers';

    protected static ?string $modelLabel = 'subscriber';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Users;

    protected static string|UnitEnum|null $navigationGroup = 'Subscription';

    protected static ?int $navigationSort = 2;

    // Subscriptions are created and ended through Stripe only.
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        // Hide people who opened checkout but never paid.
        return parent::getEloquentQuery()->whereNotNull('started_at')->with(['user', 'plan']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('started_at', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('Name')->searchable(),
                TextColumn::make('user.email')->label('Email')->searchable()->copyable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => in_array($state, Subscription::ACTIVE_STATUSES, true) ? 'success' : 'danger'),
                TextColumn::make('current_period_end')
                    ->label('Renews / ends')
                    ->date('M j, Y')
                    ->description(fn (Subscription $record): ?string => $record->cancel_at_period_end ? 'Cancelling' : null)
                    ->sortable(),
                TextColumn::make('coaching')
                    ->label('Coaching this year')
                    ->getStateUsing(fn (Subscription $record): string => $record->coachingSessionsUsed(now())
                        . ' / ' . ($record->plan?->coaching_sessions_per_year ?? 4)),
                TextColumn::make('address')
                    ->label('Postal address')
                    ->getStateUsing(fn (Subscription $record): string => $record->formattedAddress())
                    ->wrap()
                    ->copyable(),
                TextColumn::make('journal_sent_at')
                    ->label('Legacy Journal sent')
                    ->date('M j, Y')
                    ->placeholder('Not sent')
                    ->sortable(),
            ])
            ->filters([
                Filter::make('journal_to_send')
                    ->label('Legacy Journal still to send')
                    ->query(fn (Builder $query): Builder => $query->active()->whereNull('journal_sent_at')),
            ])
            ->recordActions([
                // Subscribers can only save their address once, so corrections are made here.
                Action::make('editAddress')
                    ->label('Edit address')
                    ->icon('heroicon-m-pencil-square')
                    ->color('gray')
                    ->fillForm(fn (Subscription $record): array => $record->attributesToArray())
                    ->schema([
                        TextInput::make('shipping_name')->label('Full name')->required()->maxLength(255),
                        TextInput::make('address_line1')->required()->maxLength(255),
                        TextInput::make('address_line2')->maxLength(255),
                        TextInput::make('city')->required()->maxLength(255),
                        TextInput::make('postal_code')->label('Postcode')->required()->maxLength(32),
                        TextInput::make('country')->required()->maxLength(255),
                        TextInput::make('shipping_phone')->label('Phone')->maxLength(50),
                    ])
                    ->action(fn (Subscription $record, array $data) => $record->update($data)),
                Action::make('markJournalSent')
                    ->label('Mark journal sent')
                    ->icon('heroicon-m-book-open')
                    ->requiresConfirmation()
                    ->visible(fn (Subscription $record): bool => $record->journal_sent_at === null)
                    ->action(fn (Subscription $record) => $record->update(['journal_sent_at' => now()])),
                Action::make('unmarkJournalSent')
                    ->label('Undo sent')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(fn (Subscription $record): bool => $record->journal_sent_at !== null)
                    ->action(fn (Subscription $record) => $record->update(['journal_sent_at' => null])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSubscriptions::route('/')];
    }
}
