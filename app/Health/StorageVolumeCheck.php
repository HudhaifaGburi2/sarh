<?php

namespace App\Health;

use App\Support\StorageVolume;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

/** Fails, and is mailed, while uploaded files would be lost with the next release. */
final class StorageVolumeCheck extends Check
{
    public function run(): Result
    {
        return StorageVolume::isMissing()
            ? Result::make()->failed('storage/app is not a volume: the next release deletes every uploaded file. Add it in Coolify before anything else (runbook 1.3).')
            : Result::make()->ok();
    }
}
