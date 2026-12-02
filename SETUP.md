# EuroNyxi Setup

EuroNyxi is a plain Laravel 13 application (PHP >= 8.3, Node >= 20, sqlite by
default). You can run it locally with DDEV or directly with PHP and Composer.

## Table of Contents

- [Local Development with DDEV](#local-development-with-ddev)
- [Local Development without DDEV](#local-development-without-ddev)
- [First Start: Onboarding](#first-start-onboarding)
- [Configuration Reference](#configuration-reference)
- [Server Deployment](#server-deployment)

---

## Local Development with DDEV

### Prerequisites
- [DDEV](https://ddev.com/) installed
- Docker running locally

### 1. Clone the Project
```bash
git clone https://github.com/EuroNyxi/laravel-app.git
cd laravel-app
```

### 2. Start DDEV
```bash
ddev start
```

### 3. Install Dependencies
```bash
ddev composer install
ddev exec php artisan key:generate
ddev exec php artisan migrate
```

The database is sqlite by default, so no external database service is needed.

### 4. Access Services
- **Laravel:** [https://euronyxi-laravel-app.ddev.site](https://euronyxi-laravel-app.ddev.site)
- **Mailpit:** [http://euronyxi-laravel-app.ddev.site:8025](http://euronyxi-laravel-app.ddev.site:8025)
- **Vite/Livereload:** [http://localhost:5175](http://localhost:5175)

### 5. Enable Xdebug (Optional)
```bash
ddev xdebug on
```

---

## Local Development without DDEV

```bash
git clone https://github.com/EuroNyxi/laravel-app.git
cd laravel-app
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm install
npm run dev     # or: npm run build
php artisan serve
```

Running the test suite:

```bash
php artisan test
vendor/bin/pint --test app tests config
```

---

## First Start: Onboarding

After registering the first account, EuroNyxi walks you through a two-step
onboarding:

1. **Connect a provider.** Choose **Hetzner Inference**, **Mistral AI** or any
   other OpenAI-compatible endpoint. The base URL is prefilled for the known
   providers (and editable), and the API key is stored encrypted. EuroNyxi
   then loads the available models from the provider's `/v1/models`
   endpoint. If the endpoint cannot be reached, a curated fallback list is
   offered and the model name can always be entered by hand.
2. **Pick a model and name your agent.** The selected model is stored together
   with the endpoint you entered, so the chat talks to exactly the API you
   configured.

The catalogue read uses the OpenAI-compatible `GET {base-url}/models`
route with Bearer authentication (Hetzner Inference and Mistral both support
it).

---

## Configuration Reference

All configuration lives in `.env` (see `.env.example` for the full
list):

- `APP_*`: standard Laravel settings.
- `DB_*`: sqlite by default; MySQL/Postgres work out of the box.
- `CACHE_STORE` / `SESSION_DRIVER` / `QUEUE_CONNECTION`:
  `database` by default, one less moving part for small installations.
- `SANDBOX_*`: sandboxed shell execution for agents (disabled by default in dev; install.sh sets SANDBOX_ENABLED=true in production and mounts the host timezone database read-only via SANDBOX_MOUNT_ZONEINFO,
  requires Docker; see `docs/sandbox.md`).
- `SKILLS_*`: skill marketplace and import limits (see
  `docs/skills.md`).

---

## Server Deployment

A production installation guide and an installation script for a fresh Debian
server live in `docs/deployment.md`.
