<?php

namespace App\Jobs;

use App\Drivers\Reading\DriverPapers;
use App\Drivers\Reading\PaperNotRead;
use App\Drivers\Reading\PaperReader;
use App\Enums\ReadingStatus;
use App\Models\DriverReading;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\WithoutRelations;
use Throwable;

/** Reads one photo while the driver waits, on a queue of its own (config/horizon.php). */
#[DeleteWhenMissingModels]
class ReadDriverPaper implements ShouldQueue
{
    use Queueable;

    public const QUEUE = 'papers';

    public int $tries = 2;

    public int $timeout = 110;

    public function __construct(#[WithoutRelations] public DriverReading $reading)
    {
        $this->onQueue(self::QUEUE);
        $this->afterCommit();
    }

    public function handle(PaperReader $reader, DriverPapers $papers): void
    {
        $photo = $this->reading->driver->document($this->reading->document);

        // Photographed again since, or answered already.
        if ($photo?->id !== $this->reading->media_id || $this->reading->status !== ReadingStatus::Queued) {
            return;
        }

        try {
            $papers->received($this->reading, $reader->read($this->reading->document, $photo->getPath(), (string) $photo->mime_type));
        } catch (PaperNotRead $e) {
            if ($e->retry && $this->attempts() < $this->tries) {
                $this->release(3);

                return;
            }

            report($e);
            $papers->notRead($this->reading, mb_substr($e->getMessage(), 0, 190));
        }
    }

    public function failed(?Throwable $e): void
    {
        if ($this->reading->refresh()->status === ReadingStatus::Queued) {
            app(DriverPapers::class)->notRead($this->reading, 'job failed');
        }
    }
}
