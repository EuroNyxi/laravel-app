<?php

namespace App\Skills\Marketplace;

use App\Enums\SkillSource;
use App\Skills\Skill;
use App\Skills\SkillInstaller;
use App\Skills\SkillManifest;
use App\Skills\SkillValidationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Yaml\Yaml;

class SkillMarketplace
{
    public function __construct(
        protected readonly SkillInstaller $installer,
    ) {}

    /**
     * All valid skills published in the marketplace repository, keyed by
     * id. The catalogue is cached for the configured TTL; entries whose
     * manifest does not validate are skipped and not listed.
     *
     * Only plain manifest arrays are written to the cache: object graphs
     * can break when the cache driver serializes them (for example the
     * database or file store), so entries are re-hydrated on every read.
     *
     * @return array<string, MarketplaceEntry>
     *
     * @throws MarketplaceUnavailableException when the repository is unreachable
     */
    public function catalogue(): array
    {
        /** @var array<string, array<string, mixed>> $manifests */
        $manifests = Cache::remember(
            'skills.marketplace.catalogue.v2',
            (int) config('skills.marketplace.cache_ttl', 600),
            fn (): array => $this->fetchCatalogueManifests(),
        );

        $entries = [];

        foreach ($manifests as $directory => $manifest) {
            if (! is_array($manifest)) {
                // Cache entries written by an older format are skipped.
                continue;
            }
            try {
                $entries[$directory] = MarketplaceEntry::fromManifest(
                    SkillManifest::fromArray($manifest, $directory)
                );
            } catch (SkillValidationException) {
                // A schema change between releases can invalidate an
                // entry; it is skipped instead of breaking the catalogue.
            }
        }

        return $entries;
    }

    /**
     * @throws MarketplaceUnavailableException
     */
    public function entry(string $skillId): MarketplaceEntry
    {
        $catalogue = $this->catalogue();

        if (! isset($catalogue[$skillId])) {
            throw new MarketplaceUnavailableException(
                sprintf('Skill "%s" was not found in the marketplace.', $skillId)
            );
        }

        return $catalogue[$skillId];
    }

    /**
     * Install (or update) a marketplace skill into the local installation.
     *
     * @param  array<string, string>  $secrets
     *
     * @throws MarketplaceUnavailableException
     * @throws SkillValidationException
     */
    public function install(string $skillId, array $secrets = []): Skill
    {
        $this->entry($skillId);

        $files = [];

        foreach ($this->skillFilePaths($skillId) as $path) {
            $files[substr($path, strlen($skillId) + 1)] = $this->fetchRaw($path);
        }

        if (! isset($files['skill.yml'])) {
            throw new MarketplaceUnavailableException(
                sprintf('Skill "%s" has no skill.yml manifest in the marketplace.', $skillId)
            );
        }

        return $this->installer->installFromFiles($skillId, $files, SkillSource::Marketplace, $secrets);
    }

    /**
     * Fetch and validate all manifests of the repository.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function fetchCatalogueManifests(): array
    {
        $manifests = [];

        foreach ($this->treePaths() as $path) {
            if (! preg_match('#^([a-z0-9]+(?:-[a-z0-9]+)*)/skill\.yml$#', $path, $matches)) {
                continue;
            }

            $parsed = Yaml::parse($this->fetchRaw($path));

            if (! is_array($parsed)) {
                continue;
            }

            try {
                SkillManifest::fromArray($parsed, $matches[1]);
            } catch (SkillValidationException) {
                // Invalid skills are not listed in the catalogue.
                continue;
            }

            $manifests[$matches[1]] = $parsed;
        }

        ksort($manifests);

        return $manifests;
    }

    /**
     * All blob paths below the given skill directory.
     *
     * @return array<int, string>
     */
    protected function skillFilePaths(string $skillId): array
    {
        $prefix = $skillId.'/';

        $paths = array_values(array_filter(
            $this->treePaths(),
            fn (string $path): bool => str_starts_with($path, $prefix)
                && ! str_ends_with($path, '/'),
        ));

        if ($paths === []) {
            throw new MarketplaceUnavailableException(
                sprintf('Skill "%s" was not found in the marketplace.', $skillId)
            );
        }

        return $paths;
    }

    /**
     * All blob paths of the repository tree.
     *
     * @return array<int, string>
     */
    protected function treePaths(): array
    {
        $response = $this->get(sprintf(
            'https://api.github.com/repos/%s/git/trees/%s?recursive=1',
            $this->repository(),
            $this->branch(),
        ));

        if ($response->failed() || $response->status() === 404) {
            throw new MarketplaceUnavailableException('The skill marketplace is currently unreachable.');
        }

        $tree = $response->json('tree');

        if (! is_array($tree)) {
            throw new MarketplaceUnavailableException('The marketplace repository returned an unexpected response.');
        }

        $paths = [];

        foreach ($tree as $entry) {
            if (is_array($entry) && ($entry['type'] ?? null) === 'blob' && is_string($entry['path'] ?? null)) {
                $paths[] = $entry['path'];
            }
        }

        return $paths;
    }

    protected function fetchRaw(string $path): string
    {
        $response = $this->get(sprintf(
            'https://raw.githubusercontent.com/%s/%s/%s',
            $this->repository(),
            $this->branch(),
            $path,
        ));

        if ($response->failed() || $response->status() === 404) {
            throw new MarketplaceUnavailableException(
                sprintf('Marketplace file "%s" could not be downloaded.', $path)
            );
        }

        return $response->body();
    }

    protected function get(string $url): Response
    {
        try {
            $response = Http::timeout((int) config('skills.marketplace.timeout', 10))
                ->connectTimeout(5)
                ->withHeaders(['Accept' => 'application/vnd.github+json'])
                ->get($url);
        } catch (ConnectionException) {
            throw new MarketplaceUnavailableException('The skill marketplace is currently unreachable.');
        }

        if ($response->status() === 403 && (string) $response->header('x-ratelimit-remaining') === '0') {
            throw new MarketplaceUnavailableException(
                'The GitHub API rate limit was exceeded. Please try again later.'
            );
        }

        return $response;
    }

    protected function repository(): string
    {
        return (string) config('skills.marketplace.repository', 'EuroNyxi/skills');
    }

    protected function branch(): string
    {
        return (string) config('skills.marketplace.branch', 'main');
    }
}
