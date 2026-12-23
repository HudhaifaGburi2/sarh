<?php

namespace App\Jobs;

use App\Drivers\Reading\PaperNotRead;
use App\Drivers\Reading\PaperReader;
use App\Enums\ReadingStatus;
use App\Models\ShipmentPaper;
use App\Shipments\Papers\TripPapers;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\WithoutRelations;
use Throwable;

/** Reads one photo of a trip's paper. The driver does not wait for it. */
#[DeleteWhenMissingModels]
class ReadShipmentPaper implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 110;

    public function __construct(#[WithoutRelations] public ShipmentPaper $paper)
    {
        $this->onQueue(ReadDriverPaper::QUEUE);
        $this->afterCommit();
    }

    public function handle(PaperReader $reader, TripPapers $papers): void
    {
        $photo = $this->paper->photo();

        if (! $photo || $this->paper->status !== ReadingStatus::Queued) {
            return;
        }

        try {
            $answer = $reader->read($this->paper->kind, $photo->getPath(), (string) $photo->mime_type);
        } catch (PaperNotRead $e) {
            if ($e->retry && $this->attempts() < $this->tries) {
                $this->release(3);

                return;
            }

            report($e);
            $papers->notRead($this->paper, mb_substr($e->getMessage(), 0, 190));

            return;
        }

        $papers->received($this->paper, $answer);
    }

    public function failed(?Throwable $e): void
    {
        if ($this->paper->refresh()->status === ReadingStatus::Queued) {
            app(TripPapers::class)->notRead($this->paper, 'job failed');
        }
    }
}
