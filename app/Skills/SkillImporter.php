<?php

namespace App\Skills;

use App\Enums\SkillSource;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Yaml\Yaml;
use ZipArchive;

/**
 * Imports skills from local sources: a zip archive or a directory on the
 * server. Imported skills are always recorded with the "local" source and
 * are never updated from the marketplace.
 */
class SkillImporter
{
    public function __construct(
        protected readonly SkillInstaller $installer,
    ) {}

    /**
     * Read the manifest of a zip archive without installing it.
     *
     * @throws SkillValidationException
     */
    public function inspectArchive(string $archivePath): SkillManifest
    {
        return $this->normalizeAndValidate($this->extractArchive($archivePath))[0];
    }

    /**
     * Read the manifest of a local directory without installing it.
     *
     * @throws SkillValidationException
     */
    public function inspectDirectory(string $directory): SkillManifest
    {
        return $this->normalizeAndValidate($this->collectDirectory($directory))[0];
    }

    /**
     * Import a skill from a zip archive on the local filesystem.
     *
     * @param  array<string, string>  $secrets
     *
     * @throws SkillValidationException
     */
    public function importArchive(string $archivePath, array $secrets = []): Skill
    {
        return $this->importFiles($this->extractArchive($archivePath), $secrets);
    }

    /**
     * Import a skill from a directory on the local filesystem.
     *
     * @param  array<string, string>  $secrets
     *
     * @throws SkillValidationException
     */
    public function importDirectory(string $directory, array $secrets = []): Skill
    {
        return $this->importFiles($this->collectDirectory($directory), $secrets);
    }

    /**
     * Validate the file map, derive the skill id from its manifest and hand
     * the map to the installer. Imported skills are always local.
     *
     * @param  array<string, string>  $files
     * @param  array<string, string>  $secrets
     *
     * @throws SkillValidationException
     */
    protected function importFiles(array $files, array $secrets): Skill
    {
        [$manifest, $files] = $this->normalizeAndValidate($files);

        return $this->installer->installFromFiles($manifest->id, $files, SkillSource::Local, $secrets);
    }

    /**
     * Normalize the root of the file map, parse and validate its skill.yml.
     *
     * @param  array<string, string>  $files
     * @return array{0: SkillManifest, 1: array<string, string>}
     *
     * @throws SkillValidationException
     */
    protected function normalizeAndValidate(array $files): array
    {
        $files = $this->normalizeRoot($files);

        $parsed = Yaml::parse($files['skill.yml'] ?? '');

        if (! is_array($parsed)) {
            throw new SkillValidationException('The skill has no readable skill.yml manifest.');
        }

        return [SkillManifest::fromArray($parsed), $files];
    }

    /**
     * A skill is valid when skill.yml sits at the root of the file map or in
     * exactly one top-level directory (e.g. an archive that was zipped with
     * a wrapping folder). Everything else is rejected.
     *
     * @param  array<string, string>  $files
     * @return array<string, string>
     *
     * @throws SkillValidationException
     */
    protected function normalizeRoot(array $files): array
    {
        if (isset($files['skill.yml'])) {
            return $files;
        }

        $roots = [];

        foreach (array_keys($files) as $relative) {
            $roots[] = explode('/', (string) $relative)[0];
        }

        $roots = array_values(array_unique($roots));

        if (count($roots) !== 1) {
            throw new SkillValidationException(
                'The skill must contain a skill.yml at its root or in exactly one top-level directory.'
            );
        }

        $prefix = $roots[0].'/';
        $normalized = [];

        foreach ($files as $relative => $contents) {
            $normalized[substr((string) $relative, strlen($prefix))] = $contents;
        }

        if (! isset($normalized['skill.yml'])) {
            throw new SkillValidationException(
                'The skill must contain a skill.yml at its root or in exactly one top-level directory.'
            );
        }

        return $normalized;
    }

