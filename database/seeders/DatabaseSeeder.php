<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** What "php artisan migrate --seed" runs, for working on the code. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SampleDataSeeder::class);
    }
}
