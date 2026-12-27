<?php

namespace App\Customs;

use App\Enums\CustomsPaperKind;
use App\Models\CustomsPaper;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** One paper of a truck's customs file: what we have of it, or that it is missing. */
final readonly class PackItem
{
    /**
     * @param  list<Media>  $files  more than one when it has two sides
     * @param  'order'|'truck'|'trip'|'driver'  $from
     */
    public function __construct(
        public CustomsPaperKind $kind,
        public bool $isWanted,
        public array $files,
        public string $from,
        public ?string $number = null,
        public ?CustomsPaper $paper = null,
        /** No file of it, but we know what it says, such as a certificate the manufacturer wrote on the website. */
        public bool $isKnown = false,
    ) {}

    public function isThere(): bool
    {
        return $this->files !== [] || $this->isKnown;
    }

    public function isMissing(): bool
    {
        return $this->isWanted && ! $this->isThere();
    }

    /** Its name in an address: the kind, and the code of a paper we were given. */
    public function key(): string
    {
        return $this->kind->value.($this->paper ? "-{$this->paper->public_id}" : '');
    }
}
