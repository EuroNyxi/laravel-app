<?php

namespace App\Enums;

enum AiProvider: string
{
    case Hetzner = 'hetzner';
    case Mistral = 'mistral';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::Hetzner => 'Hetzner Inference',
            self::Mistral => 'Mistral AI',
            self::Custom => 'Other (OpenAI-compatible)',
        };
    }

    /**
     * The default base URL of the provider's OpenAI-compatible API.
     */
    public function baseUrl(): ?string
    {
        return match ($this) {
            self::Hetzner => 'https://inference.hetzner.com/v1',
            self::Mistral => 'https://api.mistral.ai/v1',
            self::Custom => null,
        };
    }
}