    /**
     * Extract an archive into a file map. Entry names are validated before
     * anything is read, symlinks and other special files are rejected and
     * the total uncompressed size is capped.
     *
     * @return array<string, string>
     *
     * @throws SkillValidationException
     */
    protected function extractArchive(string $archivePath): array
    {
        if (! is_file($archivePath)) {
            throw new SkillValidationException('The skill archive could not be found.');
        }

        $zip = new ZipArchive;
        $opened = $zip->open($archivePath, ZipArchive::RDONLY);

        if ($opened !== true) {
            throw new SkillValidationException('The uploaded file is not a valid zip archive.');
        }

        try {
            $maxFiles = (int) config('skills.import.max_files', 200);
            $maxBytes = (int) config('skills.import.max_bytes', 2097152);

            if ($zip->numFiles > $maxFiles) {
                throw new SkillValidationException(sprintf(
                    'The skill archive contains more than %d files.',
                    $maxFiles
                ));
            }

            $files = [];
            $totalBytes = 0;

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);

                if ($name === false || $name === '') {
                    throw new SkillValidationException('The skill archive contains an invalid entry.');
                }

                if (str_starts_with($name, '__MACOSX/')) {
                    continue;
                }

                if (str_ends_with($name, '/')) {
                    continue;
                }

                $this->assertSafeRelativePath($name);

                $this->assertRegularEntry($zip, $index);

                $stat = $zip->statIndex($index);

                if ($stat === false) {
                    throw new SkillValidationException('The skill archive contains an unreadable entry.');
                }

                if ($stat['size'] > $maxBytes) {
                    throw new SkillValidationException(sprintf(
                        'The skill archive is larger than the maximum of %d bytes.',
                        $maxBytes
                    ));
                }

                $contents = $zip->getFromIndex($index);

                if ($contents === false) {
                    throw new SkillValidationException('The skill archive contains an unreadable entry.');
                }

                // Zip headers can lie about the uncompressed size; the real
                // length is what counts against the total limit.
                $totalBytes += strlen($contents);

                if ($totalBytes > $maxBytes) {
                    throw new SkillValidationException(sprintf(
                        'The skill archive is larger than the maximum of %d bytes.',
                        $maxBytes
                    ));
                }

                $files[$name] = $contents;
            }

            return $files;
        } finally {
            $zip->close();
        }
    }

    /**
     * Reject symlinks and other non-regular entries: the high bits of the
     * external attributes hold the Unix file mode.
     *
     * @throws SkillValidationException
     */
    protected function assertRegularEntry(ZipArchive $zip, int $index): void
    {
        $operatingSystem = 0;
        $attributes = 0;

        if (! $zip->getExternalAttributesIndex($index, $operatingSystem, $attributes)) {
            return;
        }

        if ($operatingSystem !== ZipArchive::OPSYS_UNIX) {
            return;
        }

        $mode = ($attributes >> 16) & 0xF000;

        if ($mode === 0xA000 || ($mode !== 0x0000 && $mode !== 0x8000)) {
            throw new SkillValidationException(
                'The skill archive contains a symlink or special file, which is not allowed.'
            );
        }
    }

    /**
     * Collect a local directory into a file map. Symlinks and hidden files
     * are rejected, the same limits as for archives apply.
     *
     * @return array<string, string>
     *
     * @throws SkillValidationException
     */
    protected function collectDirectory(string $directory): array
    {
        $realPath = realpath($directory);

        if ($realPath === false || ! is_dir($realPath)) {
            throw new SkillValidationException('The given path is not a readable directory.');
        }

        $maxFiles = (int) config('skills.import.max_files', 200);
        $maxBytes = (int) config('skills.import.max_bytes', 2097152);

        $files = [];
        $totalBytes = 0;

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($realPath, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            $pathName = $file->getPathname();

            if (is_link($pathName)) {
                throw new SkillValidationException(
                    'The skill directory contains a symlink, which is not allowed.'
                );
            }

            if (! $file->isFile()) {
                continue;
            }

            $relative = substr($pathName, strlen($realPath) + 1);

            $this->assertSafeRelativePath($relative);

            if (count($files) >= $maxFiles) {
                throw new SkillValidationException(sprintf(
                    'The skill directory contains more than %d files.',
                    $maxFiles
                ));
            }

            $contents = file_get_contents($pathName);

            if ($contents === false) {
                throw new SkillValidationException('The skill directory contains an unreadable file.');
            }

            $totalBytes += strlen($contents);

            if ($totalBytes > $maxBytes) {
                throw new SkillValidationException(sprintf(
                    'The skill directory is larger than the maximum of %d bytes.',
                    $maxBytes
                ));
            }

            $files[$relative] = $contents;
        }

        return $files;
    }

    /**
     * Mirror the installer rules: no backslashes, no NUL bytes, no empty,
     * dot, parent or hidden segments.
     *
     * @throws SkillValidationException
     */
    protected function assertSafeRelativePath(string $relative): void
    {
        if ($relative === '' || str_contains($relative, chr(0)) || str_contains($relative, chr(92))) {
            throw new SkillValidationException('The skill contains an invalid file path.');
        }

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
                throw new SkillValidationException(sprintf(
                    'The skill contains an invalid file path: "%s".',
                    $relative
                ));
            }
        }
    }
}
