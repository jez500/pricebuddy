<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ApiKeyResource;
use App\Filament\Resources\ApiKeyResource\Pages\ApiKeyCreated;
use App\Filament\Resources\ApiKeyResource\Pages\CreateApiKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ApiKeyResourceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        User::query()->delete();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_create_form_has_no_user_field(): void
    {
        Livewire::test(CreateApiKey::class)
            ->assertFormFieldExists('name')
            ->assertFormFieldExists('permission_mode')
            ->assertFormFieldDoesNotExist('tokenable_id');
    }

    public function test_all_mode_creates_a_wildcard_token_for_current_user(): void
    {
        Livewire::test(CreateApiKey::class)
            ->fillForm(['name' => 'CI key', 'permission_mode' => 'all'])
            ->call('create')
            ->assertHasNoFormErrors();

        $token = $this->user->tokens()->first();
        $this->assertNotNull($token);
        $this->assertSame((int) $this->user->id, (int) $token->tokenable_id);
        $this->assertSame(['*'], $token->abilities);
    }

    public function test_custom_mode_creates_a_token_with_the_selected_abilities(): void
    {
        Livewire::test(CreateApiKey::class)
            ->fillForm([
                'name' => 'Scoped key',
                'permission_mode' => 'custom',
                'abilities' => ['custom' => ['meta-extraction:extract']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(['meta-extraction:extract'], $this->user->tokens()->first()->abilities);
    }

    public function test_custom_mode_requires_at_least_one_ability(): void
    {
        Livewire::test(CreateApiKey::class)
            ->fillForm(['name' => 'Empty key', 'permission_mode' => 'custom'])
            ->call('create')
            ->assertHasFormErrors(['permission_mode']);

        $this->assertNull($this->user->tokens()->first());
    }

    public function test_custom_mode_rejects_a_smuggled_wildcard_ability(): void
    {
        // A '*' is not an offered checkbox; submitting it must not mint a wildcard token.
        Livewire::test(CreateApiKey::class)
            ->fillForm([
                'name' => 'Sneaky key',
                'permission_mode' => 'custom',
                'abilities' => ['custom' => ['*']],
            ])
            ->call('create')
            ->assertHasFormErrors(['abilities.custom.0']);

        $this->assertNull($this->user->tokens()->first());
    }

    /**
     * Filament 5 checks each checked value against the offered options, so an
     * unknown ability fails validation and no token is created.
     */
    public function test_custom_mode_rejects_unknown_abilities(): void
    {
        Livewire::test(CreateApiKey::class)
            ->fillForm([
                'name' => 'Mixed key',
                'permission_mode' => 'custom',
                'abilities' => ['custom' => ['meta-extraction:extract', '*', 'not-a-real-ability']],
            ])
            ->call('create')
            ->assertHasFormErrors(['abilities.custom.1', 'abilities.custom.2']);

        $this->assertNull($this->user->tokens()->first());
    }

    /**
     * A resource ability comes from ApiKeyPlugin, not from ApiAbility. This covers
     * the discovery of resource abilities and the resource checkbox list.
     */
    public function test_custom_mode_keeps_a_known_resource_ability(): void
    {
        Livewire::test(CreateApiKey::class)
            ->fillForm([
                'name' => 'Known key',
                'permission_mode' => 'custom',
                'abilities' => ['product' => ['product:update']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(['product:update'], $this->user->tokens()->first()->abilities);
    }

    public function test_created_page_shows_the_token_once_then_redirects(): void
    {
        session()->put('api-key.plain_text', 'plain-token-value');
        session()->put('api-key.name', 'CI key');

        Livewire::test(ApiKeyCreated::class)
            ->assertSet('plainTextToken', 'plain-token-value')
            ->assertSee('CI key');

        Livewire::test(ApiKeyCreated::class)
            ->assertRedirect(ApiKeyResource::getUrl('index'));
    }
}
