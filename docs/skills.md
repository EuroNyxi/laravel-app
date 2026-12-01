# Skills

EuroNyxi agents can be extended with skills. A skill is a directory with a
validated `skill.yml` manifest plus markdown instruction files; the manifest
format is defined and documented in the [EuroNyxi/skills repository](https://github.com/EuroNyxi/skills/blob/main/FORMAT.md).

## Layout

Installed skills live below the skills directory (config `skills.path`,
default `skills/`):

```
skills/
  example-web-search/
    skill.yml
    README.md
    instructions/main.md
```

The `SkillLoader` discovers every subdirectory that contains a `skill.yml`
and fully validates the manifest (schema version, id matching the directory
name, SemVer version, instruction files present, permissions, secrets).
Invalid skills are skipped, not loaded.

## Marketplace (#48)

The marketplace is the public [EuroNyxi/skills](https://github.com/EuroNyxi/skills)
GitHub repository. The catalogue is read through the public GitHub REST API
and raw.githubusercontent.com, without an API token:

| Setting | Default |
| --- | --- |
| `skills.marketplace.repository` (`SKILLS_MARKETPLACE_REPOSITORY`) | `EuroNyxi/skills` |
| `skills.marketplace.branch` (`SKILLS_MARKETPLACE_BRANCH`) | `main` |
| `skills.marketplace.cache_ttl` (`SKILLS_MARKETPLACE_CACHE_TTL`) | 600 seconds |

Behaviour:

- The catalogue is cached for the configured TTL. Entries whose manifest does
  not validate are not listed.
- The catalogue, install and update actions throw
  `MarketplaceUnavailableException` when GitHub is unreachable or the
  unauthenticated API rate limit (60 requests/hour per IP) is exhausted. The UI
  shows a banner and installed skills keep working.
- **Install** downloads all files of the skill, validates them in a staging
  directory (`skills/.staging`) and only then replaces the target directory.
  A failed install therefore never damages an existing installation.
- **Update** reinstalling a skill keeps the previously stored secrets.
  The UI offers an update button when the catalogue version is newer than the
  installed version (SemVer comparison via `version_compare`).
- **Uninstall** removes the directory, the metadata record (including stored
  secrets) and all agent assignments.

## Secrets

Skills may declare required secrets (e.g. an API key) in `skill.yml`. When a
skill with secrets is installed, the UI asks for the values before the skill is
activated. Values are stored encrypted at rest (Laravel `encrypted` cast in
the `installed_skills` table) and never leave the instance.

Declared secrets are validated at install time: required secrets must be
provided, otherwise the installation is rejected.

## Sideload local skills (#49)

Not every skill belongs in the public marketplace. Private or in-house skills
can be sideloaded on the "Import" tab of the skills page:

- **Archive upload**: a `.zip` file containing the skill. The manifest may sit
  at the root of the archive or in exactly one wrapping directory.
- **Directory import**: an absolute path on the server (e.g. a folder that was
  copied onto the machine via SSH).

Both paths go through the same validation as a marketplace install: the
`skill.yml` must validate against the manifest format, and declared secrets
are requested before the skill is activated. Imported skills are recorded
with the `local` source and are never auto-updated from the marketplace; the
UI refuses marketplace updates for them explicitly.

Imported archives are hardened against archive attacks before anything is
extracted: traversal names (`..`), absolute paths, NUL bytes and backslashes
are rejected, symlink and other special entries are refused, `__MACOSX`
metadata is skipped, and the number of files as well as the total
uncompressed size are capped (see `skills.import` in `config/skills.php`,
defaults: 200 files, 2 MiB). Directory imports apply the same limits and
reject symlinks.
## Security notes and known limits

- Only files that are part of the manifest structure are ever read at runtime
  (`skill.yml` and referenced instruction files). Installable file paths are
  restricted: no traversal (`..`), no absolute paths, no hidden dot-file or
  dot-directory segments, no NUL bytes or backslashes.
- Installation currently is available to every authenticated, onboarded user.
  This matches the primary use case (single-user, self-hosted instances). For
  multi-user instances installation should be restricted to admins before
  wider rollout (see the admin UI roadmap, #33-#35).
- Manifest `permissions` (shell/network/mcp) are validated and stored, but
  their enforcement in the chat/tool loop is not implemented yet.
- Skill instructions are not yet injected into the chat loop (planned follow-up).
- Catalogue requests are unauthenticated; with many installations behind one
  IP the GitHub rate limit can become a bottleneck. A token support can be
  added later without interface changes.
