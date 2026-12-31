# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).


## [0.1.2] - 2026-12-31

### Security

- Updated npm dev dependencies, fixing 13 vulnerabilities (3 critical) flagged by npm audit: vite 7.0.7 -> 7.3.8 (RCE when the dev server is network-exposed, path traversal, arbitrary file read), shell-quote via concurrently (command injection), postcss (XSS via unescaped style tags), plus browserslist, esbuild, postcss-selector-parser, baseline-browser-mapping, axios and related transitive dev dependencies. npm audit now reports 0 vulnerabilities. (GH-72)

## [0.1.1] - 2026-12-31

### Security

- Updated livewire/livewire to 4.4.14, fixing a critical unauthenticated RCE vulnerability affecting Livewire 4.3.2 - 4.4.13 (WithPagination component abuse). (GH-69)

## [0.1.0] - 2026-12-02

Initial public release.

### Added

- Guided onboarding wizard: provider selection (Hetzner, Mistral, custom base URL),
  live model discovery via the provider's \`/v1/models\` endpoint, encrypted API-key
  handoff between steps.
- Chat with streamed responses, parallel sessions, and per-chat history.
- Skill system: marketplace with a GitHub-backed catalogue, sideloading (ZIP and
  directory import with hardened validation), per-agent enablement, and encrypted
  skill secrets.
- Sandboxed shell: Docker-based execution for agent shell tools
  (no network, read-only rootfs, dropped capabilities, resource limits).
- MCP client: connect external MCP servers (stdio and HTTP) and use their tools
  in the chat loop.
- Admin area: departments, agent configuration management, and API-key management
  with masked keys and role-guarded access.
- Deployment: one-command \`install.sh\` for fresh Debian servers (nginx, PHP-FPM,
  Let's Encrypt, Docker sandbox, UFW) plus \`docs/deployment.md\` and \`SETUP.md\`.
- CI: test suite and Composer lock auto-update workflows on GitHub Actions.
