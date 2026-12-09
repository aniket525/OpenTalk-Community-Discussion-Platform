<?php

namespace App\Http\Controllers;

use App\Models\UserSession;
use App\Services\AccountLifecycleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function __construct(private readonly AccountLifecycleService $lifecycle) {}

    public function show(Request $request): View
    {
        $user = $request->user();
        $currentSessionId = $request->session()->getId();

        $sessions = UserSession::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->latest('last_active_at')
            ->get();

        return view('account.show', [
            'user' => $user,
            'sessions' => $sessions,
            'currentSessionId' => $currentSessionId,
        ]);
    }

    public function revokeSession(Request $request, string $sessionId): RedirectResponse
    {
        $this->lifecycle->revokeSession($request->user(), $sessionId);

        if ($sessionId === $request->session()->getId()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Session signed out.');
        }

        return back()->with('status', 'Session revoked.');
    }

    public function logoutOtherDevices(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
        ]);

        $this->lifecycle->logoutOtherDevices(
            $request->user(),
            $validated['current_password'],
            $request->session()->getId()
        );

        return back()->with('status', 'Signed out of all other devices.');
    }

    public function deactivate(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ]);

        $this->lifecycle->deactivateAccount($request->user());

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Your account has been deactivated.');
    }

    public function requestDeletion(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'confirm_deletion' => ['accepted'],
        ]);

        $this->lifecycle->requestDeletion($request->user());

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Your account deletion request has been recorded and your account is deactivated.');
    }
}
