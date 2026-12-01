<?php

namespace App\Sandbox;

/**
 * Raw outcome of a sandbox process, as reported by the process runner.
 */
final class ProcessOutcome
{
    public function __construct(
        public readonly int $exitCode,
        public readonly string $output,
        public readonly bool $timedOut,
    ) {}
}
