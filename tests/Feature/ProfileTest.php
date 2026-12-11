<?php

use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\Hash;

test('a user sees their own profile without secrets', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.remember_token');
});

test('a user can update their name and email', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patchJson('/api/v1/me', ['name' => 'Budi', 'email' => 'budi@example.com'])
        ->assertOk()
        ->assertJsonPath('data.email', 'budi@example.com');
});

test('an email used by someone else is rejected', function () {
    $other = User::factory()->create();

    $this->actingAs(User::factory()->create())
        ->patchJson('/api/v1/me', ['name' => 'Budi', 'email' => $other->email])
        ->assertJsonValidationErrors('email');
});

test('changing the password requires the current one', function () {
    $user = User::factory()->create();
    $payload = ['password' => 'new-password-123', 'password_confirmation' => 'new-password-123'];

    $this->actingAs($user)
        ->putJson('/api/v1/me/password', $payload + ['current_password' => 'wrong'])
        ->assertJsonValidationErrors('current_password');

    $this->actingAs($user)
        ->putJson('/api/v1/me/password', $payload + ['current_password' => 'password'])
        ->assertNoContent();

    expect(Hash::check('new-password-123', $user->refresh()->password))->toBeTrue();
});
