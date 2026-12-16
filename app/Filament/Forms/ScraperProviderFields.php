<?php

namespace App\Filament\Forms;

use App\Enums\Icons;
use App\Models\ScraperProviderInstance;
use App\Services\Helpers\SecretSettingsHelper;
use App\Services\Scrapers\Providers\ScraperProvider;
use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use ReflectionFunction;

/**
 * The form that adds or edits a scraper provider instance: its name, the
 * settings of its type and the enabled toggle.
 *
 * Stored secrets are never sent to the form. A secret input shows whether a
 * value is stored, and a blank value keeps the stored one.
 */
class ScraperProviderFields
{
    /**
     * @return array<int, Component>
     */
    public static function make(ScraperProvider $type, ?ScraperProviderInstance $instance): array
    {
        $stored = self::storedSettings($instance);

        return [
            TextInput::make('name')
                ->label(__('Name'))
                ->required()
                ->maxLength(255)
                ->unique(ScraperProviderInstance::class, 'name', ignorable: $instance)
                ->default(fn (): ?string => ScraperProviderInstance::query()->where('type', $type->typeKey())->exists() ? null : $type->typeLabel())
                ->helperText(__('The name that stores show in their scraper settings.')),
            Group::make(self::prepareProviderFields($stored, $type->settingsFields(), $type->secretFields()))
                ->statePath('settings')
                ->columns(2),
            Toggle::make('enabled')
                ->label(__('Enabled'))
                ->default(true),
        ];
    }

    /**
     * The settings to save: each secret is encrypted, and a blank secret keeps the
     * stored value.
     *
     * @param  array<string, mixed>  $submitted
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    public static function prepareSecrets(ScraperProvider $type, array $submitted, array $stored): array
    {
        foreach ($type->secretFields() as $fieldName) {
            $storedValue = data_get($stored, $fieldName);
            $prepared = SecretSettingsHelper::prepareForSave(
                data_get($submitted, $fieldName),
                is_string($storedValue) ? $storedValue : null
            );

            if (filled($prepared)) {
                data_set($submitted, $fieldName, $prepared);
            }
        }

        return $submitted;
    }

    /**
     * The stored settings of $instance with each secret blanked, to fill the form.
     *
     * @return array<string, mixed>
     */
    public static function fillableSettings(ScraperProvider $type, ?ScraperProviderInstance $instance): array
    {
        $settings = self::storedSettings($instance);

        foreach ($type->secretFields() as $fieldName) {
            data_set($settings, $fieldName, null);
        }

        return $settings;
    }

    /**
     * Mask secret inputs, show whether a value is stored, and tell the user a blank
     * value keeps the stored one. A field's own helper text is kept before that hint. A required secret is
     * required only while nothing is stored for it, because the form is filled
     * with a blank value and a blank value keeps the stored one. Inputs inside
     * layout components, such as a Section, are prepared too.
     *
     * @param  array<string, mixed>  $stored
     * @param  array<int, mixed>  $fields
     * @param  array<int, string>  $secretFields
     * @return array<int, mixed>
     */
    protected static function prepareProviderFields(array $stored, array $fields, array $secretFields): array
    {
        foreach ($fields as $field) {
            if ($field instanceof TextInput && in_array($field->getName(), $secretFields, true)) {
                self::prepareSecretField($stored, $field);
            } elseif ($field instanceof Component) {
                // The raw schema, keyed by slot: getChildComponents() can need a container that the field does not have yet.
                /** @var array<string, mixed> $slots */
                $slots = (fn (): array => $this->childComponents)->call($field);

                foreach ($slots as $children) {
                    if (is_array($children)) {
                        self::prepareProviderFields($stored, $children, $secretFields);
                    }
                }
            }
        }

        return $fields;
    }

    /**
     * The field's own required condition and helper text can be closures that read the
     * form, so they are read raw here and evaluated only when Filament evaluates the field.
     *
     * @param  array<string, mixed>  $stored
     */
    protected static function prepareSecretField(array $stored, TextInput $field): void
    {
        $fieldName = $field->getName();
        $state = self::storedSecretState($stored, $fieldName);
        /** @var bool|Closure $ownRequired */
        $ownRequired = (fn (): bool|Closure => $this->isRequired)->call($field);
        $ownHelperText = self::ownHelperText($field);

        if ($ownRequired !== false) {
            $field->required(fn (TextInput $component): bool => (bool) $component->evaluate($ownRequired) && blank(
                data_get($stored, $fieldName)
            ));
        }

        // The stored value is never sent to the form, so a hint says whether one exists.
        // A hint that the provider set is kept.
        if ((fn (): string|Htmlable|Closure|null => $this->hint)->call($field) === null) {
            $field
                ->hint(match ($state) {
                    'stored' => __('Key stored'),
                    'undecryptable' => __('Stored key cannot be decrypted'),
                    default => __('No key stored'),
                })
                ->hintIcon(match ($state) {
                    'stored' => Icons::Success->value,
                    'undecryptable' => Icons::Warning->value,
                    default => null,
                })
                ->hintColor(match ($state) {
                    'stored' => 'success',
                    'undecryptable' => 'danger',
                    default => 'gray',
                });
        }

        $field->password()->revealable()->helperText(function (TextInput $component) use ($ownHelperText, $state): string|Htmlable|null {
            $text = $component->evaluate($ownHelperText);
            $stateHint = match ($state) {
                'stored' => __('Leave blank to keep the current key.'),
                'undecryptable' => __('Enter the key again.'),
                default => null,
            };

            return match (true) {
                $stateHint === null => $text,
                $text instanceof Htmlable => new HtmlString($text->toHtml().' '.e($stateHint)),
                filled($text) => $text.' '.$stateHint,
                default => $stateHint,
            };
        });
    }

    /**
     * The helper text that the provider gave the field. Filament keeps it only
     * inside the closure that helperText() builds, so read it from there.
     */
    protected static function ownHelperText(TextInput $field): string|Htmlable|Closure|null
    {
        /** @var Closure|null $helperTextSchema */
        $helperTextSchema = (fn (): ?Closure => $this->helperTextSchema)->call($field);

        if ($helperTextSchema === null) {
            return null;
        }

        /** @var string|Htmlable|Closure|null $text */
        $text = (new ReflectionFunction($helperTextSchema))->getClosureUsedVariables()['text'] ?? null;

        return $text;
    }

    /**
     * Whether a secret setting is stored: `stored`, `undecryptable` (stored, but the
     * app key cannot decrypt it) or `missing`.
     *
     * @param  array<string, mixed>  $stored
     */
    protected static function storedSecretState(array $stored, string $fieldName): string
    {
        $value = data_get($stored, $fieldName);

        return match (true) {
            ! is_string($value) || blank($value) => 'missing',
            SecretSettingsHelper::decrypt($value) === null => 'undecryptable',
            default => 'stored',
        };
    }

    /**
     * The raw stored settings of $instance, empty for a new instance.
     *
     * @return array<string, mixed>
     */
    protected static function storedSettings(?ScraperProviderInstance $instance): array
    {
        $settings = $instance?->settings;

        return is_array($settings) ? $settings : [];
    }
}
