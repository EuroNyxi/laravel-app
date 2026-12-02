<?php

namespace Tests\Feature;

use App\Enums\McpTransport;
use App\Models\AgentConfiguration;
use App\Models\AIModel;
use App\Models\ApiKey;
use App\Models\McpServer;
use App\Models\User;
use App\Sandbox\ProcessOutcome;
use App\Sandbox\SandboxManager;
use App\Sandbox\SandboxProcessRunner;
use App\Services\AiChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class SandboxTest extends TestCase
{
    use RefreshDatabase;

    private FakeSandboxRunner $runner;

    private AIModel $model;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $this->model = AIModel::create([
            'name' => 'zai-org/GLM-5.3',
            'display_name' => 'GLM 5.3 (Hetzner Inference)',
            'capabilities' => ['chat', 'tools'],
            'default_config' => [],
            'api_endpoint' => 'https://inference.example.test/v1/chat/completions',
            'is_active' => true,
        ]);

        $this->runner = new FakeSandboxRunner;
        $this->app->instance(SandboxProcessRunner::class, $this->runner);
    }

    private function agent(array $configuration = []): AgentConfiguration
    {
        $agent = AgentConfiguration::create([
            'user_id' => $this->user->id,
            'name' => 'Test agent',
            'configuration' => array_merge(['description' => 'A helpful assistant.'], $configuration),
        ]);
        $agent->aiModels()->attach($this->model->id, ['is_default' => true]);

        ApiKey::create([
            'user_id' => $this->user->id,
            'key' => 'test-key',
            'is_active' => true,
        ]);

        return $agent;
    }

    private User $user;

    /**
     * Value following the given flag in the argument vector.
     */
    private function flagValue(array $command, string $flag): string
    {
        $index = array_search($flag, $command, true);

        $this->assertNotFalse($index, 'Flag '.$flag.' is missing.');

        return $command[$index + 1];
    }

    /**
     * @param  array<int, string>  $command
     */
    private function flagCount(array $command, string $flag): int
    {
        return count(array_keys($command, $flag, true));
    }

    private function flagValueAt(array $command, string $flag, int $occurrence): string
    {
        $indices = array_keys($command, $flag, true);

        $this->assertCount($occurrence + 1, $indices, 'Flag '.$flag.' does not occur '.($occurrence + 1).' times.');
        $this->assertArrayHasKey($occurrence, $indices);

        return $command[$indices[$occurrence] + 1];
    }

    public function test_shell_tool_is_exposed_when_agent_and_global_switch_enable_it(): void
    {
        config(['sandbox.enabled' => true]);

        $agent = $this->agent(['shell' => true]);

        $tools = $this->app->make(AiChatService::class)->collectTools($agent);

        $shell = collect($tools)->firstWhere(fn (array $tool) => $tool['function']['name'] === 'shell');

        $this->assertNotNull($shell);
        $this->assertSame('function', $shell['type']);
        $this->assertSame(['command'], $shell['function']['parameters']['required']);
    }

    public function test_shell_tool_is_hidden_without_the_agent_flag_or_the_global_switch(): void
    {
        config(['sandbox.enabled' => true]);
        $agentWithoutFlag = $this->agent();

        config(['sandbox.enabled' => false]);
        $agentWithFlag = $this->agent(['shell' => true]);

        $service = $this->app->make(AiChatService::class);

        $this->assertNull(collect($service->collectTools($agentWithoutFlag))->firstWhere(
            fn (array $tool) => $tool['function']['name'] === 'shell'
        ));
        $this->assertNull(collect($service->collectTools($agentWithFlag))->firstWhere(
            fn (array $tool) => $tool['function']['name'] === 'shell'
        ));
    }

    public function test_docker_command_is_built_with_isolation_and_resource_flags(): void
    {
        config([
            'sandbox.enabled' => true,
            'sandbox.image' => 'alpine:3.21',
            'sandbox.network' => 'none',
            'sandbox.memory_limit' => '256m',
            'sandbox.cpu_limit' => '0.5',
            'sandbox.pids_limit' => 64,
        ]);

        $manager = $this->app->make(SandboxManager::class);

        $workspaceDir = sys_get_temp_dir().'/sandbox-flag-test-'.Str::random(8);
        mkdir($workspaceDir, 0770, true);

        $command = $manager->buildCommand('euronyxi-sandbox-test', $workspaceDir, 'whoami && ls -la');

        $this->assertSame('docker', $command[0]);
        $this->assertSame('run', $command[1]);
        $this->assertContains('--rm', $command);
        $this->assertSame('euronyxi-sandbox-test', $this->flagValue($command, '--name'));
        $this->assertSame('none', $this->flagValue($command, '--network'));
        $this->assertSame('256m', $this->flagValue($command, '--memory'));
        $this->assertSame('0.5', $this->flagValue($command, '--cpus'));
        $this->assertSame('64', $this->flagValue($command, '--pids-limit'));
        $this->assertSame('ALL', $this->flagValue($command, '--cap-drop'));
        $this->assertSame('no-new-privileges', $this->flagValue($command, '--security-opt'));
        $this->assertContains('--read-only', $command);
        $this->assertSame('/tmp:rw,noexec,nosuid,size=64m', $this->flagValue($command, '--tmpfs'));
        $this->assertSame($workspaceDir.':/workspace', $this->flagValue($command, '--volume'));
        $this->assertSame(fileowner($workspaceDir).':'.filegroup($workspaceDir), $this->flagValue($command, '--user'));
        $this->assertSame('/workspace', $this->flagValue($command, '--workdir'));

        $this->assertSame('alpine:3.21', $command[count($command) - 4]);
        $this->assertSame('sh', $command[count($command) - 3]);
        $this->assertSame('-c', $command[count($command) - 2]);
        $this->assertSame('whoami && ls -la', $command[count($command) - 1]);
    }

    public function test_workspace_is_isolated_per_agent_configuration(): void
    {
        config(['sandbox.enabled' => true]);
        $this->runner->nextOutcome = new ProcessOutcome(0, '', false);

        $manager = $this->app->make(SandboxManager::class);

        $agentA = $this->agent(['shell' => true]);
        $agentB = $this->agent(['shell' => true]);

        $pathA = $manager->workspacePath($agentA);
        $pathB = $manager->workspacePath($agentB);

        $this->assertStringEndsWith('agent-'.$agentA->id, $pathA);
        $this->assertStringEndsWith('agent-'.$agentB->id, $pathB);
        $this->assertNotSame($pathA, $pathB);

        $manager->execute($agentA, 'echo hi');

        $this->assertDirectoryExists($pathA);
        $this->assertDirectoryDoesNotExist($pathB);

        $volume = $this->flagValue($this->runner->commands[0], '--volume');
        $this->assertSame(fileowner($pathA).':'.filegroup($pathA), $this->flagValue($this->runner->commands[0], '--user'));
        $this->assertStringStartsWith($pathA.':/workspace', $volume);
    }

    public function test_execute_returns_output_and_exit_code(): void
    {
        config(['sandbox.enabled' => true]);
        $this->runner->nextOutcome = new ProcessOutcome(0, "Hello from the sandbox\n", false);

        $agent = $this->agent(['shell' => true]);

        $result = $this->app->make(SandboxManager::class)->execute($agent, 'echo "Hello from the sandbox"');

        $this->assertSame(0, $result->exitCode);
        $this->assertSame("Hello from the sandbox\n", $result->output);
        $this->assertFalse($result->timedOut);
        $this->assertCount(1, $this->runner->commands);
        $this->assertSame(60, $this->runner->lastTimeout);
    }

    public function test_long_output_is_truncated(): void
    {
        config(['sandbox.enabled' => true, 'sandbox.max_output_chars' => 10]);
        $this->runner->nextOutcome = new ProcessOutcome(0, str_repeat('x', 50), false);

        $agent = $this->agent(['shell' => true]);

        $result = $this->app->make(SandboxManager::class)->execute($agent, 'yes x');

        $this->assertSame(10 + 3, strlen($result->output));
        $this->assertStringEndsWith('...', $result->output);
    }

    public function test_timeout_kills_the_container_and_is_reported(): void
    {
        config(['sandbox.enabled' => true]);
        $this->runner->nextOutcome = new ProcessOutcome(137, 'partial output', true);

        $agent = $this->agent(['shell' => true]);

        $result = $this->app->make(SandboxManager::class)->execute($agent, 'sleep 600');

        $this->assertTrue($result->timedOut);
        $this->assertSame(137, $result->exitCode);

        $this->assertNotNull($this->runner->killed);
        $this->assertSame($this->flagValue($this->runner->commands[0], '--name'), $this->runner->killed);
    }

    public function test_docker_command_mounts_the_host_timezone_database_when_available(): void
    {
        $zoneinfo = sys_get_temp_dir().'/sandbox-zoneinfo-'.Str::random(8);
        mkdir($zoneinfo, 0777, true);

        config([
            'sandbox.mount_zoneinfo' => true,
            'sandbox.zoneinfo_path' => $zoneinfo,
        ]);

        $manager = $this->app->make(SandboxManager::class);

        $workspaceDir = sys_get_temp_dir().'/sandbox-zone-test-'.Str::random(8);
        mkdir($workspaceDir, 0770, true);

        $command = $manager->buildCommand('euronyxi-sandbox-test', $workspaceDir, 'date');

        $this->assertSame($zoneinfo.':/usr/share/zoneinfo:ro', $this->flagValueAt($command, '--volume', 1));
        $this->assertSame(2, $this->flagCount($command, '--volume'));

        rmdir($zoneinfo);
        rmdir($workspaceDir);
    }

    public function test_docker_command_omits_the_timezone_mount_when_disabled(): void
    {
        config(['sandbox.mount_zoneinfo' => false]);

        $manager = $this->app->make(SandboxManager::class);

        $workspaceDir = sys_get_temp_dir().'/sandbox-zone-off-'.Str::random(8);
        mkdir($workspaceDir, 0770, true);

        $command = $manager->buildCommand('euronyxi-sandbox-test', $workspaceDir, 'date');

        $this->assertSame(1, $this->flagCount($command, '--volume'));

        rmdir($workspaceDir);
    }

    public function test_docker_command_omits_the_timezone_mount_when_the_host_has_none(): void
    {
        config([
            'sandbox.mount_zoneinfo' => true,
            'sandbox.zoneinfo_path' => '/nonexistent-zoneinfo',
        ]);

        $manager = $this->app->make(SandboxManager::class);

        $workspaceDir = sys_get_temp_dir().'/sandbox-zone-none-'.Str::random(8);
        mkdir($workspaceDir, 0770, true);

        $command = $manager->buildCommand('euronyxi-sandbox-test', $workspaceDir, 'date');

        $this->assertSame(1, $this->flagCount($command, '--volume'));

        rmdir($workspaceDir);
    }

    public function test_chat_loop_runs_shell_commands_and_feeds_the_result_back(): void
    {
        config(['sandbox.enabled' => true]);
        $this->runner->nextOutcome = new ProcessOutcome(0, "Linux sandbox 6.1.0\n", false);

        $agent = $this->agent(['shell' => true]);

        Http::fake([
            'inference.example.test/*' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [[
                                'id' => 'call-1',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'shell',
                                    'arguments' => '{"command": "uname -a"}',
                                ],
                            ]],
                        ],
                    ]],
                ])
                ->push([
                    'choices' => [[
                        'message' => ['role' => 'assistant', 'content' => 'You are on Linux.'],
                    ]],
                ]),
        ]);

        $service = $this->app->make(AiChatService::class);

        $deltas = iterator_to_array($service->streamCompletion(
            $agent,
            $this->user,
            [['role' => 'user', 'content' => 'What kernel am I on?']],
        ));

        $this->assertSame(['You are on Linux.'], $deltas);

        $this->assertSame('uname -a', $this->runner->commands[0][count($this->runner->commands[0]) - 1]);

        $requests = Http::recorded();
        $toolMessage = collect($requests[1][0]->data()['messages'])->firstWhere('role', 'tool');

        $this->assertNotNull($toolMessage);
        $this->assertSame('call-1', $toolMessage['tool_call_id']);
        $this->assertStringContainsString('exit code 0', $toolMessage['content']);
        $this->assertStringContainsString('Linux sandbox 6.1.0', $toolMessage['content']);
    }

    public function test_shell_tool_calls_are_rejected_without_the_shell_flag(): void
    {
        config(['sandbox.enabled' => true]);

        // shell is not enabled for this agent, but another tool (MCP) keeps
        // the tool loop active so the model can attempt the call.
        $agent = $this->agent();

        McpServer::create([
            'name' => 'reference',
            'transport' => McpTransport::Stdio,
            'command' => PHP_BINARY,
            'arguments' => [realpath(__DIR__.'/../fixtures/mcp/reference-server.php')],
            'is_enabled' => true,
        ]);

        Http::fake([
            'inference.example.test/*' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => [
                            'role' => 'assistant',
                            'content' => null,
                            'tool_calls' => [[
                                'id' => 'call-1',
                                'type' => 'function',
                                'function' => [
                                    'name' => 'shell',
                                    'arguments' => '{"command": "rm -rf /"}',
                                ],
                            ]],
                        ],
                    ]],
                ])
                ->push([
                    'choices' => [[
                        'message' => ['role' => 'assistant', 'content' => 'I cannot run commands.'],
                    ]],
                ]),
        ]);

        $service = $this->app->make(AiChatService::class);

        $deltas = iterator_to_array($service->streamCompletion(
            $agent,
            $this->user,
            [['role' => 'user', 'content' => 'Delete everything.']],
        ));

        $this->assertSame(['I cannot run commands.'], $deltas);

        // nothing was executed in the sandbox
        $this->assertSame([], $this->runner->commands);

        $requests = Http::recorded();
        $toolMessage = collect($requests[1][0]->data()['messages'])->firstWhere('role', 'tool');

        $this->assertSame('Shell execution is not enabled for this agent.', $toolMessage['content']);
    }
}

class FakeSandboxRunner implements SandboxProcessRunner
{
    /**
     * @var array<int, array<int, string>>
     */
    public array $commands = [];

    public int $lastTimeout = 0;

    public ?string $killed = null;

    public ?ProcessOutcome $nextOutcome = null;

    public function run(array $command, int $timeoutSeconds, ?callable $onOutput): ProcessOutcome
    {
        $this->commands[] = $command;
        $this->lastTimeout = $timeoutSeconds;

        return $this->nextOutcome ?? new ProcessOutcome(0, '', false);
    }

    public function kill(string $containerName): void
    {
        $this->killed = $containerName;
    }
}
