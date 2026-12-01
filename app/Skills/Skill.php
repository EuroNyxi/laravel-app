<?php

namespace App\Skills;

final class Skill
{
    public function __construct(
        public readonly string $path,
        public readonly SkillManifest $manifest,
    ) {}

    public function id(): string
    {
        return $this->manifest->id;
    }

    /**
     * Absolute path to the instruction file for the given model.
     * The loader guarantees the file exists for validated skills.
     */
    public function instructionFileFor(string $model): string
    {
        $relative = $this->manifest->instructions->resolveFor($model);
        $path = $this->path.'/'.$relative;

        return is_file($path) ? $path : $this->path.'/'.$this->manifest->instructions->default;
    }
}
