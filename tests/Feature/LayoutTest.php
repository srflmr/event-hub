<?php

use App\Models\User;
use Illuminate\Support\Facades\Validator;

it('renders the home page with the layout', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertViewIs('home')
        ->assertSee('Event Hub')
        ->assertSee('Bagian Kemahasiswaan');
});

it('links the app stylesheet on the home page', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<link rel="stylesheet" href="'.asset('css/style.css').'">', false);
});

it('loads the busy button script on every page', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<script src="'.asset('js/busy-buttons.js').'" defer></script>', false);
});

it('shows the login and register links to guests', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Masuk')
        ->assertSee('Buat akun')
        ->assertDontSee('navbar-toggler')
        ->assertSee(route('login'))
        ->assertSee(route('register'))
        ->assertDontSee('Keluar');
});

it('shows the account menu to logged-in users', function () {
    $user = User::factory()->create(['name' => 'Budi Santoso']);

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Budi Santoso')
        ->assertSee('<span class="eh-avatar" aria-hidden="true">BS</span>', false)
        ->assertSee('Umum')
        ->assertSee('Profil')
        ->assertSee(route('profile.edit'))
        ->assertSee('Keluar')
        ->assertSee(route('logout'))
        ->assertDontSee(route('register'));
});

it('shows the success flash message', function () {
    $this->withSession(['success' => 'Data berhasil disimpan.'])
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Data berhasil disimpan.');
});

it('shows the not found page for an unknown url', function () {
    $this->get('/halaman-yang-tidak-ada')
        ->assertNotFound()
        ->assertSee('Halaman tidak ditemukan');
});

it('shows validation messages in indonesian', function () {
    app()->setLocale('id');

    $validator = Validator::make(['nama' => ''], ['nama' => 'required']);

    expect($validator->errors()->first('nama'))->toBe('Kolom nama wajib diisi.');

    $validator = Validator::make(['status' => 'x'], ['status' => 'in:a,b']);

    expect($validator->errors()->first('status'))->toBe('Status yang dipilih tidak valid.');
});
