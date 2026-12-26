<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VersionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_version_is_three_numbers(): void
    {
        // The release workflow looks for the number in this form.
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', config('app.version'));
    }

    public function test_pages_show_the_version_once_someone_is_logged_in(): void
    {
        $version = 'Version '.config('app.version');

        $this->get('/login')->assertOk()->assertDontSee($version);

        $this->actingAs(User::factory()->create());

        $this->get('/')->assertOk()->assertSee($version);
    }

    public function test_the_version_names_a_test_site_and_not_the_real_one(): void
    {
        $this->actingAs(User::factory()->create());

        $this->app['env'] = 'dev';
        $this->get('/')->assertSee('(dev)');

        $this->app['env'] = 'production';
        $this->get('/')->assertDontSee('(production)');
    }
}
