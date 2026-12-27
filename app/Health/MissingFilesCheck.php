<?php

namespace App\Health;

use App\Support\MissingFiles;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

/** Files the database knows but the disk has not. Only a line on the dashboard: without a message it is not mailed every hour. */
final class MissingFilesCheck extends Check
{
    public function run(): Result
    {
        $missing = MissingFiles::check()->where('missing', true)->count();

        return $missing === 0
            ? Result::make()->ok()
            : Result::make()->warning()->shortSummary("{$missing} missing. Run php artisan sarh:files --list.");
    }
}
