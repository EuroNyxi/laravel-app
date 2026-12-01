<?php

namespace App\Skills\Marketplace;

use App\Skills\SkillManifest;
use App\Skills\SkillSecret;

final class MarketplaceEntry
{
    /**
     * @param  array<int, string>  $tags
     * @param  array<int, SkillSecret>  $secrets
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $version,
        public readonly string $description,
        public readonly string $author,
        public readonly array $tags,
        public readonly array $secrets,
    ) {}

    public static function fromManifest(SkillManifest $manifest): self
    {
        return new self(
            id: $manifest->id,
            name: $manifest->name,
            version: $manifest->version,
            description: $manifest->description,
            author: $manifest->author,
            tags: $manifest->tags,
            secrets: $manifest->secrets,
        );
    }
}
