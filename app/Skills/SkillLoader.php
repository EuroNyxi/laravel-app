<?php

namespace App\Skills;

use Symfony\Component\Yaml\Yaml;

class SkillLoader
{
    /**
     * Validation errors collected during the last discover() run.
     *
     * @var array<int, string>
     */
    protected array $errors = [];

    public function __construct(
        protected readonly string $basePath,
    ) {}

    public static function defaultPath(): string
    {
        return (string) config('skills.path', base_path('skills'));
    }

    public function basePath(): string
    {
        return $this->basePath;
    }

    /**
     * Discover all valid skills below the base path, keyed by id.
     * Invalid skills are skipped and their errors are recorded.
     *
     * @return array<string, Skill>
     */
    public function discover(): array
    {
        $this->errors = [];

        if (! is_dir($this->basePath)) {
            return [];
        }

        $entries = scandir($this->basePath);

        if ($entries === false) {
            return [];
        }

        $directories = array_values(array_filter(
            $entries,
            fn (string $entry) => $entry[0] !== '.'
                && is_dir($this->basePath.'/'.$entry)
                && is_file($this->basePath.'/'.$entry.'/skill.yml'),
        ));

        sort($directories);

        $skills = [];

        foreach ($directories as $directory) {
            try {
                $skill = $this->load($directory);
                $skills[$skill->id()] = $skill;
            } catch (SkillValidationException $exception) {
                $this->errors[] = $exception->getMessage();
            }
        }

        return $skills;
    }

    /**
     * @return array<int, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Load and fully validate a single skill by id.
     *
     * @throws SkillValidationException
     */
    public function load(string $id): Skill
    {
        $manifestPath = $this->basePath.'/'.$id.'/skill.yml';

        if (! is_file($manifestPath)) {
            throw new SkillValidationException(sprintf('Skill "%s" not found or has no skill.yml.', $id));
        }

        $parsed = Yaml::parseFile($manifestPath);

        if (! is_array($parsed)) {
            throw new SkillValidationException(sprintf('Skill manifest "%s" is empty or malformed.', $id));
        }

        $skill = new Skill(
            $this->basePath.'/'.$id,
            SkillManifest::fromArray($parsed, $id),
        );

        $this->assertInstructionFilesExist($skill);

        return $skill;
    }

    private function assertInstructionFilesExist(Skill $skill): void
    {
        $files = array_merge(
            [$skill->manifest->instructions->default],
            array_map(
                fn (array $variant) => $variant['file'],
                $skill->manifest->instructions->variants,
            ),
        );

        foreach ($files as $relative) {
            $this->assertFileInsideSkill($skill, $relative);
        }
    }

    private function assertFileInsideSkill(Skill $skill, string $relative): void
    {
        $full = $skill->path.'/'.$relative;
        $realFile = realpath($full);
        $realBase = realpath($skill->path);

        if ($realFile === false || $realBase === false || ! is_file($realFile)) {
            throw new SkillValidationException(sprintf(
                'Skill "%s": referenced instruction file "%s" does not exist.',
                $skill->id(),
                $relative,
            ));
        }

        if (! str_starts_with($realFile, $realBase.DIRECTORY_SEPARATOR)) {
            throw new SkillValidationException(sprintf(
                'Skill "%s": file path "%s" escapes the skill directory.',
                $skill->id(),
                $relative,
            ));
        }
    }
}
