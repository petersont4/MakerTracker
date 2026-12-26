<?php

namespace Tests\Feature;

use App\Filament\Auth\EditProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['email' => null]);
        $this->actingAs($this->user);
    }

    public function test_a_name_is_saved_without_a_password(): void
    {
        Livewire::test(EditProfile::class)
            ->fillForm(['name' => 'Pat'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Your details are saved');

        $this->assertSame('Pat', $this->user->fresh()->name);
    }

    public function test_a_new_username_or_email_needs_the_current_password(): void
    {
        $page = Livewire::test(EditProfile::class)
            ->fillForm(['username' => 'Pat.Smith', 'email' => 'Pat@example.com'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword' => 'required']);
        $this->assertNull($this->user->fresh()->email);

        $page->fillForm(['currentPassword' => 'password'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('pat.smith', $this->user->fresh()->username);
        $this->assertSame('pat@example.com', $this->user->fresh()->email);
    }

    public function test_a_new_password_needs_the_current_one_and_the_same_password_twice(): void
    {
        $page = Livewire::test(EditProfile::class)
            ->fillForm(['currentPassword' => 'wrong', 'password' => 'a-new-password', 'passwordConfirmation' => 'something-else'], 'passwordForm')
            ->call('savePassword')
            ->assertHasFormErrors(['currentPassword', 'passwordConfirmation' => 'same'], 'passwordForm');
        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));

        $page->fillForm(['currentPassword' => 'password', 'passwordConfirmation' => 'a-new-password'], 'passwordForm')
            ->call('savePassword')
            ->assertHasNoFormErrors([], 'passwordForm')
            ->assertNotified('Your password is changed');
        $this->assertTrue(Hash::check('a-new-password', $this->user->fresh()->password));
    }
}
