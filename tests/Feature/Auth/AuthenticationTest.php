<?php

use App\Domain\Identity\Models\User;

test('a user can log in with valid credentials', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertOk();

    $this->assertAuthenticatedAs($user);
});

test('a wrong password is rejected', function () {
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors('email');

    $this->assertGuest();
});

test('login attempts are rate limited', function () {
    $user = User::factory()->create();
    $credentials = ['email' => $user->email, 'password' => 'wrong'];

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login', $credentials)->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', $credentials)
        ->assertTooManyRequests()
        ->assertJsonPath('code', 'too_many_requests');
});

test('a user can log out', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/auth/logout')
        ->assertNoContent();

    $this->assertGuest('web');
});

test('public registration is not available', function () {
    $this->postJson('/api/v1/auth/register', [])->assertNotFound();
});

test('guests get 401 even without a json accept header', function () {
    $this->get('/api/v1/me')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'unauthenticated');
});
