<?php

namespace App\Filament\Resources\Briefings;

use App\Filament\Resources\Briefings\Pages\ManageBriefings;
use App\Mail\BriefingPublishedMail;
use App\Models\Briefing;
use App\Models\Subscription;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Mail;
use Throwable;
use UnitEnum;

class BriefingResource extends Resource
{
    protected static ?string $model = Briefing::class;

    protected static ?string $navigationLabel = 'Monthly briefing';

    protected static ?string $modelLabel = 'briefing';

    protected static ?string $pluralModelLabel = 'briefing';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::Newspaper;

    protected static string|UnitEnum|null $navigationGroup = 'Subscription';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return parent::canCreate() && Briefing::query()->doesntExist();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required()->maxLength(255),
            DatePicker::make('briefing_month')
                ->label('Month')
                ->default(now()->startOfMonth())
                ->required(),
            TextInput::make('link_url')
                ->label('Link')
                ->url()
                ->maxLength(2048)
                ->helperText('There is one briefing. Change the link whenever you have a new one. Subscribers always see this latest version.')
                ->columnSpanFull(),
            RichEditor::make('body')
                ->label('Text (optional)')
                ->toolbarButtons([
                    ['bold', 'italic', 'underline', 'link'],
                    ['h2', 'h3', 'bulletList', 'orderedList'],
                    ['undo', 'redo'],
                ])
                ->columnSpanFull(),
            Toggle::make('is_published')
                ->label('Published')
                ->default(true)
                ->helperText('Only subscribers can see published briefings.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('briefing_month', 'desc')
            ->columns([
                TextColumn::make('briefing_month')->label('Month')->date('F Y')->sortable(),
                TextColumn::make('title')->searchable(),
                IconColumn::make('is_published')->label('Published')->boolean(),
                TextColumn::make('emailed_at')->label('Emailed')->dateTime('M j, Y g:i A')->placeholder('Not yet'),
            ])
            ->recordActions([
                Action::make('emailSubscribers')
                    ->label('Email subscribers')
                    ->icon('heroicon-m-envelope')
                    ->requiresConfirmation()
                    ->modalDescription('Sends every active subscriber the current briefing link. You can send it again after you update the briefing.')
                    ->visible(fn (Briefing $record): bool => $record->is_published && $record->emailed_at === null)
                    ->action(function (Briefing $record): void {
                        $emails = Subscription::query()->active()->with('user')->get()->pluck('user.email')->filter();

                        if ($emails->isEmpty()) {
                            Notification::make()->title('There are no active subscribers yet.')->warning()->send();

                            return;
                        }

                        $record->update(['emailed_at' => now()]);

                        // Sent after the page responds, so no queue worker is needed.
                        dispatch(function () use ($record, $emails): void {
                            set_time_limit(0);
                            foreach ($emails as $email) {
                                try {
                                    Mail::to($email)->send(new BriefingPublishedMail($record));
                                } catch (Throwable $e) {
                                    report($e);
                                }
                            }
                        })->afterResponse();

                        Notification::make()->title("Emailing {$emails->count()} subscriber(s).")->success()->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBriefings::route('/')];
    }
}
