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
     * Validate and hydrate the requirements section of a manifest.
     *
     * @param  array<string, mixed>  $requirements
     */
    public static function fromArray(array $requirements): self
    {
        $euronyxi = $requirements['euronyxi'] ?? null;

        if (! is_string($euronyxi) || trim($euronyxi) === '') {
            throw new SkillValidationException('Skill field "requirements.euronyxi" is required and must be a non-empty string.');
        }

        $services = array_key_exists('services', $requirements) ? $requirements['services'] : [];

        if (! is_array($services)) {
            throw new SkillValidationException('Skill field "requirements.services" must be a list of strings.');
        }

        foreach ($services as $service) {
            if (! is_string($service) || trim($service) === '') {
                throw new SkillValidationException('Skill field "requirements.services" must be a list of non-empty strings.');
            }
        }

        return new self(
            euronyxi: $euronyxi,
            services: array_values($services),
            notes: isset($requirements['notes']) ? (string) $requirements['notes'] : null,
        );
    }
}
