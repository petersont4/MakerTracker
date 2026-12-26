<?php

namespace App\Support;

/** Tells a test copy of the site apart from the real one. Set with APP_ENV in the .env file. */
class Environment
{
    /**
     * Whether the data here is only for testing, so it may be wiped and replaced with sample data.
     *
     * Any other value, also a misspelled one, counts as the real site.
     */
    public static function isForTesting(): bool
    {
        return app()->environment(['local', 'dev', 'testing']);
    }
}
