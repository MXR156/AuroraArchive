<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('shows the AuroraArchive logo and favicon on the sign in page', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee(asset('images/auroraarchive-192.png'), escape: false)
        ->assertSee(asset('favicon.ico'), escape: false)
        ->assertSee(asset('site.webmanifest'), escape: false);
});

it('preserves a non-standard host port in redirects and assets', function () {
    $this->get('http://192.168.10.5:8097/')
        ->assertRedirect('http://192.168.10.5:8097/login');

    $this->get('http://192.168.10.5:8097/login')
        ->assertOk()
        ->assertSee('http://192.168.10.5:8097/images/auroraarchive-192.png', escape: false);
});

it('uses forwarded host and scheme only from the local nginx proxy', function () {
    $this->withServerVariables([
        'REMOTE_ADDR' => '127.0.0.1',
        'HTTP_HOST' => '127.0.0.1',
        'HTTP_X_FORWARDED_HOST' => 'archive.example.com',
        'HTTP_X_FORWARDED_PROTO' => 'https',
    ])->get('http://127.0.0.1/')
        ->assertRedirect('https://archive.example.com/login');

    $this->withServerVariables([
        'REMOTE_ADDR' => '203.0.113.10',
        'HTTP_HOST' => '192.168.10.5:8097',
        'HTTP_X_FORWARDED_HOST' => 'attacker.example',
        'HTTP_X_FORWARDED_PROTO' => 'https',
    ])->get('http://192.168.10.5:8097/')
        ->assertRedirect('http://192.168.10.5:8097/login');
});

it('registers only the first administrator', function () {
    $this->post(route('register'), ['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'secure-password', 'password_confirmation' => 'secure-password'])->assertRedirect(route('home'));
    $this->assertAuthenticated();
    $this->post(route('register'), ['name' => 'Other', 'email' => 'other@example.com', 'password' => 'secure-password', 'password_confirmation' => 'secure-password'])->assertRedirect(route('home'));
    expect(User::query()->count())->toBe(1);
});
