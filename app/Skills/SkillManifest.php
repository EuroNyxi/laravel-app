<?php

namespace App\Skills;

final class SkillManifest
{
    public const SUPPORTED_SCHEMAS = [1];

    private const SLUG_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/';
    private const SEMVER_PATTERN = '/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/';

    /**
     * @param  array<int, string>  $tags
     * @param  array<int, SkillSecret>  $secrets
     */
    public function __construct(
        public readonly int $schema,
        public readonly string $id,
        public readonly string $name,
        public readonly string $version,
        public readonly string $description,
        public readonly string $author,
        public readonly string $license,
        public readonly array $tags,
        public readonly ?string $homepage,
        public readonly SkillInstructions $instructions,
        public readonly SkillPermissions $permissions,
        public readonly SkillRequirements $requirements,
        public readonly array $secrets,
    ) {}

    /**
     * Validate and hydrate a parsed skill.yml manifest.
     *
     * @throws SkillValidationException
     */
    public static function fromArray(array $manifest, ?string $expectedDirectory = null): self
    {
        $schema = $manifest['schema'] ?? null;

        if (! is_int($schema) || ! in_array($schema, self::SUPPORTED_SCHEMAS, true)) {
            throw new SkillValidationException(sprintf(
                'Unsupported skill manifest schema "%s". Supported schemas: %s.',
                is_scalar($schema) ? (string) $schema : gettype($schema),
                implode(', ', self::SUPPORTED_SCHEMAS),
            ));
        }

        $id = self::slugField($manifest, 'id', self::SLUG_PATTERN, 'id');

        if ($expectedDirectory !== null && $id !== $expectedDirectory) {
            throw new SkillValidationException(sprintf(
                'Skill id "%s" does not match the directory name "%s".',
                $id,
                $expectedDirectory,
            ));
        }

        $name = self::requiredString($manifest, 'name', 'name');
        $version = self::requiredString($manifest, 'version', 'version');

        if (! preg_match(self::SEMVER_PATTERN, $version)) {
            throw new SkillValidationException(sprintf('Skill version "%s" is not a valid SemVer string.', $version));
        }

        $description = self::requiredString($manifest, 'description', 'description');
        $author = self::requiredString($manifest, 'author', 'author');
        $license = self::requiredString($manifest, 'license', 'license');

        $tags = array_key_exists('tags', $manifest)
            ? self::stringList($manifest, 'tags', 'tags')
            : [];

        $homepage = null;

        if (array_key_exists('homepage', $manifest) && $manifest['homepage'] !== null) {
            $homepage = (string) $manifest['homepage'];

            if (filter_var($homepage, FILTER_VALIDATE_URL) === false) {
                throw new SkillValidationException(sprintf('Skill field "homepage" is not a valid URL: "%s".', $homepage));
            }
        }

        $instructionsRaw = $manifest['instructions'] ?? null;

        if (! is_array($instructionsRaw)) {
            throw new SkillValidationException('Skill section "instructions" is required.');
        }

        $default = self::requiredString($instructionsRaw, 'default', 'instructions.default');

        $variants = [];

        foreach (array_values($instructionsRaw['variants'] ?? []) as $index => $variant) {
            if (! is_array($variant) || ! array_key_exists('models', $variant) || ! array_key_exists('file', $variant)) {
                throw new SkillValidationException(sprintf('instructions.variants.%d must define "models" and "file".', $index));
            }

            $models = self::stringList($variant, 'models', sprintf('instructions.variants.%d.models', $index));

            if ($models === []) {
                throw new SkillValidationException(sprintf('instructions.variants.%d.models must be a non-empty list of model names or patterns.', $index));
            }

            $file = $variant['file'];

            if (! is_string($file) || trim($file) === '') {
                throw new SkillValidationException(sprintf('instructions.variants.%d.file must be a non-empty string.', $index));
            }

            $variants[] = [
                'models' => $models,
                'file' => $file,
            ];
        }

        $permissionsRaw = $manifest['permissions'] ?? null;

        if (! is_array($permissionsRaw)) {
            throw new SkillValidationException('Skill section "permissions" is required.');
        }

        $shell = self::requiredString($permissionsRaw, 'shell', 'permissions.shell');

        if (SkillShellPermission::tryFrom($shell) === null) {
            throw new SkillValidationException(sprintf('permissions.shell "%s" must be one of: none, restricted, full.', $shell));
        }

        foreach (['network', 'mcp'] as $listField) {
            if (! array_key_exists($listField, $permissionsRaw) || ! is_array($permissionsRaw[$listField])) {
                throw new SkillValidationException(sprintf('permissions.%s must be a list (it may be empty).', $listField));
            }
        }

        $network = self::stringList($permissionsRaw, 'network', 'permissions.network');
        $mcp = self::stringList($permissionsRaw, 'mcp', 'permissions.mcp');

        foreach ($network as $pattern) {
            $scheme = parse_url($pattern, PHP_URL_SCHEME);
            $host = parse_url($pattern, PHP_URL_HOST);

            if (! in_array($scheme, ['http', 'https'], true) || $host === null || $host === '' || str_contains($host, '*')) {
                throw new SkillValidationException(sprintf('permissions.network entry "%s" is not a valid URL pattern.', $pattern));
            }
        }

        $requirementsRaw = $manifest['requirements'] ?? null;

        if (! is_array($requirementsRaw)) {
            throw new SkillValidationException('Skill section "requirements" is required.');
        }

        $euronyxi = self::requiredString($requirementsRaw, 'euronyxi', 'requirements.euronyxi');

        if (! preg_match('/^[><=~^ ]*\d/', $euronyxi)) {
            throw new SkillValidationException(sprintf('requirements.euronyxi "%s" is not a valid version constraint.', $euronyxi));
        }

        $secrets = [];
        $secretNames = [];

        foreach (array_values($manifest['secrets'] ?? []) as $index => $secret) {
            if (! is_array($secret)) {
                throw new SkillValidationException(sprintf('secrets.%d must be a mapping.', $index));
            }

            $secretName = self::slugField($secret, 'name', self::SLUG_PATTERN, sprintf('secrets.%d.name', $index));

            if (in_array($secretName, $secretNames, true)) {
                throw new SkillValidationException(sprintf('Duplicate secret name "%s".', $secretName));
            }

            $secretNames[] = $secretName;

            if (! array_key_exists('required', $secret) || ! is_bool($secret['required'])) {
                throw new SkillValidationException(sprintf('secrets.%d.required must be a boolean.', $index));
            }

            $secrets[] = new SkillSecret(
                name: $secretName,
                label: self::requiredString($secret, 'label', sprintf('secrets.%d.label', $index)),
                description: self::requiredString($secret, 'description', sprintf('secrets.%d.description', $index)),
                required: $secret['required'],
            );
        }

        return new self(
            schema: $schema,
            id: $id,
            name: $name,
            version: $version,
            description: $description,
            author: $author,
            license: $license,
            tags: $tags,
            homepage: $homepage,
            instructions: new SkillInstructions($default, $variants),
            permissions: new SkillPermissions(
                shell: SkillShellPermission::from($shell),
                network: $network,
                mcp: $mcp,
            ),
            requirements: SkillRequirements::fromArray($requirementsRaw),
            secrets: $secrets,
        );
    }

