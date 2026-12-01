<?php

namespace App\Skills;

final class SkillRequirements
{
    /**
     * @param  array<int, string>  $services
     */
    public function __construct(
        public readonly string $euronyxi,
        public readonly array $services,
        public readonly ?string $notes,
    ) {}

    /**
     * @param  array<string, mixed>  $requirements
     */
    public static function fromArray(array $requirements): self
    {
        return new self(
            euronyxi: (string) $requirements['euronyxi'],
            services: isset($requirements['services'])
                ? array_values(array_map(fn (string $service): string => $service, $requirements['services']))
                : [],
            notes: isset($requirements['notes']) ? (string) $requirements['notes'] : null,
        );
    }
}
