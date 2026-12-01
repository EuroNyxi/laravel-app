<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Skills\SkillsBrowser;
use App\Models\InstalledSkill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class SkillsImportTest extends TestCase
{
    use RefreshDatabase;

    private string $skillsPath;

    private string $workPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skillsPath = sys_get_temp_dir().'/skills-impui-'.Str::random(12);
        $this->workPath = sys_get_temp_dir().'/skills-impui-work-'.Str::random(12);
        File::ensureDirectoryExists($this->skillsPath);
        File::ensureDirectoryExists($this->workPath);
        config(['skills.path' => $this->skillsPath]);

        $user = User::factory()->create();
        $user->apiKeys()->create(['key' => 'test-key', 'is_active' => true]);
        $user->agentConfigurations()->create([
            'name' => 'Test agent',
            'configuration' => ['description' => 'A helpful assistant.'],
        ]);

        $this->actingAs($user);

        // The marketplace catalogue is fetched on every render.
        Http::fake();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->skillsPath);
        File::deleteDirectory($this->workPath);

        parent::tearDown();
    }

    private function manifest(string $secretsYaml = ''): string
    {
        $secrets = $secretsYaml === '' ? '' : "secrets:\n".$secretsYaml;

        return <<<YAML
schema: 1
id: local-skill
name: "Local Skill"
version: "1.2.3"
description: "A locally imported skill."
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
     * @param  array<string, string>  $files
     */
    private function zipArchive(array $files): string
    {
        $zip = new ZipArchive;
        $path = $this->workPath.'/'.Str::random(8).'.zip';

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->fail('The test archive could not be created.');
        }

        foreach ($files as $relative => $contents) {
            $zip->addFromString($relative, $contents);
        }

        $zip->close();

        return $path;
    }

    public function test_imports_an_archive_without_secrets(): void
    {
        $zip = $this->zipArchive([
            'skill.yml' => $this->manifest(),
            'README.md' => '# Local skill',
            'instructions/main.md' => 'Default instructions.',
        ]);

        Livewire::test(SkillsBrowser::class)
            ->set('tab', 'import')
            ->set('archive', UploadedFile::fake()->createWithContent('local-skill.zip', file_get_contents($zip)))
            ->call('startArchiveImport')
            ->assertHasNoErrors()
            ->assertSee('was imported successfully');

        $this->assertFileExists($this->skillsPath.'/local-skill/skill.yml');

        $record = InstalledSkill::query()->where('skill_id', 'local-skill')->first();

        $this->assertNotNull($record);
        $this->assertSame('1.2.3', $record->version);
    }

    public function test_archive_import_asks_for_required_secrets(): void
    {
        $zip = $this->zipArchive([
            'skill.yml' => $this->manifest("  - name: test-api-key\n    label: \"Test API key\"\n    description: \"A key for tests.\"\n    required: true\n"),
            'instructions/main.md' => 'Default instructions.',
        ]);

        Livewire::test(SkillsBrowser::class)
            ->set('tab', 'import')
            ->set('archive', UploadedFile::fake()->createWithContent('local-skill.zip', file_get_contents($zip)))
            ->call('startArchiveImport')
            ->assertHasNoErrors()
            ->assertSee('Test API key')
            ->assertDontSee('was imported successfully');

        $this->assertFileDoesNotExist($this->skillsPath.'/local-skill');

        Livewire::test(SkillsBrowser::class)
            ->set('tab', 'import')
            ->set('archive', UploadedFile::fake()->createWithContent('local-skill.zip', file_get_contents($zip)))
            ->call('startArchiveImport')
            ->set('secretValues.test-api-key', 'abc')
            ->call('confirmImport')
            ->assertHasNoErrors()
            ->assertSee('was imported successfully');

        $record = InstalledSkill::query()->where('skill_id', 'local-skill')->first();

        $this->assertSame(['test-api-key' => 'abc'], $record->secrets);
    }

    public function test_archive_import_requires_a_zip_file(): void
    {
        Livewire::test(SkillsBrowser::class)
            ->set('archive', UploadedFile::fake()->createWithContent('notes.txt', 'not a zip'))
            ->call('startArchiveImport')
            ->assertHasErrors(['archive']);

        $this->assertDatabaseCount('installed_skills', 0);
    }

    public function test_directory_import_requires_a_path(): void
    {
        Livewire::test(SkillsBrowser::class)
            ->set('importPath', '')
            ->call('startDirectoryImport')
            ->assertHasErrors(['importPath']);
    }

    public function test_imports_a_directory_from_the_server(): void
    {
        $directory = $this->workPath.'/local-skill';
        File::ensureDirectoryExists($directory.'/instructions');
        file_put_contents($directory.'/skill.yml', $this->manifest());
        file_put_contents($directory.'/instructions/main.md', 'Default instructions.');

        Livewire::test(SkillsBrowser::class)
            ->set('importPath', $directory)
            ->call('startDirectoryImport')
            ->assertHasNoErrors()
            ->assertSee('was imported successfully');

        $this->assertFileExists($this->skillsPath.'/local-skill/skill.yml');
    }

    public function test_directory_import_rejects_invalid_skills(): void
    {
        $directory = $this->workPath.'/broken-skill';
        File::ensureDirectoryExists($directory);
        file_put_contents($directory.'/README.md', '# No manifest here');

        Livewire::test(SkillsBrowser::class)
            ->set('importPath', $directory)
            ->call('startDirectoryImport')
            ->assertHasNoErrors()
            ->assertDontSee('was imported successfully');

        $this->assertDatabaseCount('installed_skills', 0);
    }
}
