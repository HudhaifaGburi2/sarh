<?php

namespace App\Support;

use App\Enums\Source;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Who does something, through which door, and when. $key is the action's own id, made by
 * whoever sends it: the same key twice is done once (App\Support\Once).
 */
final readonly class Origin
{
    /** A phone that was offline sends its steps later; anything older is a mistake in its clock. */
    private const OLDEST_DAYS = 14;

    public CarbonImmutable $at;

    public function __construct(public ?User $user, public Source $source, public ?string $key = null, ?CarbonInterface $at = null)
    {
        $now = CarbonImmutable::now();
        $at = $at ? CarbonImmutable::instance($at) : $now;
        $this->at = $at->isAfter($now) || $at->isBefore($now->subDays(self::OLDEST_DAYS)) ? $now : $at;
    }

    /** The same, but no earlier than $time: a trip's steps follow each other, whatever a phone's clock says. */
    public function notBefore(CarbonInterface $time): self
    {
        return $this->at->isBefore($time) ? new self($this->user, $this->source, $this->key, $time) : $this;
    }

    /** For a step that belongs to a bigger action, which already holds the key. */
    public function step(?CarbonInterface $at = null): self
    {
        return new self($this->user, $this->source, null, $at ?? $this->at);
    }

    public static function staff(User $user, ?string $key = null): self
    {
        return new self($user, Source::Admin, $key);
    }

    public static function system(): self
    {
        return new self(null, Source::System);
    }

    public function isStaff(): bool
    {
        return $this->source === Source::Admin;
    }
}
