<?php

namespace App\Policies;

use App\Models\Report;
use App\Models\User;

class ReportPolicy
{
    public function viewAny(User $user): bool
    {
        return ! $user->isSuspended()
            && $user->hasVerifiedEmail()
            && ($user->isAdmin() || $user->isModerator());
    }

    public function view(User $user, Report $report): bool
    {
        if ($user->isSuspended() || ! $user->hasVerifiedEmail()) {
            return false;
        }

        if ($report->category_id === null) {
            return $user->isAdmin() || $user->isModerator();
        }

        return $user->moderatesCategory($report->category_id);
    }

    public function resolve(User $user, Report $report): bool
    {
        return $this->view($user, $report);
    }
}
