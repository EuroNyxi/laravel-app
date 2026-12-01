<?php

namespace Tests\Feature\Livewire;

use App\Enums\SkillSource;
use App\Livewire\Skills\SkillsBrowser;
use App\Models\AgentConfiguration;
use App\Models\InstalledSkill;
use App\Models\User;
use App\Skills\SkillInstaller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SkillsBrowserTest extends TestCase
{
    use RefreshDatabase;

    private string $skillsPath;

    private User $user;

    private AgentConfiguration $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skillsPath = sys_get_temp_dir().'/skills-ui-'.Str::random(12);
        File::ensureDirectoryExists($this->skillsPath);
        config(['skills.path' => $this->skillsPath]);

        $this->user = User::factory()->create();
        $this->user->apiKeys()->create(['key' => 'test-key', 'is_active' => true]);
        $this->agent = $this->user->agentConfigurations()->create([
            'name' => 'Test agent',
            'configuration' => ['description' => 'A helpful assistant.'],
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->skillsPath);

        parent::tearDown();
    }

    private function manifest(string $id = 'test-skill', string $version = '1.0.0', string $secretsYaml = ''): string
    {
        $secrets = $secretsYaml === '' ? '' : "secrets:\n".$secretsYaml;

        return <<<YAML
schema: 1
id: {$id}
name: "Web Search Skill"
version: "{$version}"
description: "Search the web with Mojeek."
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
  - name: mojeek-api-key
    label: "Mojeek API key"
    description: "Your personal Mojeek API key."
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
            'instructions/main.md' => 'Default instructions.',
        ];
    }

    /**
     * @param  array<string, array<string, string>>  $skills
     */
    private function fakeMarketplace(array $skills): void
    {
        Http::fake(function (Request $request) use ($skills) {
            $url = $request->url();

            if (str_contains($url, 'api.github.com/')) {
                $tree = [];

                foreach ($skills as $directory => $files) {
                    foreach (array_keys($files) as $relative) {
                        $tree[] = ['path' => $directory.'/'.$relative, 'type' => 'blob'];
                    }
                }

                return Http::response(['tree' => $tree]);
            }

            $prefix = 'https://raw.githubusercontent.com/EuroNyxi/skills/main/';
            $path = substr($url, strlen($prefix));
            $slash = (int) strpos($path, '/');
            $directory = substr($path, 0, $slash);
            $relative = substr($path, $slash + 1);

            if (isset($skills[$directory][$relative])) {
                return Http::response($skills[$directory][$relative]);
            }

            return Http::response('Not Found', 404);
        });
    }

    public function test_guests_cannot_open_the_skills_page(): void
    {
        $this->get('/skills')->assertRedirect('/login');
    }

    public function test_users_without_onboarding_are_redirected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/skills')->assertRedirect('/onboarding');
    }

    public function test_page_renders_installed_skills(): void
    {
        app(SkillInstaller::class)->installFromFiles(
            'test-skill',
            $this->skillFiles($this->manifest()),
            SkillSource::Marketplace,
        );

        $this->actingAs($this->user)
            ->get('/skills')
            ->assertOk()
            ->assertSee('Web Search Skill')
            ->assertSee('marketplace');
    }

    public function test_installed_tab_shows_local_and_marketplace_skills(): void
    {
        app(SkillInstaller::class)->installFromFiles('a-skill', $this->skillFiles($this->manifest('a-skill')), SkillSource::Marketplace);
        app(SkillInstaller::class)->installFromFiles('b-skill', $this->skillFiles($this->manifest('b-skill')), SkillSource::Local);

        Livewire::actingAs($this->user)
            ->test(SkillsBrowser::class)
            ->assertSee('marketplace')
            ->assertSee('local');
    }

    public function test_enable_and_disable_toggle_agent_assignments(): void
    {
        app(SkillInstaller::class)->installFromFiles('test-skill', $this->skillFiles($this->manifest()), SkillSource::Marketplace);

        Livewire::actingAs($this->user)
            ->test(SkillsBrowser::class)
            ->call('toggleEnabled', 'test-skill');

        $this->assertTrue($this->agent->hasSkillEnabled('test-skill'));

        Livewire::actingAs($this->user)
            ->test(SkillsBrowser::class)
            ->call('toggleEnabled', 'test-skill');

        $this->assertFalse($this->agent->hasSkillEnabled('test-skill'));
    }

    public function test_marketplace_tab_installs_a_skill_without_secrets(): void
    {
        $this->fakeMarketplace(['test-skill' => $this->skillFiles($this->manifest())]);

        Livewire::actingAs($this->user)
            ->test(SkillsBrowser::class)
            ->set('tab', 'marketplace')
            ->assertSee('Web Search Skill')
            ->call('startInstall', 'test-skill')
            ->assertHasNoErrors()
            ->assertSee('installed successfully');

        $this->assertFileExists($this->skillsPath.'/test-skill/skill.yml');
        $this->assertSame(1, InstalledSkill::query()->where('skill_id', 'test-skill')->count());
    }

    public function test_install_with_secrets_prompts_validates_and_stores(): void
    {
        $this->fakeMarketplace(['test-skill' => $this->skillFiles($this->manifest('test-skill', '1.0.0', $this->requiredSecretYaml()))]);

        $component = Livewire::actingAs($this->user)->test(SkillsBrowser::class);

        $component
            ->set('tab', 'marketplace')
            ->call('startInstall', 'test-skill')
            ->assertSee('Mojeek API key');

        $component
            ->call('confirmInstall')
            ->assertSee('field is required')
            ->assertDontSee('installed successfully');

        $this->assertFileDoesNotExist($this->skillsPath.'/test-skill');

        $component
            ->set('secretValues.mojeek-api-key', 'secret-value')
            ->call('confirmInstall')
            ->assertDontSee('field is required')
            ->assertSee('installed successfully');

        $record = InstalledSkill::query()->where('skill_id', 'test-skill')->first();

        $this->assertSame(['mojeek-api-key' => 'secret-value'], $record->secrets);
    }

    public function test_update_available_is_offered_and_updates_the_skill(): void
    {
        app(SkillInstaller::class)->installFromFiles(
            'test-skill',
            $this->skillFiles($this->manifest('test-skill', '1.0.0', $this->requiredSecretYaml())),
            SkillSource::Marketplace,
            ['mojeek-api-key' => 'stored-secret'],
        );

        $this->fakeMarketplace(['test-skill' => $this->skillFiles($this->manifest('test-skill', '1.2.0', $this->requiredSecretYaml()))]);

        Livewire::actingAs($this->user)
            ->test(SkillsBrowser::class)
            ->set('tab', 'marketplace')
            ->assertSee('Update to')
            ->call('updateSkill', 'test-skill')
            ->assertSee('installed successfully');

        $this->assertSame('1.2.0', InstalledSkill::query()->where('skill_id', 'test-skill')->value('version'));
        $this->assertSame(
            ['mojeek-api-key' => 'stored-secret'],
            InstalledSkill::query()->where('skill_id', 'test-skill')->first()->secrets
        );
    }

    public function test_unreachable_marketplace_degrades_gracefully(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        Livewire::actingAs($this->user)
            ->test(SkillsBrowser::class)
            ->set('tab', 'marketplace')
            ->assertOk()
            ->assertSee('unreachable')
            ->assertDontSee('Web Search Skill');
    }

    public function test_invalid_marketplace_skill_is_not_listed(): void
    {
        $broken = str_replace('schema: 1', 'schema: 9', $this->manifest());

        $this->fakeMarketplace(['test-skill' => $this->skillFiles($broken)]);

        Livewire::actingAs($this->user)
            ->test(SkillsBrowser::class)
            ->set('tab', 'marketplace')
            ->assertDontSee('Web Search Skill');
    }

    public function test_uninstall_removes_the_skill(): void
    {
        app(SkillInstaller::class)->installFromFiles('test-skill', $this->skillFiles($this->manifest()), SkillSource::Marketplace);

        Livewire::actingAs($this->user)
            ->test(SkillsBrowser::class)
            ->call('uninstallSkill', 'test-skill')
            ->assertSee('uninstalled');

        $this->assertFileDoesNotExist($this->skillsPath.'/test-skill');
        $this->assertSame(0, InstalledSkill::query()->count());
    }
}
