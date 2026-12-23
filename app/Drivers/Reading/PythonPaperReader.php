<?php

namespace App\Drivers\Reading;

use App\Enums\DriverDocument;
use Illuminate\Support\Facades\Process;
use Throwable;

/** Runs reader/ (Python and Pydantic) once per photo. See reader/README.md. */
final class PythonPaperReader implements PaperReader
{
    public function isReady(): bool
    {
        return filled(config('sarh.reading.key'));
    }

    public function read(DriverDocument $paper, string $path, string $mimeType): PaperReading
    {
        $timeout = (int) config('sarh.reading.timeout');

        try {
            $result = Process::path(base_path('reader'))
                ->env(['ANTHROPIC_API_KEY' => (string) config('sarh.reading.key'), 'PYTHONDONTWRITEBYTECODE' => '1'])
                ->timeout(2 * $timeout + 10)
                ->input((string) json_encode([
                    'paper' => $paper->value,
                    'photo' => $path,
                    'media_type' => $mimeType,
                    'provider' => config('sarh.reading.provider'),
                    'model' => config('sarh.reading.model'),
                    'timeout' => $timeout,
                ]))
                ->run([(string) config('sarh.reading.python'), '-m', 'sarh_reader']);
        } catch (Throwable $e) {
            // Not the original: its message holds the command and what it printed.
            throw new PaperNotRead('reader did not finish: '.$e::class, retry: true);
        }

        $answer = json_decode($result->output(), true);

        if (! is_array($answer) || ! isset($answer['ok'])) {
            // What Python printed is left out: it can hold values from the paper.
            throw new PaperNotRead('reader failed with exit code '.$result->exitCode());
        }

        if (! $answer['ok']) {
            throw new PaperNotRead((string) $answer['reason'], (bool) $answer['retry']);
        }

        return new PaperReading($answer['found'], $answer['values'], $answer['problems'], $answer['model'], $answer['input_tokens'], $answer['output_tokens']);
    }
}
