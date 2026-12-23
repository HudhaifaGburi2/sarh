<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** Customs clearance, edited in the admin (Settings › Customs). A change counts for files opened from now on. */
class CustomsSettings extends Settings
{
    /** @var string[] the papers a truck's file should have, as App\Enums\CustomsPaperKind values */
    public array $papers;

    /** What clearing one truck cost before we did it ourselves, in USD; null until it is known. */
    public ?string $usual_usd;

    /** Who gets new files; null = we clear them ourselves. */
    public ?int $broker_id;

    public static function group(): string
    {
        return 'customs';
    }
}
