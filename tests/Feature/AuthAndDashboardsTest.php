<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthAndDashboardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_register_and_login_endpoints_are_removed(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Test',
            'email' => 'test@example.com',
            'password' => 'secret1234',
        ])->assertNotFound();

        $this->postJson('/api/auth/login', [
            'email' => 'test@example.com',
            'password' => 'secret1234',
        ])->assertNotFound();
    }

    public function test_google_oauth_callback_creates_user_with_default_passenger_role_and_issues_token(): void
    {
        config([
            'services.google.client_id' => 'test-google-client-id',
            'services.google.client_secret' => 'test-google-secret',
            'services.google.redirect' => 'http://127.0.0.1:8000/api/auth/google/callback',
        ]);

        Cache::put('google_oauth_state:valid-state-123', ['redirect' => '/dashboard'], now()->addMinutes(5));

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access-token',
            ], 200),
            'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
                'sub' => 'google-sub-999',
                'email' => 'maya@gmail.com',
                'name' => 'Maya Patel',
                'picture' => 'https://example.com/maya.jpg',
            ], 200),
        ]);

        $response = $this->get('/api/auth/google/callback?state=valid-state-123&code=auth-code-abc');

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringContainsString('/auth/callback?', $location);
        $this->assertStringContainsString('token=', $location);

        $this->assertDatabaseHas('users', [
            'google_id' => 'google-sub-999',
            'email' => 'maya@gmail.com',
            'name' => 'Maya Patel',
            'role' => User::ROLE_PASSENGER,
        ]);
    }

    public function test_google_id_token_login_creates_passenger_and_supports_me_profile_and_logout(): void
    {
        config(['services.google.client_id' => 'test-google-client-id']);

        Http::fake([
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'aud' => 'test-google-client-id',
                'sub' => 'google-sub-555',
                'email' => 'kabir@gmail.com',
                'name' => 'Kabir Rao',
                'picture' => 'https://example.com/kabir.jpg',
            ], 200),
        ]);

        $loginResponse = $this->postJson('/api/auth/google/token', [
            'credential' => 'fake-google-id-token',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('user.role', 'passenger')
            ->assertJsonPath('user.email', 'kabir@gmail.com');

        $token = $loginResponse->json('token');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'kabir@gmail.com');

        $this->withToken($token)
            ->putJson('/api/profile', [
                'name' => 'Kabir R.',
                'phone' => '+91 98200 12345',
                'bio' => 'Frequent weekend traveler',
                'license_number' => 'MH-01-2022-999',
            ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Kabir R.')
            ->assertJsonPath('user.driver_profile.license_number', 'MH-01-2022-999');

        $this->withToken($token)
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonStructure(['user', 'vehicles', 'published_rides', 'incoming_requests', 'my_bookings', 'stats']);

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }
}
