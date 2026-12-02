# Contributing to EuroNyxi

Thanks for your interest in making EuroNyxi better! This document explains how to
report issues and submit changes.

## Ground rules

- All issues, pull requests, documentation and commit messages are in **English**.
- By contributing, you agree that your contributions are licensed under the
  project license, **AGPL-3.0** (see [LICENSE](LICENSE)).
- Be constructive, stay on topic, and assume good intent.

## Reporting issues

1. Search the [open and closed issues](https://github.com/EuroNyxi/laravel-app/issues?q=is%3Aissue)
   first to avoid duplicates.
2. Pick the matching issue form (bug report or feature request) and fill it out
   completely. Well-structured issues can be processed much faster.
3. Never include API keys, passwords or other secrets in issues. Redact them.

## Development setup

See [SETUP.md](SETUP.md) for local development (with and without DDEV) and
[docs/deployment.md](docs/deployment.md) for production deployment on a fresh
Debian server.

## Workflow

1. Work from an issue. If none exists for your change, create one first and let
   maintainers confirm the direction for larger features.
2. Create a branch named \`<issue-number>-<slug>\` (for example \`25-contribution-guide\`).
3. Keep commits in English, imperative mood, one logical change per commit.
   Pull requests are **squash-merged**; messy commit history is acceptable and
   will be condensed on merge.
4. Reference the issue in the PR description with \`Closes #N\` so it closes
   automatically.
5. All tests must pass. Run \`php artisan test\` locally; CI runs the full suite
   on every PR and on pushes to main.
6. Code style follows the existing code and Laravel conventions. Run
   \`vendor/bin/pint\` before submitting.

## Coding standards

- PHP 8.3+, Laravel 13, Livewire 4. Follow the patterns already present in
  \`app/\`.
- All Eloquent models use **UUID primary keys** (\`HasUuids\`). Never introduce
  auto-incrementing IDs.
- Livewire components: public properties are client-writable. Guard privileged
  components in \`mount()\`, \`render()\` and every action method, and mark
  internal state as \`#[Locked]\`.
- Secrets never live in code or fixtures: use \`.env\` and config only. API keys
  are stored encrypted and hidden from serialization.

## Adding a new messaging connector

The connector architecture is being designed in issue #4. Until that base
interface exists, treat the following as the expected path for a new connector
(e.g. Mattermost, Matrix, Nextcloud Talk, Rocket.Chat):

1. Read issue #4 and the existing connector issues to align on the interface.
2. Implement the connector class against the \`MessagingConnector\` base
   interface (send, receive/poll, configuration validation).
3. Add configuration values with sensible defaults and document every new
   environment variable in \`.env.example\`.
4. Cover the connector with feature tests. When faking HTTP responses, use a
   fake callback that returns a **fresh response per request** (a static fake
   response body is a one-shot stream in the test client).
5. Update the relevant documentation (\`docs/\`, README) and \`CHANGELOG.md\`.
6. Open a pull request referencing the connector issue.