    private static function requiredString(array $data, string $key, string $field): string
    {
        if (! array_key_exists($key, $data) || ! is_string($data[$key]) || trim($data[$key]) === '') {
            throw new SkillValidationException(sprintf('Skill field "%s" is required and must be a non-empty string.', $field));
        }

        return $data[$key];
    }

    private static function slugField(array $data, string $key, string $pattern, string $field): string
    {
        $value = self::requiredString($data, $key, $field);

        if (! preg_match($pattern, $value)) {
            throw new SkillValidationException(sprintf('Skill field "%s" must be a lowercase slug: "%s".', $field, $value));
        }

        return $value;
    }

    /**
     * Validate that a manifest field is a list of non-empty strings.
     * YAML coerces unquoted numbers to ints/floats, so a purely
     * typed array_map() would throw a TypeError instead of a
     * SkillValidationException. Every list must therefore be
     * validated entry by entry.
     *
     * @return array<int, string>
     */
    private static function stringList(array $data, string $key, string $field): array
    {
        $value = $data[$key] ?? [];

        if (! is_array($value)) {
            throw new SkillValidationException(sprintf('Skill field "%s" must be a list of strings.', $field));
        }

        foreach ($value as $entry) {
            if (! is_string($entry) || trim($entry) === '') {
                throw new SkillValidationException(sprintf('Skill field "%s" must be a list of non-empty strings.', $field));
            }
        }

        return array_values($value);
    }
}
