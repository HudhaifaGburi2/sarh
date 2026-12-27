<?php

namespace App\Console\Commands;

use App\Support\MissingFiles;
use App\Support\StorageVolume;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Changes nothing, and prints no names of people or files. */
#[Signature('sarh:files {--list : Also the numbers of the records whose files are missing}')]
#[Description('Counts the stored files that are missing on the disk')]
class CheckFiles extends Command
{
    public function handle(): int
    {
        $files = MissingFiles::check();
        $missing = $files->where('missing', true);

        StorageVolume::isMounted()
            ? $this->info('storage/app is a volume.')
            : $this->error('storage/app is NOT a volume: the next release deletes every uploaded file.');

        $this->table(['Kind', 'Stored', 'Missing'], $files->groupBy('kind')->sortKeys()
            ->map(fn ($of, string $kind): array => [$kind, $of->count(), $of->where('missing', true)->count()])->values()->all());

        if ($this->option('list')) {
            foreach ($missing->groupBy('kind')->sortKeys() as $kind => $of) {
                $this->line("{$kind}: ".$of->pluck('id')->unique()->sort()->implode(', '));
            }
        }

        $this->line("{$missing->count()} of {$files->count()} files are missing.");

        return $missing->isEmpty() ? self::SUCCESS : self::FAILURE;
    }
}
