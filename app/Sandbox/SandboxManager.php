<?php

namespace App\Sandbox;

use App\Models\AgentConfiguration;
use Illuminate\Support\Str;

class SandboxManager
{
    public function __construct(
        private readonly SandboxProcessRunner $runner,
    ) {}

    /**
     * Whether the shell tool may be used by this agent: the global
     * sandbox switch must be on and the agent configuration must
     * explicitly enable it (configuration.shell = true).
     */
    public function shellEnabledFor(AgentConfiguration $agentConfiguration): bool
    {
        return config('sandbox.enabled') === true
            && data_get($agentConfiguration->configuration, 'shell') === true;
    }

    /**
     * Run a shell command for this agent inside the sandbox container
     * and return its result.
     */
    public function execute(AgentConfiguration $agentConfiguration, string $command): SandboxResult
    {
        $containerName = 'euronyxi-sandbox-'.Str::uuid()->toString();
        $workspace = $this->ensureWorkspace($agentConfiguration);

        $outcome = $this->runner->run(
            $this->buildCommand($containerName, $workspace, $command),
            (int) config('sandbox.timeout_seconds'),
            null,
        );

        if ($outcome->timedOut) {
            $this->runner->kill($containerName);
        }

        return new SandboxResult(
            exitCode: $outcome->exitCode,
            output: Str::limit($outcome->output, (int) config('sandbox.max_output_chars')),
            timedOut: $outcome->timedOut,
        );
    }

    /**
     * Persistent workspace directory of this agent, mounted read-write
     * into the sandbox container at /workspace.
     */
    public function workspacePath(AgentConfiguration $agentConfiguration): string
    {
        $base = (string) config('sandbox.workspace_base_path');

        // An empty SANDBOX_WORKSPACE_BASE_PATH (the .env.example default)
        // means "use the app storage path".
        if ($base === '') {
            $base = storage_path('app/sandboxes');
        }

        return rtrim($base, '/').'/agent-'.$agentConfiguration->id;
    }

    /**
     * The Docker command (as argument vector, never through a shell)
     * that runs the given command in an isolated container.
     *
     * @return array<int, string>
     */
    public function buildCommand(string $containerName, string $workspace, string $command): array
    {
        $docker = [
            'docker',
            'run',
            '--rm',
            '--name',
            $containerName,
            '--network',
            (string) config('sandbox.network'),
            '--memory',
            (string) config('sandbox.memory_limit'),
            '--cpus',
            (string) config('sandbox.cpu_limit'),
            '--pids-limit',
            (string) config('sandbox.pids_limit'),
            '--cap-drop',
            'ALL',
            '--security-opt',
            'no-new-privileges',
            '--read-only',
            '--tmpfs',
            '/tmp:rw,noexec,nosuid,size=64m',
            '--user',
            $this->workspaceUser($workspace),
            '--volume',
            $workspace.':/workspace',
        ];

        if ($zoneinfoVolume = $this->zoneinfoVolume()) {
            $docker[] = '--volume';
            $docker[] = $zoneinfoVolume;
        }

        $docker[] = '--workdir';
        $docker[] = '/workspace';
        $docker[] = (string) config('sandbox.image');
        $docker[] = 'sh';
        $docker[] = '-c';
        $docker[] = $command;

        return $docker;
    }

    /**
     * The read-only mount of the host timezone database, so TZ-aware
     * commands work inside the sandbox: the default alpine image ships
     * without tzdata and the sandbox has no network to install it.
     */
    private function zoneinfoVolume(): ?string
    {
        if (config('sandbox.mount_zoneinfo') !== true) {
            return null;
        }

        $path = (string) config('sandbox.zoneinfo_path');

        if ($path === '' || ! is_dir($path)) {
            return null;
        }

        return $path.':/usr/share/zoneinfo:ro';
    }

    /**
     * The uid:gid the sandbox runs as: the owner of the workspace
     * directory. With all capabilities dropped the sandboxed process
     * cannot bypass file permissions, so it must run as a user that
     * owns the workspace on its own.
     */
    private function workspaceUser(string $workspace): string
    {
        $uid = fileowner($workspace);
        $gid = filegroup($workspace);

        if ($uid === false || $gid === false) {
            return '0:0';
        }

        return $uid.':'.$gid;
    }

    private function ensureWorkspace(AgentConfiguration $agentConfiguration): string
    {
        $path = $this->workspacePath($agentConfiguration);

        if (! is_dir($path)) {
            mkdir($path, 0770, true);
        }

        return $path;
    }
}
