<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthOAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_status_and_dynamic_redirect_uri(): void
    {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => null,
        ]);

        $this->getJson('https://gozootravel.example.com/api/auth/google/status')
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('redirect_uri', 'https://gozootravel.example.com/api/auth/google/callback');

        $redirect = $this->get('https://gozootravel.example.com/api/auth/google/redirect?redirect=/dashboard');
        $redirect->assertRedirect();

        $location = (string) $redirect->headers->get('Location');
        $this->assertStringContainsString('accounts.google.com/o/oauth2/v2/auth', $location);
        $this->assertStringContainsString(urlencode('https://gozootravel.example.com/api/auth/google/callback'), $location);
    }

    public function test_google_callback_succeeds_and_returns_sanctum_token(): void
    {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => null,
        ]);

        Cache::put('google_oauth_state:valid-state-123', [
            'redirect' => '/dashboard',
            'redirect_uri' => 'https://gozootravel.example.com/api/auth/google/callback',
        ], now()->addMinutes(5));

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access-token',
            ], 200),
            'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
                'sub' => 'google-sub-999',
                'email' => 'traveler@example.com',
                'name' => 'Aarav Traveler',
                'picture' => 'https://example.com/avatar.png',
            ], 200),
        ]);

        $response = $this->get('https://gozootravel.example.com/api/auth/google/callback?state=valid-state-123&code=auth-code-1');
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://gozootravel.example.com/auth/callback?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertNotEmpty($query['token'] ?? '');
        $this->assertSame('/dashboard', $query['redirect'] ?? '');

        $this->withToken($query['token'])
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'traveler@example.com')
            ->assertJsonPath('user.role', User::ROLE_PASSENGER);
    }

    public function test_google_callback_handles_connection_exception_without_500(): void
    {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => null,
        ]);

        Cache::put('google_oauth_state:net-fail-state', [
            'redirect' => '/dashboard',
            'redirect_uri' => 'https://gozootravel.example.com/api/auth/google/callback',
        ], now()->addMinutes(5));

        Http::fake(function () {
            throw new ConnectionException('Simulated SSL error');
        });

        $response = $this->get('https://gozootravel.example.com/api/auth/google/callback?state=net-fail-state&code=auth-code-2');
        $response->assertRedirect('https://gozootravel.example.com/login?error=google_token_exchange_failed');
    }
}
