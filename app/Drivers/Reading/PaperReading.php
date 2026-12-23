<?php

namespace App\Drivers\Reading;

/** What a reader found on a paper. */
final readonly class PaperReading
{
    /**
     * @param  bool  $found  false: the photo does not show this paper
     * @param  array<string, string>  $values  every field of the paper; '' where it is blank
     * @param  array<string, string>  $problems  field => missing, unreadable or check
     */
    public function __construct(
        public bool $found,
        public array $values,
        public array $problems,
        public string $model,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}
}
