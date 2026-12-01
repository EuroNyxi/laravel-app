<?php

namespace Tests\Feature;

use App\Enums\SkillSource;
use App\Models\InstalledSkill;
use App\Skills\SkillImporter;
use App\Skills\SkillValidationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class SkillImporterTest extends TestCase
{
    use RefreshDatabase;

    private string $skillsPath;

    private string $workPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skillsPath = sys_get_temp_dir().'/skills-imp-'.Str::random(12);
        $this->workPath = sys_get_temp_dir().'/skills-imp-work-'.Str::random(12);
        File::ensureDirectoryExists($this->skillsPath);
        File::ensureDirectoryExists($this->workPath);
        config(['skills.path' => $this->skillsPath]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->skillsPath);
        File::deleteDirectory($this->workPath);

        parent::tearDown();
    }

    private function manifest(string $id = 'test-skill', string $version = '1.0.0', string $secretsYaml = ''): string
    {
        $secrets = $secretsYaml === '' ? '' : "secrets:\n".$secretsYaml;

        return <<<YAML
schema: 1
id: {$id}
name: "Test Skill"
version: "{$version}"
description: "An importer test skill."
author: "EuroNyxi Test"
license: MIT
{$secrets}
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

    /**
     * @param  array<string, string>  $files
     */
    private function archivePath(array $files, string $prefix = ''): string
    {
        $zip = new ZipArchive;
        $path = $this->workPath.'/'.Str::random(8).'.zip';

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->fail('The test archive could not be created.');
        }

        foreach ($files as $relative => $contents) {
            $zip->addFromString($prefix.$relative, $contents);
        }

        $zip->close();

        return $path;
    }

    public function test_imports_a_skill_from_an_archive(): void
    {
        $skill = app(SkillImporter::class)->importArchive($this->archivePath($this->skillFiles()));

        $this->assertSame('test-skill', $skill->id());
        $this->assertFileExists($this->skillsPath.'/test-skill/instructions/main.md');

        $record = InstalledSkill::query()->where('skill_id', 'test-skill')->first();

        $this->assertNotNull($record);
        $this->assertSame(SkillSource::Local, $record->source);
        $this->assertSame('1.0.0', $record->version);
    }

    public function test_imports_an_archive_with_a_wrapping_directory(): void
    {
        $archive = $this->archivePath($this->skillFiles(), 'test-skill-1.0/');

        $skill = app(SkillImporter::class)->importArchive($archive);

        $this->assertSame('test-skill', $skill->id());
        $this->assertFileExists($this->skillsPath.'/test-skill/skill.yml');
    }

    public function test_imported_secrets_are_stored_encrypted(): void
    {
        $files = $this->skillFiles([
            'skill.yml' => $this->manifest(secretsYaml: "  - name: test-api-key\n    label: \"Test API key\"\n    description: \"A key for tests.\"\n    required: true\n"),
        ]);

        $skill = app(SkillImporter::class)->importArchive($this->archivePath($files), [
            'test-api-key' => 'secret-value',
        ]);

        $this->assertSame('test-skill', $skill->id());

        $record = InstalledSkill::query()->where('skill_id', 'test-skill')->first();

        $this->assertSame(['test-api-key' => 'secret-value'], $record->secrets);
        $this->assertStringNotContainsString(
            'secret-value',
            (string) $record->getRawOriginal('secrets')
        );
    }

    public function test_inspect_archive_validates_without_installing(): void
    {
        $manifest = app(SkillImporter::class)->inspectArchive($this->archivePath($this->skillFiles()));

        $this->assertSame('test-skill', $manifest->id);
        $this->assertFileDoesNotExist($this->skillsPath.'/test-skill');
        $this->assertDatabaseCount('installed_skills', 0);
    }

    public function test_rejects_an_archive_with_path_traversal(): void
    {
        $files = $this->skillFiles(['../evil.txt' => 'escape']);

        try {
            app(SkillImporter::class)->importArchive($this->archivePath($files));
            $this->fail('A SkillValidationException was expected.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('invalid file path', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($this->skillsPath.'/test-skill');
        $this->assertDatabaseCount('installed_skills', 0);
    }

    public function test_rejects_an_archive_with_symlink_entries(): void
    {
        $zip = new ZipArchive;
        $path = $this->archivePath($this->skillFiles(['link.txt' => '/etc/passwd']));

        if ($zip->open($path) !== true) {
            $this->fail('The test archive could not be reopened.');
        }

        $index = 3;
        $this->assertSame('link.txt', $zip->getNameIndex($index));
        $zip->setExternalAttributesIndex($index, ZipArchive::OPSYS_UNIX, 0xA1FF << 16);
        $zip->close();

        try {
            app(SkillImporter::class)->importArchive($path);
            $this->fail('A SkillValidationException was expected.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('symlink', $exception->getMessage());
        }

        $this->assertDatabaseCount('installed_skills', 0);
    }

    public function test_rejects_an_archive_without_root_manifest(): void
    {
        $files = [
            'one/skill.yml' => $this->manifest(),
            'two/README.md' => '# Second skill',
        ];

        try {
            app(SkillImporter::class)->importArchive($this->archivePath($files));
            $this->fail('A SkillValidationException was expected.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('exactly one top-level directory', $exception->getMessage());
        }
    }

    public function test_rejects_an_oversized_archive(): void
    {
        config(['skills.import.max_bytes' => 64]);

        try {
            app(SkillImporter::class)->importArchive(
                $this->archivePath($this->skillFiles(['big.txt' => str_repeat('a', 200)]))
            );
            $this->fail('A SkillValidationException was expected.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('maximum', $exception->getMessage());
        }
    }

    public function test_rejects_an_invalid_manifest(): void
    {
        try {
            app(SkillImporter::class)->importArchive($this->archivePath(['skill.yml' => 'schema: 99']));
            $this->fail('A SkillValidationException was expected.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('schema', $exception->getMessage());
        }
    }

    public function test_imports_a_skill_from_a_directory(): void
    {
        $directory = $this->workPath.'/my-skill';
        File::ensureDirectoryExists($directory.'/instructions');
        file_put_contents($directory.'/skill.yml', $this->manifest());
        file_put_contents($directory.'/README.md', '# Test skill');
        file_put_contents($directory.'/instructions/main.md', 'Default instructions.');

        $skill = app(SkillImporter::class)->importDirectory($directory);

        $this->assertSame('test-skill', $skill->id());
        $this->assertFileExists($this->skillsPath.'/test-skill/skill.yml');

        $record = InstalledSkill::query()->where('skill_id', 'test-skill')->first();

        $this->assertSame(SkillSource::Local, $record->source);
    }

    public function test_imports_a_directory_with_a_wrapping_folder(): void
    {
        $root = $this->workPath.'/wrapped';
        File::ensureDirectoryExists($root.'/test-skill/instructions');
        file_put_contents($root.'/test-skill/skill.yml', $this->manifest());
        file_put_contents($root.'/test-skill/instructions/main.md', 'Default instructions.');

        $skill = app(SkillImporter::class)->importDirectory($root);

        $this->assertSame('test-skill', $skill->id());
    }

    public function test_rejects_a_directory_with_symlinks(): void
    {
        $directory = $this->workPath.'/linked-skill';
        File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/skill.yml', $this->manifest());
        symlink('/etc/passwd', $directory.'/link.txt');

        try {
            app(SkillImporter::class)->importDirectory($directory);
            $this->fail('A SkillValidationException was expected.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('symlink', $exception->getMessage());
        }
    }

    public function test_rejects_a_directory_without_a_manifest(): void
    {
        $directory = $this->workPath.'/no-manifest';
        File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/README.md', '# No manifest');

        $this->expectException(SkillValidationException::class);

        app(SkillImporter::class)->importDirectory($directory);
    }

    public function test_requires_declared_secrets_for_a_local_import(): void
    {
        $files = $this->skillFiles([
            'skill.yml' => $this->manifest(secretsYaml: "  - name: test-api-key\n    label: \"Test API key\"\n    description: \"A key for tests.\"\n    required: true\n"),
        ]);

        try {
            app(SkillImporter::class)->importArchive($this->archivePath($files));
            $this->fail('A SkillValidationException was expected.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('required', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($this->skillsPath.'/test-skill');
    }
}
