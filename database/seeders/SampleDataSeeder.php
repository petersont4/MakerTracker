<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Environment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Made-up data for a test site. Each feature adds its own here, made with its factories.
 *
 * Load it with "php artisan app:reset-sample-data", which empties the database first.
 */
class SampleDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! Environment::isForTesting()) {
            throw new RuntimeException('Sample data is only for test sites, where APP_ENV is dev.');
        }

        $this->accounts();
    }

    /** Nobody can log in with these: their passwords are random. */
    private function accounts(): void
    {
        $samples = [
            'sample.alex' => ['name' => 'Alex Sample'],
            'sample.jordan' => ['name' => 'Jordan Sample', 'email' => null],
            'sample.casey' => ['name' => 'Casey Sample', 'is_active' => false],
        ];

        foreach ($samples as $username => $details) {
            // Accounts survive a reset, so these can be here already.
            if (User::query()->where('username', $username)->doesntExist()) {
                User::factory()->create(['username' => $username, 'password' => Str::random(40), ...$details]);
            }
        }
    }
}
