<?php

namespace App\Services;

use App\Enums\AiProvider;
use App\Exceptions\ModelCatalogException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Reads the model catalogue of an OpenAI-compatible inference endpoint
 * (GET {base-url}/models with Bearer authentication).
 */
class ModelCatalogService
{
    /**
     * @return array<int, string>
     *
     * @throws ModelCatalogException
     */
    public function listModels(string $baseUrl, string $apiKey): array
    {
        $url = rtrim($baseUrl, '/').'/models';

        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->withToken($apiKey)
                ->acceptJson()
                ->get($url);
        } catch (ConnectionException $exception) {
            throw new ModelCatalogException(
                'The model endpoint could not be reached: '.$exception->getMessage()
            );
        }

        if ($response->failed()) {
            throw new ModelCatalogException(sprintf(
                'The model endpoint responded with HTTP %d. Please check the base URL and your API key.',
                $response->status()
            ));
        }

        $data = $response->json('data');

        if (! is_array($data)) {
            throw new ModelCatalogException('The model endpoint returned an unexpected response.');
        }

        $models = [];

        foreach ($data as $model) {
            if (is_array($model) && is_string($model['id'] ?? null) && $model['id'] !== '') {
                $models[] = $model['id'];
            }
        }

        $models = array_values(array_unique($models));
        sort($models);

        return $models;
    }

    /**
     * Curated fallback list per provider, offered when the endpoint cannot
     * be reached (offline setup, network restrictions, missing token scope).
     *
     * @return array<int, string>
     */
    public function suggestions(AiProvider $provider): array
    {
        return match ($provider) {
            AiProvider::Hetzner => ['zai-org/GLM-5.3', 'zai-org/GLM-5.3-Flash'],
            AiProvider::Mistral => ['mistral-large-latest', 'mistral-medium-latest', 'mistral-small-latest'],
            AiProvider::Custom => [],
        };
    }
}
