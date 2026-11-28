<?php

namespace Tests\Feature\Services\Oidc;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OidcLoginPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_has_no_sso_button_when_oidc_is_disabled(): void
    {
        $this->assertFalse(config('oidc.enabled'));

        $this->get('/admin/login')
            ->assertOk()
            ->assertDontSee('login/oidc');
    }

    public function test_no_oidc_connection_is_registered_when_disabled(): void
    {
        $this->assertSame([], config('oidc.connections'));
    }

    public function test_linking_existing_users_by_email_is_off_by_default(): void
    {
        $this->assertFalse(config('oidc.link_by_email'));
    }

    public function test_auto_register_is_off_by_default(): void
    {
        $this->assertFalse(config('oidc.auto_register'));
    }

    public function test_the_sso_error_is_a_danger_alert(): void
    {
        $html = view('filament.auth.sso-error', ['message' => 'No PriceBuddy user exists for this account.'])->render();

        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('bg-danger-50', $html);
        $this->assertStringContainsString('No PriceBuddy user exists for this account.', $html);
    }

    public function test_the_sso_button_is_a_filament_button(): void
    {
        $html = view('filament.auth.sso-providers', [
            'providers' => ['oidc' => ['icon' => 'heroicon-o-key', 'label' => 'Sign in with Authelia']],
            'panel' => Filament::getPanel('admin'),
        ])->render();

        $this->assertStringContainsString('fi-btn', $html);
        $this->assertStringContainsString('Sign in with Authelia', $html);
        $this->assertStringContainsString(route('socialment.redirect.panel', ['panelId' => 'admin', 'provider' => 'oidc']), $html);
    }

    public function test_socialment_uses_the_app_views(): void
    {
        $this->assertSame('filament.auth.sso-error', config('socialment.view.login-error'));
        $this->assertSame('filament.auth.sso-providers', config('socialment.view.providers-list'));
    }
}
