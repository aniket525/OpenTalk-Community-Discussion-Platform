<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsNotSuspended
{
    /**
     * Prevent suspended accounts from performing interactive forum actions.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->isSuspended()) {
            $scope = $user->isPermanentlySuspended()
                ? 'permanently'
                : 'until '.($user->suspended_until?->toDayDateTimeString() ?? 'further notice');

            abort(403, "Your account is suspended {$scope} and cannot participate in discussions.");
        }

        return $next($request);
    }
}
