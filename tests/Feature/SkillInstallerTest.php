<?php

namespace Tests\Feature;

use App\Enums\SkillSource;
use App\Models\AgentConfiguration;
use App\Models\InstalledSkill;
use App\Models\User;
use App\Skills\SkillInstaller;
use App\Skills\SkillValidationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class SkillInstallerTest extends TestCase
{
    use RefreshDatabase;

    private string $skillsPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skillsPath = sys_get_temp_dir().'/skills-inst-'.Str::random(12);
        File::ensureDirectoryExists($this->skillsPath);
        config(['skills.path' => $this->skillsPath]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->skillsPath);

        parent::tearDown();
    }

    private function manifest(string $id = 'test-skill', string $version = '1.0.0'): string
    {
        return <<<YAML
schema: 1
id: {$id}
name: "Test Skill"
version: "{$version}"
description: "An installer test skill."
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
YAML;
    }

    /**
     * @return array<string, string>
     */
    private function skillFiles(array $overrides = []): array
    {
        return array_merge([
            'skill.yml' => $this->manifest(),
            'README.md' => '# Test skill',
            'instructions/main.md' => 'Default instructions.',
        ], $overrides);
    }

    public function test_installs_a_valid_skill_from_files(): void
    {
        $skill = app(SkillInstaller::class)->installFromFiles(
            'test-skill',
            $this->skillFiles(),
            SkillSource::Marketplace,
        );

        $this->assertSame('test-skill', $skill->id());
        $this->assertSame($this->skillsPath.'/test-skill', $skill->path);
        $this->assertFileExists($this->skillsPath.'/test-skill/instructions/main.md');

        $record = InstalledSkill::query()->where('skill_id', 'test-skill')->first();

        $this->assertNotNull($record);
        $this->assertSame('1.0.0', $record->version);
        $this->assertSame([], $record->secrets);
    }

    public function test_rejects_a_file_map_without_manifest(): void
    {
        try {
            app(SkillInstaller::class)->installFromFiles('test-skill', ['README.md' => 'x'], SkillSource::Marketplace);
            $this->fail('A SkillValidationException was expected.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('no skill.yml manifest', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($this->skillsPath.'/test-skill');
    }

    public function test_rejects_hidden_and_traversal_paths(): void
    {
        $invalidFileMaps = [
            ['.hidden-file' => 'x'],
            ['instructions/.env' => 'x'],
            ['../outside.txt' => 'x'],
            ['a/../b.txt' => 'x'],
        ];

        foreach ($invalidFileMaps as $files) {
            try {
                app(SkillInstaller::class)->installFromFiles(
                    'test-skill',
                    $this->skillFiles($files),
                    SkillSource::Marketplace,
                );
                $this->fail('A SkillValidationException was expected for '.array_key_first($files));
            } catch (SkillValidationException) {
                // Expected for every invalid path.
            }
        }

        $this->assertFileDoesNotExist($this->skillsPath.'/test-skill');
        $this->assertFileDoesNotExist($this->skillsPath.'/.staging');
        $this->assertFileDoesNotExist(dirname($this->skillsPath).'/outside.txt');
    }

    public function test_required_secret_must_be_provided(): void
    {
        $manifest = $this->manifest().PHP_EOL.'secrets:'.PHP_EOL.'  - name: api-key'.PHP_EOL.'    label: "API key"'.PHP_EOL.'    description: "Needed."'.PHP_EOL.'    required: true';

        try {
            app(SkillInstaller::class)->installFromFiles('test-skill', $this->skillFiles(['skill.yml' => $manifest]), SkillSource::Marketplace);
            $this->fail('A SkillValidationException was expected.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('API key', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($this->skillsPath.'/test-skill');
    }

    public function test_optional_secret_may_be_omitted(): void
    {
        $manifest = $this->manifest().PHP_EOL.'secrets:'.PHP_EOL.'  - name: api-key'.PHP_EOL.'    label: "API key"'.PHP_EOL.'    description: "Optional."'.PHP_EOL.'    required: false';

        app(SkillInstaller::class)->installFromFiles(
            'test-skill',
            $this->skillFiles(['skill.yml' => $manifest]),
            SkillSource::Marketplace,
            [],
        );

        $this->assertFileExists($this->skillsPath.'/test-skill/skill.yml');
    }

    public function test_uninstall_removes_directory_metadata_and_assignments(): void
    {
        $installer = app(SkillInstaller::class);

        $installer->installFromFiles('test-skill', $this->skillFiles(), SkillSource::Marketplace);

        $user = User::factory()->create();
        $agent = AgentConfiguration::create([
            'user_id' => $user->id,
            'name' => 'Test agent',
            'configuration' => ['description' => 'x'],
        ]);
        $agent->enableSkill('test-skill');

        $this->assertTrue($agent->hasSkillEnabled('test-skill'));

        $installer->uninstall('test-skill');

        $this->assertFileDoesNotExist($this->skillsPath.'/test-skill');
        $this->assertSame(0, InstalledSkill::query()->count());
        $this->assertFalse($agent->hasSkillEnabled('test-skill'));
    }
}
