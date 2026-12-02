# AGENTS.md

Guidance for AI coding agents working in this repository.

## Project

EuroNyxi is a self-hosted, sovereign AI assistant. Laravel 13 monolith, PHP 8.3+,
Livewire 4, Tailwind CSS with Vite, SQLite by default. All Eloquent models use
UUID primary keys.

## Commands

- Install dependencies: \`composer install && npm ci && npm run build\`
- Environment: \`cp .env.example .env && php artisan key:generate\`
- Migrate: \`php artisan migrate\`
- Tests: \`php artisan test\` (full suite)
- Coverage: \`php artisan test --coverage-text\`
- Lint: \`vendor/bin/pint\`
- Serve: \`php artisan serve\`

## CI

\`.github/workflows/run-tests.yml\` runs the full suite with coverage on every
PR and every push to main. The frontend build is part of CI because Blade render
tests require the Vite manifest. Keep CI green before requesting a merge.

## Conventions

- Everything in this repository is English: issues, PRs, docs, commit messages.
- Branches are named \`<issue-number>-<slug>\`. PRs are squash-merged; use
  \`Closes #N\` in the PR description.
- UUID primary keys everywhere (\`HasUuids\`); never introduce auto-increment IDs.
- Livewire: public component properties are client-writable. Guard privileged
  components in \`mount()\`, \`render()\` and every action; mark internal state
  \`#[Locked]\`.
- Secrets never in code or fixtures. API keys are stored encrypted and hidden from
  serialization (\`$hidden\`).

## Testing notes (hard-won)

- Blade render tests need \`public/build/manifest.json\`: run \`npm run build\`
  first, or copy an existing build directory.
- A static \`Http::fake()\` response body is a one-shot stream: the second request
  receives an empty body. Use a fake callback returning a fresh response per request.
- \`env()\` returns an empty string for empty .env entries, not null: \`??\`
  fallbacks do not trigger.
- Livewire \`abort(403)\` from \`mount()\` is swallowed by \`Livewire::test()\`:
  test guards on the component object directly (catch \`HttpException\`, use
  \`getStatusCode()\`).

## Beyond the regular docs

- The shell tool executes only when \`SANDBOX_ENABLED=true\` AND the agent
  configuration allows shell; sandboxed containers run with
  \`--network none --read-only --cap-drop ALL\`, resource limits, and the
  workspace user's UID. Threat model: \`docs/sandbox.md\`.
- The skill marketplace catalogue is fetched from the EuroNyxi/skills repository
  via the GitHub trees API. Manifest schema and validation rules live in that
  repository's FORMAT.md. Only plain arrays are cached (DTOs break unserialization
  in the database cache store); cache keys are versioned.
- Production deployment is \`install.sh\` on a plain Debian server; an app-level
  Docker image is intentionally not provided yet.
