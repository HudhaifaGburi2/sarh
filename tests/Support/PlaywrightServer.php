<?php

namespace Tests\Support;

use Pest\Browser\Contracts\PlaywrightServer as PlaywrightServerContract;
use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * Starts `playwright run-server` with a stdin that stays open.
 *
 * pest-plugin-browser 5.3 starts the server through Symfony Process with no input,
 * so stdin closes at once; Playwright >= 1.63 exits when stdin closes, and every
 * browser test then fails with "is not running or has stopped unexpectedly".
 * tests/Pest.php swaps this class in. Remove it once the plugin keeps stdin open.
 */
final class PlaywrightServer implements PlaywrightServerContract
{
    private ?Process $process = null;

    private ?InputStream $stdin = null;

    public function __construct(
        private readonly string $directory,
        private readonly string $host,
        private readonly int $port,
    ) {}

    public function start(): void
    {
        if ($this->process?->isRunning()) {
            return;
        }

        $this->stdin = new InputStream;
        $this->process = Process::fromShellCommandline(
            sprintf('exec ./node_modules/.bin/playwright run-server --host %s --port %d', $this->host, $this->port),
            $this->directory,
            null,
            $this->stdin,
            null,
        );
        $this->process->start();
        $this->process->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'Listening on'));

        if (! $this->process->isRunning()) {
            throw new RuntimeException("Playwright did not start. Run `npm ci && npx playwright install chromium`.\n".$this->process->getErrorOutput());
        }
    }

    public function stop(): void
    {
        $this->stdin?->close();
        $this->process?->stop(2.0);
        $this->process = null;
        $this->stdin = null;
    }

    public function url(): string
    {
        if (! $this->process?->isRunning()) {
            throw new RuntimeException('The Playwright server is not running: '.$this->process?->getErrorOutput());
        }

        return sprintf('%s:%d', $this->host, $this->port);
    }
}
