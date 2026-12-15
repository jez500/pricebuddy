<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use App\Filament\Resources\ApiKeyResource\Pages\ListApiKeys;
use App\Filament\Resources\ApiKeyResource\Pages\CreateApiKey;
use App\Filament\Resources\ApiKeyResource\Pages\ApiKeyCreated;
use App\Enums\ApiAbility;
use App\Filament\Resources\ApiKeyResource\Pages;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Str;
use Rupadana\ApiService\ApiServicePlugin;
use Rupadana\ApiService\Resources\TokenResource;

class ApiKeyResource extends TokenResource
{
    protected static ?string $slug = 'api-keys';

    public static function getModelLabel(): string
    {
        return __('API key');
    }

    public static function getPluralModelLabel(): string
    {
        return __('API keys');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('General'))->schema([
                TextInput::make('name')
                    ->label(__('Name'))
                    ->helperText(__('A label to help you recognise this key later.'))
                    ->required()
                    ->maxLength(255),
                Radio::make('permission_mode')
                    ->label(__('Permissions'))
                    ->options([
                        'all' => __('All — full access'),
                        'custom' => __('Custom — choose specific permissions'),
                    ])
                    ->descriptions([
                        'all' => __('Full access to every current and future endpoint.'),
                        'custom' => __('Grant only the permissions you select below.'),
                    ])
                    ->default('all')
                    ->required()
                    ->live(),
            ]),
            Section::make(__('Permissions'))
                ->visible(fn (Get $get): bool => $get('permission_mode') === 'custom')
                ->schema(static::getPermissionSchema()),
        ]);
    }

    /**
     * @return array<int, \Filament\Schemas\Components\Section>
     */
    public static function getPermissionSchema(): array
    {
        $sections = [];

        foreach (ApiServicePlugin::getAbilities(Filament::getCurrentOrDefaultPanel()) as $resource => $handlers) {
            $options = [];
            foreach ($handlers as $abilities) {
                foreach ($abilities as $ability) {
                    $options[$ability] = $ability;
                }
            }

            if ($options === []) {
                continue;
            }

            $withoutSuffix = Str::of($resource)->beforeLast('Resource');
            $className = $withoutSuffix->explode('\\')->last();
            $key = Str::of($className)->kebab()->value();

            $sections[] = Section::make(Str::of($key)->headline()->value())
                ->schema([
                    CheckboxList::make('abilities.'.$key)
                        ->hiddenLabel()
                        ->options($options)
                        ->bulkToggleable(),
                ])
                ->collapsible();
        }

        $customOptions = [];
        foreach (ApiAbility::cases() as $case) {
            $customOptions[$case->value] = $case->label();
        }

        $sections[] = Section::make(__('Custom endpoints'))
            ->schema([
                CheckboxList::make('abilities.custom')
                    ->hiddenLabel()
                    ->options($customOptions)
                    ->bulkToggleable(),
            ])
            ->collapsible();

        return $sections;
    }

    /**
     * Every ability a custom key may be granted: the generated resource abilities plus
     * the custom-route abilities. Used to reject smuggled/unknown ability strings.
     *
     * @return array<int, string>
     */
    public static function knownAbilities(): array
    {
        $abilities = [];

        foreach (ApiServicePlugin::getAbilities(Filament::getCurrentOrDefaultPanel()) as $handlers) {
            foreach ($handlers as $list) {
                foreach ($list as $ability) {
                    $abilities[] = $ability;
                }
            }
        }

        foreach (ApiAbility::cases() as $case) {
            $abilities[] = $case->value;
        }

        return array_values(array_unique($abilities));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApiKeys::route('/'),
            'create' => CreateApiKey::route('/create'),
            'created' => ApiKeyCreated::route('/created'),
        ];
    }
}
