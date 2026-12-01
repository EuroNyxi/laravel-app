<?php

namespace App\Sandbox;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class DockerProcessRunner implements SandboxProcessRunner
{
    public function run(array $command, int $timeoutSeconds, ?callable $onOutput): ProcessOutcome
    {
        $process = new Process($command);
        $process->setTimeout($timeoutSeconds);

        $output = '';

        try {
            $exitCode = $process->run(function (string $type, string $buffer) use (&$output, $onOutput): void {
                $output .= $buffer;

                if ($onOutput !== null) {
                    $onOutput($buffer);
                }
            });
        } catch (ProcessTimedOutException) {
            return new ProcessOutcome(
                exitCode: 137,
                output: $output,
                timedOut: true,
            );
        }

        return new ProcessOutcome(
            exitCode: $exitCode,
            output: $output,
            timedOut: false,
        );
    }

    public function kill(string $containerName): void
    {
        $process = new Process(['docker', 'kill', $containerName]);
        $process->setTimeout(10);
        $process->run();
    }
}
