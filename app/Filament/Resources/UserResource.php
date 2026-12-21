<?php

namespace App\Filament\Resources;

use App\Enums\Icons;
use App\Enums\NotificationMethods;
use App\Enums\Role;
use App\Filament\Actions\RowActionMenu;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\Traits\FormHelperTrait;
use App\Filament\Traits\HasTranslatedLabels;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use App\Rules\PublicHttpUrl;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\HtmlString;

class UserResource extends Resource
{
    use FormHelperTrait, HasTranslatedLabels;

    protected static ?string $model = User::class;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 110;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    /**
     * Allow any authenticated user to reach the resource's routes so a non-admin
     * can edit their OWN record via the "Account settings" link. Per-page checks
     * govern actual access: the list page requires viewAny (admin), create requires
     * create (admin), and edit requires update (admin or self).
     */
    public static function canAccess(): bool
    {
        return (bool) auth()->user();
    }

    /**
     * Hide the Users nav item from non-admins (canAccess is intentionally broad above).
     */
    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    /**
     * Restrict global search of users to admins (defense-in-depth, since
     * canAccess() is intentionally broad to permit self-edit).
     */
    public static function canGloballySearch(): bool
    {
        return static::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Account'))
                    ->description(__('Manage account details.'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Name'))
                            ->required(),
                        TextInput::make('email')
                            ->label(__('Email'))
                            ->email()
                            ->unique(ignoreRecord: true)
                            ->required(),
                        TextInput::make('password')
                            ->label(__('Password'))
                            ->password()
                            ->dehydrateStateUsing(fn ($state) => Hash::make($state))
                            ->dehydrated(fn ($state) => filled($state))
                            ->required(fn (string $context): bool => $context === 'create'),
                        Select::make('role')
                            ->label(__('Role'))
                            ->options(Role::class)
                            ->default(Role::User)
                            ->required()
                            ->visible(fn (): bool => auth()->user()?->isAdmin() ?? false),
                    ]),
                self::makeFormHeading('Notification Settings'),
                self::getEmailSettings(),
                self::getPushoverSettings(),
                self::getGotifySettings(),
                self::getAppriseSettings(),
                self::getTelegramSettings(),
                self::getDiscordSettings(),
                self::getNtfySettings(),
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
                TextColumn::make('email')
                    ->label(__('Email'))
                    ->searchable()
                    ->sortable()
                    ->visibleFrom('md'),
                TextColumn::make('role')
                    ->label(__('Role'))
                    ->badge()
                    ->color(fn (Role $state): string => $state === Role::Admin ? 'primary' : 'gray')
                    ->sortable(),
            ])
            ->paginated(AdminPanelProvider::DEFAULT_PAGINATION)
            ->filters([
                //
            ])
            ->recordActions([
                RowActionMenu::make([
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    // Apply UserPolicy::delete() to each account, as the row delete does.
                    DeleteBulkAction::make()->authorizeIndividualRecords('delete'),
                ]),
            ]);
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
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }

    protected static function getEmailSettings(): Section
    {
        return self::makeSettingsSection(
            'Email',
            'settings.notifications',
            NotificationMethods::Mail->value
        );
    }

    protected static function getPushoverSettings(): Section
    {
        return self::makeSettingsSection(
            'Pushover',
            'settings.notifications',
            NotificationMethods::Pushover->value,
            [
                TextInput::make('user_key')
                    ->label(__('User Key'))
                    ->required(),
            ]
        );
    }

    protected static function getGotifySettings(): Section
    {
        return self::makeSettingsSection(
            'Gotify',
            'settings.notifications',
            NotificationMethods::Gotify->value,
        );
    }

    protected static function getAppriseSettings(): Section
    {
        return self::makeSettingsSection(
            'Apprise',
            'settings.notifications',
            NotificationMethods::Apprise->value,
            [
                TextInput::make('tags')
                    ->label(__('Override tags'))
                    ->placeholder('tag1,tag2')
                    ->hintIcon(Icons::Help->value, __('The default is "all". Leave blank for all tags. Separate multiple tags with a comma.')),
                TextInput::make('token')
                    ->label(__('Override Config token'))
                    ->hintIcon(Icons::Help->value, __('Leave blank for the default from settings.')),
            ]
        );
    }

    protected static function getTelegramSettings(): Section
    {
        return self::makeSettingsSection(
            'Telegram',
            'settings.notifications',
            NotificationMethods::Telegram->value,
            [
                TextInput::make('chat_id')
                    ->label(__('Chat ID'))
                    ->required()
                    ->hint(new HtmlString('<a href="https://t.me/userinfobot" target="_blank">'.e(__('Find your chat ID')).'</a>'))
                    ->hintIcon(Icons::Help->value, __('Your personal Telegram chat ID. Message @userinfobot to find it, and remember to start a chat with the bot first.')),
            ]
        );
    }

    protected static function getDiscordSettings(): Section
    {
        return self::makeSettingsSection(
            'Discord',
            'settings.notifications',
            NotificationMethods::Discord->value,
            [
                TextInput::make('webhook_url')
                    ->label(__('Webhook URL'))
                    ->url()
                    // Any user can set this, so it must not point the server at an internal host.
                    // SCRAPER_ALLOW_PRIVATE_HOSTS does not change this.
                    ->rule(new PublicHttpUrl(allowPrivateHosts: false))
                    ->placeholder('https://discord.com/api/webhooks/...')
                    ->hintIcon(Icons::Help->value, __('Your own Discord channel webhook. Leave blank to use the default from settings.')),
            ]
        );
    }

    protected static function getNtfySettings(): Section
    {
        return self::makeSettingsSection(
            'ntfy',
            'settings.notifications',
            NotificationMethods::Ntfy->value,
            [
                TextInput::make('topic')
                    ->label(__('Topic'))
                    ->required()
                    ->placeholder('pricebuddy-yourname')
                    ->hintIcon(Icons::Help->value, __('A unique topic name you subscribe to in the ntfy app. Anyone who knows the topic can read it, so pick something hard to guess.')),
            ]
        );
    }
}
