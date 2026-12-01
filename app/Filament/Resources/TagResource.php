<?php

namespace App\Filament\Resources;

use App\Filament\Actions\RowActionMenu;
use App\Filament\Resources\TagResource\Pages;
use App\Filament\Traits\HasTranslatedLabels;
use App\Models\Tag;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TagResource extends Resource
{
    use HasTranslatedLabels;

    public const string API_GROUP = 'Tag';

    protected static ?string $model = Tag::class;

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    public static function getWeightHelperText(): string
    {
        return __('Lower values appear first. This will affect the order of product grouping on the homepage.');
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make(__('Tag'))
                    ->description(__('Used for grouping products'))
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label(__('Name'))
                            ->required(),
                        Forms\Components\TextInput::make('weight')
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
                Tables\Columns\TextColumn::make('name')
                    ->wrap()
                    ->label(__('Name'))
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('products_count')
                    ->label(__('Products'))
                    ->numeric()
                    ->sortable()
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('weight')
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
            ->actions([
                RowActionMenu::make([
                    Tables\Actions\Action::make('products')
                        ->label(__('View products'))
                        ->icon('heroicon-o-shopping-cart')
                        ->url(fn (Tag $record): string => ProductResource::getUrl('index', ['tableFilters' => ['tags' => ['values' => [$record->id]]]])),
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make(),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(function (Builder $query) {
                $query->currentUser()->withCount(['products']);
            });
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
            'index' => Pages\ListTags::route('/'),
            'create' => Pages\CreateTag::route('/create'),
            'edit' => Pages\EditTag::route('/{record}/edit'),
        ];
    }
}
