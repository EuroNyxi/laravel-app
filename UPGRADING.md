# Upgrading EuroNyxi

## Laravel 12 to 13 (December 2026)

Applied changes per the official upgrade guide: <https://laravel.com/docs/13.x/upgrade>

- **Dependencies**: `laravel/framework` `^13.0`, `laravel/tinker` `^3.0`, `phpunit/phpunit` `^12.0`, and `laravel/breeze` `^2.4.0` (first Breeze line compatible with Laravel 13). `nunomaduro/collision` `^8.6`, `laravel/pail` `^1.2.2` and `laravel/sail` `^1.41` already resolve to Laravel 13-compatible releases.
- **PHP**: minimum raised to `^8.3` (Laravel 13 requirement).
- **Request forgery protection**: the CSRF middleware was renamed from `VerifyCsrfToken` to `PreventRequestForgery`. This app does not reference the middleware directly, so no code change was required.
- **Cache hardening**: added `'serializable_classes' => false` to `config/cache.php`. This new Laravel 13 option only allows scalar and array values to be unserialized from cache, hardening against PHP object injection if `APP_KEY` is leaked. If you ever intentionally store PHP objects in the cache, allowlist their class names there.
- **Cache prefixes and session cookie names**: this app defines its cache prefix in `config/cache.php`, so the framework-level fallback change does not apply.

### After pulling this branch

```bash
composer install
php artisan migrate
npm install && npm run build
php artisan test
```
