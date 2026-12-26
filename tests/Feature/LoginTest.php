<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_asks_to_log_in_first(): void
    {
        foreach (['/', '/profile', '/site-settings', '/users', '/users/create', '/tools', '/supplies', '/supply-categories', '/package-types'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_someone_logs_in_with_a_username_or_an_email(): void
    {
        $user = User::factory()->create(['username' => 'pat', 'email' => 'pat@example.com']);

        foreach (['pat', 'PAT', 'pat@example.com', 'Pat@Example.com'] as $login) {
            Livewire::test(Login::class)
                ->fillForm(['login' => $login, 'password' => 'password'])
                ->call('authenticate')
                ->assertHasNoFormErrors();

            $this->assertAuthenticatedAs($user);
            auth()->logout();
        }
    }

    public function test_a_wrong_password_is_refused(): void
    {
        User::factory()->create(['username' => 'pat']);

        Livewire::test(Login::class)
            ->fillForm(['login' => 'pat', 'password' => 'wrong'])
            ->call('authenticate')
            ->assertHasFormErrors(['login']);

        $this->assertGuest();
    }

    public function test_an_account_that_is_turned_off_is_locked_out(): void
    {
        $user = User::factory()->create(['username' => 'pat', 'is_active' => false]);

        Livewire::test(Login::class)
            ->fillForm(['login' => 'pat', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasFormErrors(['login']);
        $this->assertGuest();

        $this->actingAs($user)->get('/')->assertForbidden();
    }

    public function test_the_first_account_is_made_with_a_command(): void
    {
        $this->artisan('app:create-account')
            ->expectsQuestion('Name', 'Pat')
            ->expectsQuestion('Username', 'Pat')
            ->expectsQuestion('Email (optional)', '')
            ->expectsQuestion('Password', 'a-good-password')
            ->expectsQuestion('Confirm password', 'a-good-password')
            ->assertSuccessful();

        $this->assertTrue(auth()->attempt(['username' => 'pat', 'password' => 'a-good-password']));
    }
}
