<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DriverProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class AuthController extends Controller
{
    public function googleStatus(Request $request): JsonResponse
    {
        $clientId = config('services.google.client_id');
        $clientSecret = config('services.google.client_secret');

        return response()->json([
            'configured' => ! empty($clientId) && ! empty($clientSecret),
            'client_id' => $clientId ?: null,
            'redirect_uri' => $this->resolveGoogleRedirectUri($request),
        ]);
    }

    public function googleRedirect(Request $request): RedirectResponse|JsonResponse
    {
        $clientId = config('services.google.client_id');
        $clientSecret = config('services.google.client_secret');
        $redirectUri = $this->resolveGoogleRedirectUri($request);
        $frontendUrl = $this->resolveFrontendUrl($request);

        if (empty($clientId) || empty($clientSecret)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Google OAuth is not configured. Add GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in .env.',
                ], 422);
            }

            return redirect()->away("{$frontendUrl}/login?error=google_not_configured");
        }

        $state = Str::random(40);
        $nextPath = (string) $request->query('redirect', '/search');
        if (! str_starts_with($nextPath, '/search')) {
            $nextPath = '/search';
        }

        Cache::put("google_oauth_state:{$state}", [
            'redirect' => $nextPath,
            'redirect_uri' => $redirectUri,
        ], now()->addMinutes(10));

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'access_type' => 'offline',
            'prompt' => 'select_account',
        ]);

        return redirect()->away("https://accounts.google.com/o/oauth2/v2/auth?{$query}");
    }

    public function googleCallback(Request $request): RedirectResponse
    {
        $frontendUrl = $this->resolveFrontendUrl($request);

        if ($request->filled('error')) {
            return redirect()->away("{$frontendUrl}/login?error=google_access_denied");
        }

        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');
        $statePayload = $state !== '' ? Cache::pull("google_oauth_state:{$state}") : null;

        if (! $statePayload || $code === '') {
            return redirect()->away("{$frontendUrl}/login?error=invalid_oauth_state");
        }

        $redirectUri = $statePayload['redirect_uri'] ?? $this->resolveGoogleRedirectUri($request);

        try {
            $tokenResponse = Http::timeout(15)->asForm()->post('https://oauth2.googleapis.com/token', [
                'code' => $code,
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code',
            ]);
        } catch (Throwable $e) {
            Log::error('Google OAuth token exchange connection error', [
                'message' => $e->getMessage(),
                'redirect_uri' => $redirectUri,
            ]);

            return redirect()->away("{$frontendUrl}/login?error=google_token_exchange_failed");
        }

        if (! $tokenResponse->successful()) {
            Log::warning('Google OAuth token exchange failed', [
                'status' => $tokenResponse->status(),
                'body' => $tokenResponse->json(),
                'redirect_uri' => $redirectUri,
            ]);

            return redirect()->away("{$frontendUrl}/login?error=google_token_exchange_failed");
        }

        $accessToken = $tokenResponse->json('access_token');
        if (! $accessToken) {
            return redirect()->away("{$frontendUrl}/login?error=google_token_missing");
        }

        try {
            $userInfoResponse = Http::timeout(15)
                ->withToken($accessToken)
                ->get('https://www.googleapis.com/oauth2/v3/userinfo');
        } catch (Throwable $e) {
            Log::error('Google OAuth userinfo connection error', [
                'message' => $e->getMessage(),
            ]);

            return redirect()->away("{$frontendUrl}/login?error=google_userinfo_failed");
        }

        if (! $userInfoResponse->successful()) {
            return redirect()->away("{$frontendUrl}/login?error=google_userinfo_failed");
        }

        $googleUser = $userInfoResponse->json();
        if (empty($googleUser['sub']) || empty($googleUser['email'])) {
            return redirect()->away("{$frontendUrl}/login?error=google_email_missing");
        }

        $user = $this->findOrCreateGoogleUser(
            (string) $googleUser['sub'],
            (string) $googleUser['email'],
            (string) ($googleUser['name'] ?? explode('@', $googleUser['email'])[0]),
            $googleUser['picture'] ?? null
        );

        if (! $user->is_active) {
            return redirect()->away("{$frontendUrl}/login?error=account_inactive");
        }

        $token = $user->createToken('google_auth_token')->plainTextToken;
        $nextPath = $statePayload['redirect'] ?? '/dashboard';

        $callbackQuery = http_build_query([
            'token' => $token,
            'redirect' => $nextPath,
        ]);

        return redirect()->away("{$frontendUrl}/auth/callback?{$callbackQuery}");
    }

    public function googleToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'credential' => ['required', 'string'],
        ]);

        $clientId = config('services.google.client_id');
        if (empty($clientId)) {
            return response()->json([
                'message' => 'Google OAuth is not configured on the server.',
            ], 422);
        }

        try {
            $response = Http::timeout(15)->get('https://oauth2.googleapis.com/tokeninfo', [
                'id_token' => $validated['credential'],
            ]);
        } catch (Throwable $e) {
            Log::error('Google tokeninfo connection error', ['message' => $e->getMessage()]);

            return response()->json([
                'message' => 'Unable to reach Google verification service. Please try again.',
            ], 502);
        }

        if (! $response->successful()) {
            return response()->json([
                'message' => 'Invalid Google credential token.',
            ], 422);
        }

        $payload = $response->json();

        if (($payload['aud'] ?? null) !== $clientId || empty($payload['sub']) || empty($payload['email'])) {
            return response()->json([
                'message' => 'Google token audience or identity verification failed.',
            ], 422);
        }

        $user = $this->findOrCreateGoogleUser(
            (string) $payload['sub'],
            (string) $payload['email'],
            (string) ($payload['name'] ?? explode('@', $payload['email'])[0]),
            $payload['picture'] ?? null
        );

        if (! $user->is_active) {
            return response()->json([
                'message' => 'Your account has been deactivated.',
            ], 403);
        }

        $user->load('driverProfile', 'vehicles');
        $token = $user->createToken('google_auth_token')->plainTextToken;

        return response()->json([
            'message' => 'Signed in with Google.',
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('driverProfile', 'vehicles');

        return response()->json([
            'user' => $user,
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'bio' => ['nullable', 'string', 'max:500'],
            'license_number' => ['nullable', 'string', 'max:50'],
        ]);

        $user->update([
            'name' => trim($validated['name']),
            'phone' => isset($validated['phone']) ? trim($validated['phone']) : $user->phone,
            'bio' => isset($validated['bio']) ? trim($validated['bio']) : $user->bio,
        ]);

        if (array_key_exists('license_number', $validated) && ! empty($validated['license_number'])) {
            DriverProfile::updateOrCreate(
                ['user_id' => $user->id],
                ['license_number' => trim($validated['license_number'])]
            );
        }

        $user->load('driverProfile', 'vehicles');

        return response()->json([
            'message' => 'Profile updated successfully.',
            'user' => $user,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    private function findOrCreateGoogleUser(
        string $googleId,
        string $email,
        string $name,
        ?string $avatarUrl
    ): User {
        $normalizedEmail = strtolower(trim($email));

        $user = User::query()
            ->where('google_id', $googleId)
            ->orWhere('email', $normalizedEmail)
            ->first();

        if (! $user) {
            return User::create([
                'google_id' => $googleId,
                'name' => trim($name),
                'email' => $normalizedEmail,
                'avatar_url' => $avatarUrl,
                'role' => User::ROLE_PASSENGER,
                'email_verified_at' => now(),
                'is_active' => true,
            ]);
        }

        $user->update([
            'google_id' => $user->google_id ?: $googleId,
            'name' => $user->name ?: trim($name),
            'avatar_url' => $avatarUrl ?: $user->avatar_url,
            'email_verified_at' => $user->email_verified_at ?: now(),
        ]);

        return $user;
    }

    private function resolveGoogleRedirectUri(Request $request): string
    {
        $configured = trim((string) config('services.google.redirect'));
        if ($configured !== '') {
            return $configured;
        }

        return rtrim($request->getSchemeAndHttpHost(), '/') . '/api/auth/google/callback';
    }

    private function resolveFrontendUrl(Request $request): string
    {
        $configured = trim((string) config('app.frontend_url', ''));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        return rtrim($request->getSchemeAndHttpHost(), '/');
    }
}
