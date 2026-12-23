<?php

namespace App\Support;

use App\Enums\Refusal;
use DomainException;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;

/**
 * A business rule said no. Actions throw it instead of an HTTP error, so each door can answer
 * in its own way: the API with 409 and the reason, the admin with a notice, the bot with a
 * message. Not a fault, so it is never reported.
 */
final class Refused extends DomainException implements ShouldntReport
{
    /** @param array<string, string|int> $with values for the text */
    public function __construct(public readonly Refusal $reason, public readonly array $with = [])
    {
        parent::__construct($this->text());
    }

    /** For the person it concerns, in their language. */
    public function text(?string $locale = null): string
    {
        return __("refusals.{$this->reason->value}", $this->with, $locale);
    }

    /** The same reason, said to staff about the driver. */
    public function forStaff(): string
    {
        $key = "refusals.staff.{$this->reason->value}";

        return trans()->has($key) ? __($key, $this->with) : $this->text();
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->text(), 'reason' => $this->reason->value], 409);
    }
}
