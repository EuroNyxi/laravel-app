<?php

namespace Tests\Feature;

use App\Models\AgentConfiguration;
use App\Skills\SkillLoader;
use App\Skills\SkillValidationException;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SkillLoaderTest extends TestCase
{
    use RefreshDatabase;

    private string $fixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtures = __DIR__.'/../fixtures/skills';
    }

    private function validManifest(string $id = 'test-skill'): string
    {
        return <<<YAML
schema: 1
id: {$id}
name: "Test Skill"
version: 1.0.0
description: "A test skill."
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
     * Create a temporary skills directory with a single skill.
     * Returns the base path of the created skills root.
     */
    private function makeSkillDir(string $id, string $manifest): string
    {
        $base = sys_get_temp_dir().'/skills-test-'.Str::random(12);
        $dir = $base.'/'.$id;

        mkdir($dir.'/instructions', 0777, true);
        file_put_contents($dir.'/skill.yml', $manifest);
        file_put_contents($dir.'/instructions/main.md', 'Default instructions.');

        return $base;
    }

    public function test_discovers_and_loads_a_valid_skill(): void
    {
        $loader = new SkillLoader($this->fixtures);

        $skills = $loader->discover();

        $this->assertArrayHasKey('valid-skill', $skills);
        $this->assertSame([], $loader->errors());

        $manifest = $skills['valid-skill']->manifest;

        $this->assertSame(1, $manifest->schema);
        $this->assertSame('valid-skill', $manifest->id);
        $this->assertSame('Valid Skill', $manifest->name);
        $this->assertSame('1.2.3', $manifest->version);
        $this->assertSame(['test', 'fixture'], $manifest->tags);
        $this->assertSame('none', $manifest->permissions->shell->value);
        $this->assertSame(['https://www.mojeek.com/api/*'], $manifest->permissions->network);
        $this->assertSame([], $manifest->permissions->mcp);
        $this->assertSame('>=0.1', $manifest->requirements->euronyxi);
        $this->assertCount(1, $manifest->secrets);
        $this->assertSame('test-api-key', $manifest->secrets[0]->name);
        $this->assertSame('Test API key', $manifest->secrets[0]->label);
        $this->assertTrue($manifest->secrets[0]->required);
    }

    public function test_resolves_the_default_instruction_when_no_variant_matches(): void
    {
        $skill = (new SkillLoader($this->fixtures))->load('valid-skill');

        $file = $skill->instructionFileFor('unknown-model');

        $this->assertStringEndsWith('instructions/main.md', $file);
        $this->assertStringContainsString('Default instructions', trim(file_get_contents($file)));
    }

    public function test_resolves_exact_model_variants(): void
    {
        $skill = (new SkillLoader($this->fixtures))->load('valid-skill');

        $this->assertStringEndsWith(
            'instructions/mistral.md',
            $skill->instructionFileFor('mistral-large-latest'),
        );
    }

    public function test_resolves_wildcard_model_variants(): void
    {
        $skill = (new SkillLoader($this->fixtures))->load('valid-skill');

        $this->assertStringEndsWith(
            'instructions/glm.md',
            $skill->instructionFileFor('zai-org/GLM-5.3'),
        );
    }

    public function test_unknown_schema_is_rejected(): void
    {
        $base = $this->makeSkillDir('test-skill', str_replace('schema: 1', 'schema: 2', $this->validManifest()));

        try {
            (new SkillLoader($base))->load('test-skill');
            $this->fail('SkillValidationException was not thrown.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('Unsupported skill manifest schema', $exception->getMessage());
        }
    }

    public function test_missing_required_field_is_rejected(): void
    {
        $manifest = str_replace('version: 1.0.0', '', $this->validManifest());
        $base = $this->makeSkillDir('test-skill', $manifest);

        try {
            (new SkillLoader($base))->load('test-skill');
            $this->fail('SkillValidationException was not thrown.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('version', $exception->getMessage());
        }
    }

    public function test_id_must_match_the_directory_name(): void
    {
        $base = $this->makeSkillDir('test-skill', $this->validManifest('other-skill'));

        try {
            (new SkillLoader($base))->load('test-skill');
            $this->fail('SkillValidationException was not thrown.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('does not match the directory name', $exception->getMessage());
        }
    }

    public function test_invalid_version_is_rejected(): void
    {
        $manifest = str_replace('version: 1.0.0', 'version: "1.0"', $this->validManifest());
        $base = $this->makeSkillDir('test-skill', $manifest);

        $this->expectException(SkillValidationException::class);
        $this->expectExceptionMessage('not a valid SemVer string');

        (new SkillLoader($base))->load('test-skill');
    }

    public function test_missing_instruction_file_is_rejected(): void
    {
        $manifest = str_replace('instructions/main.md', 'instructions/missing.md', $this->validManifest());
        $base = $this->makeSkillDir('test-skill', $manifest);

        try {
            (new SkillLoader($base))->load('test-skill');
            $this->fail('SkillValidationException was not thrown.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('does not exist', $exception->getMessage());
        }
    }

    public function test_path_escape_is_rejected(): void
    {
        $base = $this->makeSkillDir('test-skill', $this->validManifest());
        file_put_contents($base.'/escape.md', 'outside');
        $manifest = str_replace('instructions/main.md', '../escape.md', $this->validManifest());
        file_put_contents($base.'/test-skill/skill.yml', $manifest);

        try {
            (new SkillLoader($base))->load('test-skill');
            $this->fail('SkillValidationException was not thrown.');
        } catch (SkillValidationException $exception) {
            $this->assertStringContainsString('escapes the skill directory', $exception->getMessage());
        }
    }

    public function test_invalid_network_pattern_is_rejected(): void
    {
        $manifest = str_replace('network: []', 'network: [not-a-url]', $this->validManifest());
        $base = $this->makeSkillDir('test-skill', $manifest);

        $this->expectException(SkillValidationException::class);
        $this->expectExceptionMessage('not a valid URL pattern');

        (new SkillLoader($base))->load('test-skill');
    }

    public function test_duplicate_secret_names_are_rejected(): void
    {
        $manifest = str_replace(
            'requirements:',
            <<<YAML
secrets:
  - name: api-key
    label: "Key one"
    description: "First key."
    required: true
  - name: api-key
    label: "Key two"
    description: "Duplicate name."
    required: false
requirements:
YAML,
            $this->validManifest(),
        );
        $base = $this->makeSkillDir('test-skill', $manifest);

        $this->expectException(SkillValidationException::class);
        $this->expectExceptionMessage('Duplicate secret name');

        (new SkillLoader($base))->load('test-skill');
    }

    public function test_secret_with_missing_label_is_rejected(): void
    {
        $manifest = str_replace(
            'requirements:',
            <<<YAML
secrets:
  - name: api-key
    description: "No label given."
    required: true
requirements:
YAML,
            $this->validManifest(),
        );
        $base = $this->makeSkillDir('test-skill', $manifest);

        $this->expectException(SkillValidationException::class);
        $this->expectExceptionMessage('secrets.0.label');

        (new SkillLoader($base))->load('test-skill');
    }

    public function test_discover_records_errors_and_skips_invalid_skills(): void
    {
        $base = $this->makeSkillDir('broken-skill', str_replace('schema: 1', 'schema: 99', $this->validManifest('broken-skill')));
        mkdir($base.'/not-a-skill', 0777, true);

        $loader = new SkillLoader($base);
        $skills = $loader->discover();

        $this->assertSame([], $skills);
        $this->assertCount(1, $loader->errors());
        $this->assertStringContainsString('Unsupported skill manifest schema', $loader->errors()[0]);
    }

    public function test_discover_tolerates_a_missing_base_path(): void
    {
        $loader = new SkillLoader('/nonexistent-skills-path');

        $this->assertSame([], $loader->discover());
    }

    public function test_skills_can_be_enabled_and_disabled_per_agent_configuration(): void
    {
        $user = User::factory()->create();
        $agent = AgentConfiguration::create([
            'user_id' => $user->id,
            'name' => 'Test agent',
            'configuration' => ['description' => 'A helpful assistant.'],
        ]);

        $this->assertFalse($agent->hasSkillEnabled('valid-skill'));

        $agent->enableSkill('valid-skill');

        $this->assertTrue($agent->hasSkillEnabled('valid-skill'));
        $this->assertDatabaseHas('agentconfiguration_skill', [
            'agent_configuration_id' => $agent->id,
            'skill_id' => 'valid-skill',
        ]);

        // enabling twice must not create a duplicate
        $agent->enableSkill('valid-skill');
        $this->assertSame(1, $agent->enabledSkills()->count());

        $agent->disableSkill('valid-skill');

        $this->assertFalse($agent->hasSkillEnabled('valid-skill'));
        $this->assertDatabaseMissing('agentconfiguration_skill', [
            'agent_configuration_id' => $agent->id,
            'skill_id' => 'valid-skill',
        ]);
    }

    public function test_non_string_list_entries_are_rejected(): void
    {
        $manifest = str_replace('requirements:', "tags: [test, 123]\nrequirements:", $this->validManifest());
        $base = $this->makeSkillDir('test-skill', $manifest);

        $this->expectException(SkillValidationException::class);
        $this->expectExceptionMessage('must be a list of non-empty strings');

        (new SkillLoader($base))->load('test-skill');
    }
}
