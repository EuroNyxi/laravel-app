<?php

namespace App\Sandbox;

/**
 * Result of one sandboxed shell execution.
 */
final class SandboxResult
{
    public function __construct(
        public readonly int $exitCode,
        public readonly string $output,
        public readonly bool $timedOut,
    ) {}
}
