<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;

class SocialAuthController extends Controller
{
    public static function googleConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }

    public function redirectToGoogle(): RedirectResponse
    {
        abort_unless(self::googleConfigured(), 404, 'Google authentication is not configured.');

        $query = http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect'),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'access_type' => 'online',
            'prompt' => 'select_account',
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    public function handleGoogleCallback(): RedirectResponse
    {
        abort_unless(self::googleConfigured(), 404, 'Google authentication is not configured.');

        return redirect()->route('login')->withErrors([
            'email' => 'Google OAuth callback requires an active OAuth credential exchange.',
        ]);
    }
}
