<?php

namespace Tests\Feature;

use App\Enums\ColorScheme;
use App\Filament\Pages\SiteSettings;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\SiteSetting;
use App\Models\User;
use Filament\Support\Colors\Color;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Facade;
use Livewire\Livewire;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_a_color_is_saved_and_used_on_the_page(): void
    {
        Livewire::test(SiteSettings::class)
            ->assertFormSet(['color_scheme' => ColorScheme::Blue])
            ->fillForm(['color_scheme' => ColorScheme::Purple->value])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('The settings are saved');

        // Filament works out the colors once per request, but a test makes several in one go.
        $this->app->forgetScopedInstances();
        Facade::clearResolvedInstances();

        $purple = '--primary-600:'.Color::convertToOklch(ColorScheme::Purple->shades()[600]);
        $this->assertTrue(str_contains($this->get('/site-settings')->assertOk()->getContent(), $purple));

        // Saving again changes the same row.
        Livewire::test(SiteSettings::class)
            ->fillForm(['color_scheme' => ColorScheme::Green->value])
            ->call('save');
        $this->assertSame(ColorScheme::Green, SiteSetting::sole()->color_scheme);
    }

    public function test_a_color_that_does_not_exist_is_refused(): void
    {
        Livewire::test(SiteSettings::class)
            ->fillForm(['color_scheme' => 'plaid'])
            ->call('save')
            ->assertHasFormErrors(['color_scheme']);

        $this->assertSame(0, SiteSetting::count());
    }

    public function test_accounts_are_listed_added_and_changed(): void
    {
        $this->get('/users')->assertOk();
        Livewire::test(ListUsers::class)->assertCanSeeTableRecords([$this->user]);

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Sam', 'username' => 'Sam', 'password' => 'a-good-password', 'password_confirmation' => 'a-good-password'])
            ->call('create')
            ->assertHasNoFormErrors();

        $sam = User::query()->where('username', 'sam')->sole();
        $this->assertNull($sam->email);

        // A blank password keeps the one they have.
        Livewire::test(EditUser::class, ['record' => $sam->id])
            ->fillForm(['name' => 'Samantha', 'is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Samantha', $sam->fresh()->name);
        $this->assertFalse($sam->fresh()->is_active);
        $this->assertSame($sam->password, $sam->fresh()->password);
    }

    public function test_a_username_can_be_used_once(): void
    {
        User::factory()->create(['username' => 'sam']);

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Sam', 'username' => 'SAM', 'password' => 'a-good-password', 'password_confirmation' => 'a-good-password'])
            ->call('create')
            ->assertHasFormErrors(['username' => 'unique']);
    }

    public function test_nobody_can_turn_off_their_own_account(): void
    {
        Livewire::test(EditUser::class, ['record' => $this->user->id])
            ->assertFormFieldDisabled('is_active')
            ->fillForm(['is_active' => false])
            ->call('save');

        $this->assertTrue($this->user->fresh()->is_active);
    }
}
