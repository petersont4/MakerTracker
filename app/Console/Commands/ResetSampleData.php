<?php

namespace App\Console\Commands;

use App\Models\Attachment;
use App\Models\Location;
use App\Models\Project;
use App\Models\SiteSetting;
use App\Support\Environment;
use App\Support\ItemImage;
use Database\Seeders\SampleDataSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

use function Laravel\Prompts\confirm;

#[Signature('app:reset-sample-data {--force : Do not ask first}')]
#[Description('Empty the database of a test site and fill it with sample data. Accounts are kept')]
class ResetSampleData extends Command
{
    public function handle(): int
    {
        if (! Environment::isForTesting()) {
            $this->components->error('This is not a test site, so nothing was changed. This only runs when APP_ENV is dev.');

            return self::FAILURE;
        }

        // The dev and prod databases can be on the same server, so name the one that is about to be emptied.
        $database = DB::connection()->getDatabaseName();
        $host = DB::connection()->getConfig('host') ?? 'this computer';

        if (! $this->option('force') && ! confirm("Delete everything in the database \"{$database}\" on {$host}, except the accounts?", default: false)) {
            $this->components->info('Nothing was changed.');

            return self::SUCCESS;
        }

        $accounts = Schema::hasTable('users') ? DB::table('users')->get() : collect();

        if ($this->call('migrate:fresh', ['--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }

        // What these were photos and files of is gone.
        Storage::disk(Location::PHOTO_DISK)->deleteDirectory(Location::PHOTO_FOLDER);
        Storage::disk(Project::PHOTO_DISK)->deleteDirectory(Project::PHOTO_FOLDER);
        Storage::disk(ItemImage::DISK)->deleteDirectory(ItemImage::FOLDER);
        Storage::disk(Attachment::DISK)->deleteDirectory(Attachment::FOLDER);
        Storage::disk(SiteSetting::LOGO_DISK)->deleteDirectory(SiteSetting::LOGO_FOLDER);

        $this->restoreAccounts($accounts);

        $this->call('db:seed', ['--class' => SampleDataSeeder::class, '--force' => true]);

        $this->components->info('The sample data is ready. Log in again with your own account.');

        return self::SUCCESS;
    }

    /** Put the accounts back with the same passwords, leaving out any column that no longer exists. */
    private function restoreAccounts(Collection $accounts): void
    {
        $columns = array_flip(Schema::getColumnListing('users'));

        foreach ($accounts as $account) {
            DB::table('users')->insert(array_intersect_key((array) $account, $columns));
        }
    }
}
