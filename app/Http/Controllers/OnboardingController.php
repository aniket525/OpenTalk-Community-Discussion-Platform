<?php

namespace App\Http\Controllers;

use App\Enums\ProfileRoleKey;
use App\Services\AccountLifecycleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function __construct(private readonly AccountLifecycleService $lifecycle) {}

    public function show(Request $request): View
    {
        $user = $request->user()->load(['profile', 'profileRoles', 'interests', 'preferences']);

        return view('onboarding.profile', [
            'user' => $user,
            'roleOptions' => ProfileRoleKey::cases(),
            'selectedRoles' => $user->profileRoles->map(fn ($r) => $r->role_key->value)->all(),
            'interestsInput' => $user->interests->pluck('name')->implode(', '),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bio' => ['nullable', 'string', 'max:500'],
            'location' => ['nullable', 'string', 'max:120'],
            'profession' => ['nullable', 'string', 'max:180'],
            'role_keys' => ['nullable', 'array', 'max:5'],
            'role_keys.*' => ['string', Rule::in(ProfileRoleKey::values())],
            'interests_text' => ['nullable', 'string', 'max:400'],
            'theme' => ['nullable', Rule::in(['light', 'dark', 'system'])],
        ]);

        $interests = [];
        if (! empty($validated['interests_text'])) {
            $interests = array_filter(array_map('trim', explode(',', $validated['interests_text'])));
        }

        $this->lifecycle->completeOnboarding($request->user(), [
            'bio' => $validated['bio'] ?? null,
            'location' => $validated['location'] ?? null,
            'profession' => $validated['profession'] ?? null,
            'role_keys' => $validated['role_keys'] ?? [],
            'interests' => $interests,
            'theme' => $validated['theme'] ?? 'dark',
        ]);

        return redirect()->route('home')->with('success', 'Profile setup completed. Welcome to OpenTalk.');
    }
}
