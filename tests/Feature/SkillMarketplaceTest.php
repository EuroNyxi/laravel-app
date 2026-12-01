<?php

namespace Tests\Feature;

use App\Enums\SkillSource;
use App\Models\InstalledSkill;
use App\Skills\Marketplace\MarketplaceUnavailableException;
use App\Skills\Marketplace\SkillMarketplace;
use App\Skills\SkillValidationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class SkillMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    private string $skillsPath;

    private bool $httpAllowed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skillsPath = sys_get_temp_dir().'/skills-market-'.Str::random(12);
        File::ensureDirectoryExists($this->skillsPath);
        config(['skills.path' => $this->skillsPath]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->skillsPath);

        parent::tearDown();
    }

    /**
     * Fake the marketplace GitHub repository with the given skills.
     *
     * @param  array<string, array<string, string>>  $skills  directory => relative path => contents
     * @param  array<int, string>  $extraTreePaths
     * @param  array<int, string>  $manifestQueue  skill.yml contents served in fetch order
     */
    private function fakeMarketplace(array $skills, array $extraTreePaths = [], array $manifestQueue = []): void
    {
        $this->httpAllowed = true;

        Http::fake(function (Request $request) use ($skills, $extraTreePaths, &$manifestQueue) {
            if (! $this->httpAllowed) {
                throw new \RuntimeException('The marketplace must be served from the cache.');
            }

            $url = $request->url();

            if (str_contains($url, 'api.github.com/')) {
                $tree = [];

                foreach ($skills as $directory => $files) {
                    foreach (array_keys($files) as $relative) {
                        $tree[] = ['path' => $directory.'/'.$relative, 'type' => 'blob'];
                    }
                }

                foreach ($extraTreePaths as $path) {
                    $tree[] = ['path' => $path, 'type' => 'blob'];
                }

                return Http::response(['tree' => $tree]);
            }

            $prefix = 'https://raw.githubusercontent.com/EuroNyxi/skills/main/';
            $path = substr($url, strlen($prefix));
            $slash = (int) strpos($path, '/');
            $directory = substr($path, 0, $slash);
            $relative = substr($path, $slash + 1);

            if ($relative === 'skill.yml' && $manifestQueue !== []) {
                return Http::response(array_shift($manifestQueue));
            }

            if (isset($skills[$directory][$relative])) {
                return Http::response($skills[$directory][$relative]);
            }

            return Http::response('Not Found', 404);
        });
    }

    private function manifest(string $id, string $version = '1.0.0', string $secretsYaml = ''): string
    {
        $secrets = $secretsYaml === '' ? '' : "secrets:\n".$secretsYaml;

        return <<<YAML
schema: 1
id: {$id}
name: "Test Skill {$id}"
version: "{$version}"
description: "A marketplace test skill."
author: "EuroNyxi Test"
license: MIT
instructions:
  default: instructions/main.md
permissions:
  shell: none
  network: []
  mcp: []
requirements:
  euronyxi: ">=0.1"
{$secrets}
YAML;
    }

    private function requiredSecretYaml(): string
    {
        return <<<'YAML'
  - name: test-api-key
    label: "Test API key"
    description: "The API key for the test service."
    required: true
YAML;
    }

    /**
     * @return array<string, string>
     */
    private function skillFiles(string $manifest): array
    {
        return [
            'skill.yml' => $manifest,
            'README.md' => '# Test skill',
            'instructions/main.md' => 'Default instructions.',
        ];
    }

    public function test_catalogue_lists_published_skills(): void
    {
        $this->fakeMarketplace(
            ['test-skill' => $this->skillFiles($this->manifest('test-skill', '1.2.0', $this->requiredSecretYaml()))],
            ['README.md', 'docs/FORMAT.md'],
        );

        $catalogue = app(SkillMarketplace::class)->catalogue();

        $this->assertArrayHasKey('test-skill', $catalogue);
        $this->assertCount(1, $catalogue);

        $entry = $catalogue['test-skill'];

        $this->assertSame('test-skill', $entry->id);
        $this->assertSame('Test Skill test-skill', $entry->name);
        $this->assertSame('1.2.0', $entry->version);
        $this->assertSame('EuroNyxi Test', $entry->author);
        $this->assertCount(1, $entry->secrets);
        $this->assertSame('test-api-key', $entry->secrets[0]->name);
        $this->assertTrue($entry->secrets[0]->required);
    }

    public function test_catalogue_skips_invalid_manifests(): void
    {
        $invalid = str_replace('schema: 1', 'schema: 2', $this->manifest('broken-skill'));

        $this->fakeMarketplace([
            'test-skill' => $this->skillFiles($this->manifest('test-skill')),
            'broken-skill' => $this->skillFiles($invalid),
        ]);

        $catalogue = app(SkillMarketplace::class)->catalogue();

        $this->assertArrayHasKey('test-skill', $catalogue);
        $this->assertArrayNotHasKey('broken-skill', $catalogue);
    }

    public function test_catalogue_is_cached(): void
    {
        $this->fakeMarketplace(['test-skill' => $this->skillFiles($this->manifest('test-skill'))]);

        $marketplace = app(SkillMarketplace::class);

        $this->assertArrayHasKey('test-skill', $marketplace->catalogue());

        // Any HTTP request from here on must fail the test.
        $this->httpAllowed = false;

        $cached = $marketplace->catalogue();

        $this->assertSame('1.0.0', $cached['test-skill']->version);
    }

    public function test_unreachable_marketplace_degrades_to_exception(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        $this->expectException(MarketplaceUnavailableException::class);
        $this->expectExceptionMessage('unreachable');

        app(SkillMarketplace::class)->catalogue();
    }

    public function test_github_rate_limit_is_reported(): void
    {
        Http::fake([
            'api.github.com/*' => Http::response('rate limit exceeded', 403, ['x-ratelimit-remaining' => '0']),
        ]);

        try {
            app(SkillMarketplace::class)->catalogue();
            $this->fail('A MarketplaceUnavailableException was expected.');
        } catch (MarketplaceUnavailableException $exception) {
            $this->assertStringContainsString('rate limit', $exception->getMessage());
        }
    }

    public function test_install_writes_skill_and_records_metadata(): void
    {
        $this->fakeMarketplace(
            ['test-skill' => $this->skillFiles($this->manifest('test-skill', '1.0.0', $this->requiredSecretYaml()))],
        );

        $skill = app(SkillMarketplace::class)->install('test-skill', ['test-api-key' => 'super-secret-value']);

        $this->assertSame($this->skillsPath.'/test-skill', $skill->path);
        $this->assertFileExists($this->skillsPath.'/test-skill/skill.yml');
        $this->assertFileExists($this->skillsPath.'/test-skill/instructions/main.md');
        $this->assertFileDoesNotExist($this->skillsPath.'/.staging');

        $record = InstalledSkill::query()->where('skill_id', 'test-skill')->first();

        $this->assertNotNull($record);
        $this->assertSame(SkillSource::Marketplace, $record->source);
        $this->assertSame('1.0.0', $record->version);
        $this->assertSame(['test-api-key' => 'super-secret-value'], $record->secrets);
        $this->assertStringNotContainsString(
            'super-secret-value',
            (string) \DB::table('installed_skills')->where('skill_id', 'test-skill')->value('secrets')
        );
    }

    public function test_install_requires_declared_secrets(): void
    {
        $this->fakeMarketplace(
            ['test-skill' => $this->skillFiles($this->manifest('test-skill', '1.0.0', $this->requiredSecretYaml()))],
        );

        try {
            app(SkillMarketplace::class)->install('test-skill', []);
            $this->fail('A SkillValidationException was expected.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('Test API key', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($this->skillsPath.'/test-skill/skill.yml');
        $this->assertSame(0, InstalledSkill::query()->count());
        $this->assertFileDoesNotExist($this->skillsPath.'/.staging');
    }

    public function test_failed_install_keeps_existing_installation(): void
    {
        $valid = $this->manifest('test-skill', '1.0.0', $this->requiredSecretYaml());

        // An unquoted "1.0" is parsed as a float and therefore rejected.
        $broken = str_replace('version: "1.0"', 'version: 1.0', $this->manifest('test-skill', '1.0', $this->requiredSecretYaml()));

        // Fetch order: catalogue, first install, second (broken) install.
        $this->fakeMarketplace(
            ['test-skill' => $this->skillFiles($valid)],
            [],
            [$valid, $valid, $broken],
        );

        app(SkillMarketplace::class)->install('test-skill', ['test-api-key' => 'value-one']);

        try {
            app(SkillMarketplace::class)->install('test-skill', ['test-api-key' => 'value-two']);
            $this->fail('A SkillValidationException was expected.');
        } catch (SkillValidationException) {
            // The remote manifest is invalid; the local skill must survive.
        }

        $this->assertStringContainsString(
            'version: "1.0.0"',
            file_get_contents($this->skillsPath.'/test-skill/skill.yml')
        );
        $this->assertSame('1.0.0', InstalledSkill::query()->where('skill_id', 'test-skill')->value('version'));
        $this->assertFileDoesNotExist($this->skillsPath.'/.staging');
    }

    public function test_install_rejects_path_traversal(): void
    {
        $this->fakeMarketplace(['test-skill' => array_merge(
            $this->skillFiles($this->manifest('test-skill')),
            ['../evil.txt' => 'malicious'],
        )]);

        try {
            app(SkillMarketplace::class)->install('test-skill');
            $this->fail('A SkillValidationException was expected.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('invalid file path', $exception->getMessage());
        }

        $this->assertFileDoesNotExist(dirname($this->skillsPath).'/evil.txt');
        $this->assertFileDoesNotExist($this->skillsPath.'/test-skill');
    }

    public function test_update_overwrites_existing_skill(): void
    {
        $v1 = $this->manifest('test-skill', '1.0.0', $this->requiredSecretYaml());
        $v2 = $this->manifest('test-skill', '1.1.0', $this->requiredSecretYaml());

        // Fetch order: catalogue, first install, second install.
        $this->fakeMarketplace(
            ['test-skill' => $this->skillFiles($v1)],
            [],
            [$v1, $v1, $v2],
        );

        app(SkillMarketplace::class)->install('test-skill', ['test-api-key' => 'kept-secret']);
        app(SkillMarketplace::class)->install('test-skill', ['test-api-key' => 'kept-secret']);

        $record = InstalledSkill::query()->where('skill_id', 'test-skill')->first();

        $this->assertSame('1.1.0', $record->version);
        $this->assertSame(['test-api-key' => 'kept-secret'], $record->secrets);
        $this->assertStringContainsString(
            'version: "1.1.0"',
            file_get_contents($this->skillsPath.'/test-skill/skill.yml')
        );
    }
}
