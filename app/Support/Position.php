<?php

namespace App\Support;

/** Where a phone was when its owner pressed a button. */
final readonly class Position
{
    public function __construct(public float $latitude, public float $longitude, public ?int $accuracy = null) {}
}
