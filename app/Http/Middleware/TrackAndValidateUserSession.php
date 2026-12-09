<?php

namespace App\Http\Middleware;

use App\Services\AccountLifecycleService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TrackAndValidateUserSession
{
    public function __construct(private readonly AccountLifecycleService $lifecycle) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            if ($user->isDeactivated()) {
                return $this->forceLogout($request, 'This account has been deactivated.');
            }

            $sessionRecord = $this->lifecycle->trackSession($user, $request);

            if ($sessionRecord && $sessionRecord->revoked_at !== null) {
                return $this->forceLogout($request, 'Your session has been signed out.');
            }
        }

        return $next($request);
    }

    private function forceLogout(Request $request, string $message): Response
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login')->withErrors([
            'email' => $message,
        ]);
    }
}
