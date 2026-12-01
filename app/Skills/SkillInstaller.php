<?php

namespace App\Skills;

use App\Enums\SkillSource;
use App\Models\AgentConfigurationSkill;
use App\Models\InstalledSkill;
use Illuminate\Support\Facades\File;

class SkillInstaller
{
    public function __construct(
        protected readonly SkillLoader $loader,
    ) {}

    public function basePath(): string
    {
        return $this->loader->basePath();
    }

    /**
     * Install or update a skill from a map of relative file paths to
     * contents. The skill is written to a staging directory and fully
     * validated before it is moved into the skills directory, so a failed
     * install never damages an existing installation.
     *
     * @param  array<string, string>  $files  relative path => file contents
     * @param  array<string, string>  $secrets  secret name => value
     *
     * @throws SkillValidationException
     */
    public function installFromFiles(string $skillId, array $files, SkillSource $source, array $secrets = []): Skill
    {
        $this->assertInstallableFileMap($files, $skillId);

        $stagingBase = $this->stagingBase();
        $stagingDir = $stagingBase.'/'.$skillId;

        File::deleteDirectory($stagingBase);
        File::ensureDirectoryExists($stagingDir, 0775, true);

        try {
            foreach ($files as $relative => $contents) {
                $target = $stagingDir.'/'.$relative;
                File::ensureDirectoryExists(dirname($target), 0775, true);
                file_put_contents($target, $contents);
            }

            $skill = (new SkillLoader($stagingBase))->load($skillId);

            $this->assertRequiredSecretsProvided($skill, $secrets);

            $target = $this->basePath().'/'.$skillId;

            if (is_dir($target)) {
                File::deleteDirectory($target);
            }

            File::move($stagingDir, $target);

            InstalledSkill::query()->updateOrCreate(
                ['skill_id' => $skillId],
                [
                    'source' => $source,
                    'version' => $skill->manifest->version,
                    'secrets' => $secrets,
                ],
            );

            return $this->loader->load($skillId);
        } finally {
            File::deleteDirectory($stagingBase);
        }
    }

    /**
     * Remove an installed skill: its directory, metadata, stored secrets
     * and all agent assignments.
     */
    public function uninstall(string $skillId): void
    {
        $target = $this->basePath().'/'.$skillId;

        if (is_dir($target)) {
            File::deleteDirectory($target);
        }

        InstalledSkill::query()->where('skill_id', $skillId)->delete();
        AgentConfigurationSkill::query()->where('skill_id', $skillId)->delete();
    }

    /**
     * The staging directory lives inside the skills directory so that
     * staging and target always share one filesystem and the final move
     * is a rename. Discovery ignores entries that start with a dot.
     */
    protected function stagingBase(): string
    {
        return $this->basePath().'/.staging';
    }

    /**
     * @param  array<string, string>  $files
     */
    protected function assertInstallableFileMap(array $files, string $skillId): void
    {
        if (! isset($files['skill.yml']) || trim($files['skill.yml']) === '') {
            throw new SkillValidationException(sprintf('Skill "%s" has no skill.yml manifest.', $skillId));
        }

        foreach (array_keys($files) as $relative) {
            if (! is_string($relative) || $relative === '' || str_contains($relative, "\0") || str_contains($relative, '\\')) {
                throw new SkillValidationException(sprintf('Skill "%s" contains an invalid file path.', $skillId));
            }

            foreach (explode('/', $relative) as $segment) {
                if ($segment === '' || $segment === '.' || $segment === '..' || $segment[0] === '.') {
                    throw new SkillValidationException(sprintf(
                        'Skill "%s" contains an invalid file path: "%s".',
                        $skillId,
                        $relative,
                    ));
                }
            }
        }
    }

    /**
     * @param  array<string, string>  $secrets
     */
    protected function assertRequiredSecretsProvided(Skill $skill, array $secrets): void
    {
        foreach ($skill->manifest->secrets as $secret) {
            if ($secret->required && trim((string) ($secrets[$secret->name] ?? '')) === '') {
                throw new SkillValidationException(sprintf(
                    'Secret "%s" is required to install skill "%s".',
                    $secret->label,
                    $skill->id(),
                ));
            }
        }
    }
}
