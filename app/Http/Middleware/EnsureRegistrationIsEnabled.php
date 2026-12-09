<?php

namespace App\Http\Middleware;

use App\Services\SettingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRegistrationIsEnabled
{
    /**
     * Block registration endpoints when an administrator closes new registrations.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('register') && ! app(SettingService::class)->registrationEnabled()) {
            abort(403, 'New registrations are currently closed.');
        }

        return $next($request);
    }
}
