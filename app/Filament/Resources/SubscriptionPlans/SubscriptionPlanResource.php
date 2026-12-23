<?php

namespace App\Filament\Resources\SubscriptionPlans;

use App\Filament\Resources\SubscriptionPlans\Pages\ManageSubscriptionPlans;
use App\Models\Program;
use App\Models\SubscriptionPlan;
use App\Services\StripeSubscriptionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Throwable;
use UnitEnum;

class SubscriptionPlanResource extends Resource
{
    protected static ?string $model = SubscriptionPlan::class;

    protected static ?string $navigationLabel = 'Plan & price';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Banknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Subscription';

    protected static ?int $navigationSort = 1;

    // There is one plan, created by the migration.
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(255),
            Textarea::make('description')->rows(3),
            TextInput::make('price_cents')
                ->label('Price (pence)')
                ->numeric()
                ->minValue(0)
                ->required()
                ->helperText('Example: 120000 = £1,200.00. After changing price or interval, click "Sync to Stripe".'),
            Select::make('billing_interval_months')
                ->label('Billing interval')
                ->options(Program::billingIntervalMonthLabels())
                ->required(),
            TextInput::make('coaching_sessions_per_year')
                ->label('Coaching sessions per year')
                ->numeric()
                ->minValue(0)
                ->maxValue(52)
                ->required(),
            Toggle::make('is_active')->label('Open for new subscribers'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->paginated(false)
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('price')
                    ->getStateUsing(fn (SubscriptionPlan $record): ?string => $record->priceLabel())
                    ->placeholder('Not set'),
                TextColumn::make('coaching_sessions_per_year')->label('Coaching / year'),
                IconColumn::make('stripe')
                    ->label('Synced to Stripe')
                    ->getStateUsing(fn (SubscriptionPlan $record): bool => filled($record->stripe_price_id))
                    ->boolean(),
                IconColumn::make('is_active')->label('Open')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('syncToStripe')
                    ->label('Sync to Stripe')
                    ->icon('heroicon-m-arrow-path')
                    ->requiresConfirmation()
                    ->action(function (SubscriptionPlan $record): void {
                        try {
                            app(StripeSubscriptionService::class)->syncPlan($record);
                            Notification::make()->title('Synced to Stripe')->success()->send();
                        } catch (Throwable $e) {
                            report($e);
                            Notification::make()->title('Sync failed')->body($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSubscriptionPlans::route('/')];
    }
}
