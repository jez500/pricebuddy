<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Actions\ViewAction;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\LogMessageResource\Pages\ListLogMessages;
use App\Filament\Resources\LogMessageResource\Pages\ViewLogMessage;
use App\Enums\LogLevels;
use App\Filament\Actions\RowActionMenu;
use App\Filament\Resources\LogMessageResource\Pages;
use App\Filament\Traits\HasTranslatedLabels;
use App\Providers\Filament\AdminPanelProvider;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Yoeriboven\LaravelLogDb\Models\LogMessage;

class LogMessageResource extends Resource
{
    use HasTranslatedLabels;

    protected static ?string $model = LogMessage::class;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-information-circle';

    protected static string | \UnitEnum | null $navigationGroup = 'System';

    protected static ?int $navigationSort = 120;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                //
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('level_name')
                    ->label(__('Level'))
                    ->sortable()
                    ->searchable()
                    ->badge()
                    ->color(fn ($state) => LogLevels::tryFrom($state)->getColor())
                    ->icon(fn ($state) => LogLevels::tryFrom($state)->getIcon()),
                TextColumn::make('message')
                    ->label(__('Message'))
                    ->sortable()
                    ->searchable(['message'])
                    ->limit(120)
                    ->wrap()
                    ->description(fn (LogMessage $record): ?HtmlString => self::contextUrl($record)
                        ? new HtmlString('<span title="'.e(self::contextUrl($record)).'">'.e(Str::limit(self::contextUrl($record), 60)).'</span>')
                        : null),
                TextColumn::make('logged_at')
                    ->label(__('Logged at'))
                    ->sortable()
                    ->dateTime()
                    ->color('gray')
                    ->visibleFrom('md'),
            ])
            ->paginated(AdminPanelProvider::DEFAULT_PAGINATION)
            ->filters([
                SelectFilter::make('level_name')
                    ->options(LogLevels::class)
                    ->label(__('Level'))
                    ->native(false),
            ])
            ->recordActions([
                RowActionMenu::make([
                    ViewAction::make(),
                    Action::make('open_url')
                        ->label(__('Open URL'))
                        ->icon('heroicon-o-arrow-top-right-on-square')
                        ->url(fn (LogMessage $record): ?string => self::contextUrl($record))
                        ->openUrlInNewTab()
                        ->hidden(fn (LogMessage $record): bool => self::contextUrl($record) === null),
                    DeleteAction::make(),
                ]),
            ])
            ->defaultSort('logged_at', 'desc')
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * The URL that the log entry is about, or null when it has none.
     */
    public static function contextUrl(LogMessage $record): ?string
    {
        $url = data_get($record->context, 'url');

        return is_string($url) && $url !== '' ? $url : null;
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLogMessages::route('/'),
            'view' => ViewLogMessage::route('/{record}'),
        ];
    }
}
