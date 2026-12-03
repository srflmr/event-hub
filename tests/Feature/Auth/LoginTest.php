<?php

use App\Models\User;

it('shows the login page to guests', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertViewIs('auth.login')
        ->assertSee('Ingat saya')
        ->assertSee(route('register'));
});

it('logs in with valid credentials', function () {
    $user = User::factory()->create(['password' => 'kata-sandi-yang-panjang']);

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'kata-sandi-yang-panjang',
    ])->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($user);
});

it('rejects a wrong password and keeps only the email as old input', function () {
    $user = User::factory()->create(['password' => 'kata-sandi-yang-panjang']);

    $this->from(route('login'))
        ->post(route('login'), [
            'email' => $user->email,
            'password' => 'salah-kata-sandi',
            'remember' => '1',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('auth.failed')]);

    expect(session()->getOldInput())->toBe(['email' => $user->email]);

    $this->assertGuest();
});

it('validates the login form', function () {
    $this->post(route('login'), ['email' => 'bukan-email', 'password' => ''])
        ->assertSessionHasErrors(['email', 'password']);

    $this->assertGuest();
});

it('limits login attempts to five per minute', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->post(route('login'), ['email' => $user->email, 'password' => 'salah'])
            ->assertRedirect();
    }

    $this->post(route('login'), ['email' => $user->email, 'password' => 'salah'])
        ->assertTooManyRequests();
});

it('logs the user out', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('home'))
        ->assertSessionHas('success', 'Anda telah keluar.');

    $this->assertGuest();
});

it('does not let guests reach logout', function () {
    $this->post(route('logout'))->assertRedirect(route('login'));
});

it('redirects logged-in users away from the login and register pages', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('login'))->assertRedirect(route('home'));
    $this->actingAs($user)->get(route('register'))->assertRedirect(route('home'));
});
