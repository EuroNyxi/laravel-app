<?php

namespace Tests\Feature;

use App\Enums\McpTransport;
use App\Exceptions\McpConnectionException;
use App\Mcp\McpManager;
use App\Models\AgentConfiguration;
use App\Models\AIModel;
use App\Models\ApiKey;
use App\Models\McpServer;
use App\Models\User;
use App\Services\AiChatService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class McpIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private AgentConfiguration $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $model = AIModel::create([
            'name' => 'zai-org/GLM-5.3',
            'display_name' => 'GLM 5.3 (Hetzner Inference)',
            'capabilities' => ['chat', 'tools'],
            'default_config' => [],
            'api_endpoint' => 'https://inference.example.test/v1/chat/completions',
            'is_active' => true,
        ]);

        $this->agent = AgentConfiguration::create([
            'user_id' => $this->user->id,
            'name' => 'Test agent',
            'configuration' => ['description' => 'A helpful assistant.'],
        ]);
        $this->agent->aiModels()->attach($model->id, ['is_default' => true]);

        ApiKey::create([
            'user_id' => $this->user->id,
            'key' => 'test-key',
            'is_active' => true,
        ]);
    }

    private function referenceServer(array $attributes = []): McpServer
    {
        return McpServer::create(array_merge([
            'name' => 'reference',
            'transport' => McpTransport::Stdio,
            'command' => PHP_BINARY,
            'arguments' => [realpath(__DIR__.'/../fixtures/mcp/reference-server.php')],
            'is_enabled' => true,
        ], $attributes));
    }

    public function test_lists_tools_of_a_stdio_reference_server(): void
    {
        $server = $this->referenceServer();

        $tools = $this->app->make(McpManager::class)->listTools($server);

        $this->assertCount(3, $tools);
        $this->assertEqualsCanonicalizing(
            ['reference__add', 'reference__shout', 'reference__fail'],
            array_map(fn ($tool) => $tool->exposedName, $tools),
        );

        $add = collect($tools)->firstWhere('name', 'add');
        $this->assertSame('reference', $add->server);
        $this->assertSame('Adds two integers.', $add->description);
        $this->assertSame('object', $add->inputSchema['type']);
    }

    public function test_calls_a_tool_of_a_stdio_reference_server(): void
    {
        $server = $this->referenceServer();

        $result = $this->app->make(McpManager::class)->callTool($server, 'add', ['a' => 2, 'b' => 3]);

        $this->assertSame('5', $result);
    }

    public function test_tool_errors_become_connection_exceptions(): void
    {
        $server = $this->referenceServer();

        try {
            $this->app->make(McpManager::class)->callTool($server, 'fail', []);
            $this->fail('McpConnectionException was not thrown.');
        } catch (McpConnectionException $exception) {
            $this->assertStringContainsString('reported an error', $exception->getMessage());
        }
    }

    public function test_unreachable_stdio_server_becomes_connection_exception(): void
    {
        $server = $this->referenceServer(['command' => '/nonexistent-euronyxi-binary']);

        $this->expectException(McpConnectionException::class);
        $this->expectExceptionMessage('Could not connect to MCP server "reference"');

        $this->app->make(McpManager::class)->listTools($server);
    }

    public function test_http_transport_failures_become_connection_exceptions(): void
    {
        $server = $this->referenceServer([
            'transport' => McpTransport::Http,
            'command' => null,
            'url' => 'http://127.0.0.1:9/mcp',
        ]);

        $this->expectException(McpConnectionException::class);
        $this->expectExceptionMessage('Could not connect to MCP server "reference"');

        $this->app->make(McpManager::class)->listTools($server);
    }

    public function test_chat_loop_executes_mcp_tool_and_feeds_result_back(): void
    {
        $this->referenceServer();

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
                                    'name' => 'reference__add',
                                    'arguments' => '{"a": 2, "b": 3}',
                                ],
                            ]],
                        ],
                    ]],
                ])
                ->push([
                    'choices' => [[
                        'message' => ['role' => 'assistant', 'content' => 'The sum is 5.'],
                    ]],
                ]),
        ]);

        $service = $this->app->make(AiChatService::class);

        $messages = $service->buildMessages($this->agent, [
            ['role' => 'user', 'content' => 'Add 2 and 3.'],
        ]);

        $deltas = iterator_to_array($service->streamCompletion($this->agent, $this->user, $messages));

        $this->assertSame(['The sum is 5.'], $deltas);

        $requests = Http::recorded();
        $this->assertCount(2, $requests);

        $secondPayload = $requests[1][0]->data();

        $this->assertSame('auto', $secondPayload['tool_choice']);

        $toolMessage = collect($secondPayload['messages'])->firstWhere('role', 'tool');

        $this->assertNotNull($toolMessage);
        $this->assertSame('call-1', $toolMessage['tool_call_id']);
        $this->assertSame('5', $toolMessage['content']);
    }

    public function test_tool_errors_are_fed_back_to_the_model(): void
    {
        $this->referenceServer();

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
                                    'name' => 'reference__fail',
                                    'arguments' => '{}',
                                ],
                            ]],
                        ],
                    ]],
                ])
                ->push([
                    'choices' => [[
                        'message' => ['role' => 'assistant', 'content' => 'The tool failed.'],
                    ]],
                ]),
        ]);

        $service = $this->app->make(AiChatService::class);

        $deltas = iterator_to_array($service->streamCompletion(
            $this->agent,
            $this->user,
            [['role' => 'user', 'content' => 'Fail the tool.']],
        ));

        $this->assertSame(['The tool failed.'], $deltas);

        $requests = Http::recorded();

        $toolMessage = collect($requests[1][0]->data()['messages'])->firstWhere('role', 'tool');

        $this->assertStringContainsString('reported an error', $toolMessage['content']);
    }

    public function test_unreachable_server_is_skipped_and_chat_still_streams(): void
    {
        $this->referenceServer(['command' => '/nonexistent-euronyxi-binary']);

        Http::fake([
            '*' => Http::response(
                "data: {\"choices\":[{\"delta\":{\"content\":\"Hello\"}}]}\n\n".
                "data: [DONE]\n\n",
                200,
                ['Content-Type' => 'text/event-stream'],
            ),
        ]);

        $service = $this->app->make(AiChatService::class);

        $deltas = iterator_to_array($service->streamCompletion(
            $this->agent,
            $this->user,
            [['role' => 'user', 'content' => 'Hello']],
        ));

        $this->assertSame(['Hello'], $deltas);

        Http::assertSent(function ($request) {
            $payload = json_decode($request->body(), true);

            return array_key_exists('tools', $payload) === false;
        });
    }

    public function test_tool_round_limit_is_enforced(): void
    {
        $this->referenceServer();

        Http::fake([
            'inference.example.test/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [[
                            'id' => 'call-loop',
                            'type' => 'function',
                            'function' => [
                                'name' => 'reference__shout',
                                'arguments' => '{"text": "loop"}',
                            ],
                        ]],
                    ],
                ]],
            ]),
        ]);

        $service = $this->app->make(AiChatService::class);

        try {
            iterator_to_array($service->streamCompletion(
                $this->agent,
                $this->user,
                [['role' => 'user', 'content' => 'Loop forever.']],
            ));
            $this->fail('AiProviderException was not thrown.');
        } catch (\App\Exceptions\AiProviderException $exception) {
            $this->assertSame(
                'The AI model exceeded the maximum number of tool calls for one message.',
                $exception->getMessage()
            );
        }

        $this->assertCount(5, Http::recorded());
    }

    public function test_server_names_must_be_lowercase_slugs(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("must be a lowercase slug");

        $this->referenceServer(["name" => "Invalid Name"]);
    }
}
