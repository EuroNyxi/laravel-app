<?php

namespace Database\Seeders;

use App\Models\AIModel;
use Illuminate\Database\Seeder;

class AIModelSeeder extends Seeder
{
    /**
     * Seed the default, EU-hosted AI models.
     */
    public function run(): void
    {
        $models = [
            [
                'name' => 'zai-org/GLM-5.3',
                'display_name' => 'GLM 5.3 (Hetzner Inference)',
                'capabilities' => ['chat', 'tools'],
                'default_config' => [],
                'api_endpoint' => 'https://inference.hetzner.com/v1/chat/completions',
                'is_active' => true,
            ],
            [
                'name' => 'zai-org/GLM-5.3-Flash',
                'display_name' => 'GLM 5.3 Flash (Hetzner Inference)',
                'capabilities' => ['chat', 'tools', 'vision'],
                'default_config' => [],
                'api_endpoint' => 'https://inference.hetzner.com/v1/chat/completions',
                'is_active' => true,
            ],
            [
                'name' => 'mistral-large-latest',
                'display_name' => 'Mistral Large (Mistral AI)',
                'capabilities' => ['chat', 'tools'],
                'default_config' => [],
                'api_endpoint' => 'https://api.mistral.ai/v1/chat/completions',
                'is_active' => true,
            ],
        ];

        foreach ($models as $model) {
            AIModel::query()->updateOrCreate(
                ['name' => $model['name']],
                $model
            );
        }
    }
}
