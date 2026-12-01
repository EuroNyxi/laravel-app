<?php

namespace App\Skills;

use Illuminate\Support\Str;

final class SkillInstructions
{
    /**
     * @param  array<int, array{models: array<int, string>, file: string}>  $variants
     */
    public function __construct(
        public readonly string $default,
        public readonly array $variants,
    ) {}

    /**
     * Resolve the instruction file for the given model. The first variant
     * whose models filter matches wins; otherwise the default is used.
     * Patterns may contain wildcards ("zai-org/*").
     */
    public function resolveFor(string $model): string
    {
        foreach ($this->variants as $variant) {
            foreach ($variant['models'] as $pattern) {
                if (Str::is($pattern, $model)) {
                    return $variant['file'];
                }
            }
        }

        return $this->default;
    }
}
