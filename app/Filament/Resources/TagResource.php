<?php

namespace App\Filament\Resources;

use App\Filament\Actions\RowActionMenu;
use App\Filament\Resources\TagResource\Pages\CreateTag;
use App\Filament\Resources\TagResource\Pages\EditTag;
use App\Filament\Resources\TagResource\Pages\ListTags;
use App\Filament\Traits\HasTranslatedLabels;
use App\Models\Tag;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TagResource extends Resource
{
    use HasTranslatedLabels;

    public const string API_GROUP = 'Tag';

    protected static ?string $model = Tag::class;

    protected static ?int $navigationSort = 10;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    public static function getWeightHelperText(): string
    {
        return __('Lower values appear first. This will affect the order of product grouping on the homepage.');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Tag'))
                    ->description(__('Used for grouping products'))
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Name'))
                            ->required(),
                        TextInput::make('weight')
                            ->label(__('Sort order'))
                            ->numeric()
                            ->default(0)
                            ->helperText(self::getWeightHelperText()),
                    ]),

            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->wrap()
                    ->label(__('Name'))
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('products_count')
                    ->label(__('Products'))
                    ->numeric()
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('weight')
                    ->label(__('Sort order'))
                    ->color('gray')
                    ->numeric()
                    ->sortable()
                    ->alignEnd()
                    ->visibleFrom('sm'),
            ])
            ->defaultSort('weight')
            ->filters([
                //
            ])
            ->recordActions([
                RowActionMenu::make([
                    Action::make('products')
                        ->label(__('View products'))
                        ->icon('heroicon-o-shopping-cart')
                        ->url(fn (Tag $record): string => ProductResource::getUrl('index', ['filters' => ['tags' => ['values' => [$record->id]]]])),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(function (Builder $query): void {
                $query->currentUser()->withCount(['products']);
            });
    }

    /**
     * A user sees and edits only their own tags. The edit page resolves its record
     * through this query, so another user's tag ID returns a 404.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->currentUser();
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
            'index' => ListTags::route('/'),
            'create' => CreateTag::route('/create'),
            'edit' => EditTag::route('/{record}/edit'),
        ];
    }
}
