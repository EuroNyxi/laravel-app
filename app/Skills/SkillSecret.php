<?php

namespace App\Skills;

final class SkillSecret
{
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $description,
        public readonly bool $required,
    ) {}
}
