<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ThemeController extends Controller
{
    public function __invoke(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'theme' => ['required', Rule::in(['light', 'dark', 'system'])],
        ]);

        $theme = $validated['theme'];

        if ($request->user()) {
            $request->user()->preferences()->updateOrCreate(
                ['user_id' => $request->user()->id],
                ['theme' => $theme]
            );
        }

        $cookie = cookie('adda_theme', $theme, 60 * 24 * 365);

        if ($request->expectsJson()) {
            return response()
                ->json(['theme' => $theme])
                ->withCookie($cookie);
        }

        return back()->withCookie($cookie);
    }
}
