<?php

use App\Enums\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

test('user role helper methods reflect assigned role', function () {
    $member = new User;
    $member->role = UserRole::Member;

    $moderator = new User;
    $moderator->role = UserRole::Moderator;

    $admin = new User;
    $admin->role = UserRole::Admin;

    expect($member->isMember())->toBeTrue()
        ->and($member->isModerator())->toBeFalse()
        ->and($member->isAdmin())->toBeFalse()
        ->and($moderator->isModerator())->toBeTrue()
        ->and($moderator->hasRole('moderator', 'admin'))->toBeTrue()
        ->and($admin->isAdmin())->toBeTrue();
});

test('user suspension status depends on future suspended_until timestamp', function () {
    $user = new User;
    expect($user->isSuspended())->toBeFalse();

    $user->suspended_until = CarbonImmutable::now()->subMinute();
    expect($user->isSuspended())->toBeFalse();

    $user->suspended_until = CarbonImmutable::now()->addHour();
    expect($user->isSuspended())->toBeTrue();
});
