<?php

namespace Tests\Feature;

use App\Enums\AiProvider;
use App\Exceptions\ModelCatalogException;
use App\Services\ModelCatalogService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ModelCatalogServiceTest extends TestCase
{
    private ModelCatalogService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(ModelCatalogService::class);
    }

    public function test_lists_sorted_and_deduplicated_model_ids(): void
    {
        Http::fake([
            'inference.example.com/v1/models' => Http::response([
                'data' => [
                    ['id' => 'b-model'],
                    ['id' => 'a-model'],
                    ['id' => 'a-model'],
                    ['not-an-id' => true],
                    'garbage',
                ],
            ]),
        ]);

        $models = $this->service->listModels('https://inference.example.com/v1', 'token');

        $this->assertSame(['a-model', 'b-model'], $models);
    }

    public function test_http_errors_are_reported_with_the_status_code(): void
    {
        Http::fake([
            'inference.example.com/v1/models' => Http::response([], 403),
        ]);

        try {
            $this->service->listModels('https://inference.example.com/v1', 'token');
            $this->fail('A ModelCatalogException was expected.');
        } catch (ModelCatalogException $exception) {
            $this->assertStringContainsString('403', $exception->getMessage());
        }
    }

    public function test_unexpected_payloads_are_reported(): void
    {
        Http::fake([
            'inference.example.com/v1/models' => Http::response(['data' => 'not-a-list']),
        ]);

        $this->expectException(ModelCatalogException::class);

        $this->service->listModels('https://inference.example.com/v1', 'token');
    }

    public function test_connection_problems_are_reported(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('Connection refused');
        });

        try {
            $this->service->listModels('https://inference.example.com/v1', 'token');
            $this->fail('A ModelCatalogException was expected.');
        } catch (ModelCatalogException $exception) {
            $this->assertStringContainsString('Connection refused', $exception->getMessage());
        }
    }

    public function test_suggestions_are_offered_per_provider(): void
    {
        $this->assertContains('zai-org/GLM-5.3', $this->service->suggestions(AiProvider::Hetzner));
        $this->assertContains('mistral-large-latest', $this->service->suggestions(AiProvider::Mistral));
        $this->assertSame([], $this->service->suggestions(AiProvider::Custom));
    }
}
