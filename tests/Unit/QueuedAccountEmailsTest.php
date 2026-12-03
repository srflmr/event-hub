<?php

use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue;

it('sends the verification email through the queue by mail', function () {
    $notification = new QueuedVerifyEmail;

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via(new stdClass))->toBe(['mail']);
});

it('sends the password reset email through the queue by mail', function () {
    $notification = new QueuedResetPassword('token-abc');

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->via(new stdClass))->toBe(['mail']);
});
