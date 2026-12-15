<?php

namespace App\Filament\Resources;

use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\NotificationHistoryResource\Pages\ListNotifications;
use App\Filament\Resources\NotificationHistoryResource\Pages;
use App\Filament\Traits\HasTranslatedLabels;
use App\Models\Notification;
use App\Models\User;
use App\Notifications\AddUrlFailedNotification;
use App\Notifications\PriceAlertNotification;
use App\Notifications\ScrapeFailNotification;
use App\Notifications\StockAlertNotification;
use App\Providers\Filament\AdminPanelProvider;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class NotificationHistoryResource extends Resource
{
    use HasTranslatedLabels;

    protected static ?string $model = Notification::class;

    // Accessed via the user menu rather than the sidebar (see AdminPanelProvider).
    protected static bool $shouldRegisterNavigation = false;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-bell';

    protected static string | \UnitEnum | null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Notifications';

    protected static ?string $modelLabel = 'Notification';

    protected static ?string $pluralModelLabel = 'Notifications';

    protected static ?int $navigationSort = 115;

    /**
     * The PriceBuddy notification types shown in the history, with display meta.
     *
     * @return array<class-string, array{label: string, color: string, icon: string}>
     */
    public static function typeMeta(): array
    {
        return [
            PriceAlertNotification::class => ['label' => __('Price alert'), 'color' => 'success', 'icon' => 'heroicon-m-tag'],
            StockAlertNotification::class => ['label' => __('Back in stock'), 'color' => 'success', 'icon' => 'heroicon-m-check-circle'],
            ScrapeFailNotification::class => ['label' => __('Scrape error'), 'color' => 'warning', 'icon' => 'heroicon-m-exclamation-triangle'],
            AddUrlFailedNotification::class => ['label' => __('URL not added'), 'color' => 'warning', 'icon' => 'heroicon-m-link'],
        ];
    }

    /**
     * Only show the current user's PriceBuddy notifications.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', auth()->id())
            ->whereIn('type', array_keys(self::typeMeta()));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Split::make([
                    TextColumn::make('type')
                        ->label(__('Type'))
                        ->badge()
                        ->grow(false)
                        ->formatStateUsing(fn ($state) => self::typeMeta()[$state]['label'] ?? class_basename($state))
                        ->color(fn ($state) => self::typeMeta()[$state]['color'] ?? 'gray')
                        ->icon(fn ($state) => self::typeMeta()[$state]['icon'] ?? null),

                    Stack::make([
                        TextColumn::make('title')
                            ->weight(FontWeight::Bold)
                            ->getStateUsing(fn (Notification $record) => data_get($record->data, 'title'))
                            ->wrap(),
                        // HTML, like the notifications panel shows it: a price alert's
                        // breakdown is on its own line.
                        TextColumn::make('body')
                            ->color('gray')
                            ->getStateUsing(fn (Notification $record) => data_get($record->data, 'body'))
                            ->html()
                            ->wrap(),
                    ]),

                    TextColumn::make('created_at')
                        ->label(__('When'))
                        ->since()
                        ->dateTimeTooltip()
                        ->sortable()
                        ->grow(false),
                ])->from('md'),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('Type'))
                    ->options(collect(self::typeMeta())->map(fn ($meta) => $meta['label'])->all())
                    ->native(false),
                TernaryFilter::make('read_at')
                    ->label(__('Status'))
                    ->placeholder(__('All'))
                    ->trueLabel(__('Read'))
                    ->falseLabel(__('Unread'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('read_at'),
                        false: fn (Builder $query) => $query->whereNull('read_at'),
                        blank: fn (Builder $query) => $query,
                    ),
            ])
            ->paginated(AdminPanelProvider::DEFAULT_PAGINATION)
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('open')
                    ->label(__('Open'))
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->url(fn (Notification $record) => self::productUrl($record))
                    ->visible(fn (Notification $record) => filled(self::productUrl($record))),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No notifications yet'))
            ->emptyStateIcon('heroicon-o-bell-slash');
    }

    /**
     * Extract the internal "view product" link stored on the notification, if any.
     */
    protected static function productUrl(Notification $record): ?string
    {
        $actions = data_get($record->data, 'actions', []);

        return collect($actions)->firstWhere('name', 'view')['url'] ?? null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNotifications::route('/'),
        ];
    }
}
