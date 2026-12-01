<?php

namespace App\Sandbox;

/**
 * Abstraction over the actual process execution, so the sandbox
 * manager can be tested without a Docker daemon.
 */
interface SandboxProcessRunner
{
    /**
     * Run a command and return its outcome. Output (stdout and stderr)
     * is passed to the callback in chunks as it arrives.
     *
     * @param  array<int, string>  $command
     * @param  callable(string): void|null  $onOutput
     */
    public function run(array $command, int $timeoutSeconds, ?callable $onOutput): ProcessOutcome;

    /**
     * Forcefully terminate the container with the given name.
     */
    public function kill(string $containerName): void;
}
