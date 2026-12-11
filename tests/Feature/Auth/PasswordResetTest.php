<?php

use App\Domain\Identity\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

test('the reset email links to the SPA and the token resets the password', function () {
    Notification::fake();
    config(['app.frontend_url' => 'http://spa.test']);
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
        expect($notification->toMail($user)->actionUrl)->toStartWith('http://spa.test/reset-password?token=');

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk();

        return true;
    });

    expect(Hash::check('new-password-123', $user->refresh()->password))->toBeTrue();
});

test('an unknown email gets the same answer as a known one', function () {
    Notification::fake();
    $user = User::factory()->create();

    $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email]);
    $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com']);

    $unknown->assertStatus($known->status());
    expect($unknown->json())->toBe($known->json());
});
