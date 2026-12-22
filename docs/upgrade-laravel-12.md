# Upgrade to Laravel 12

The application moved from Laravel 8 (out of support, 78 security advisories
reported by `composer audit`) to **Laravel 12.69** on 2026-10-04, and to
**12.77** on 2026-12-22 (see [Corrections](#corrections-2026-12-22)).
`composer audit` reported no advisories on 2026-12-22. New ones are published
all the time, so run it again before every deployment.

The application keeps its existing structure (`app/Http/Kernel.php`,
`app/Console/Kernel.php`, the providers listed in `config/app.php`). Laravel 12
still supports that structure, so the newer, slimmer skeleton was not adopted.

## Requirements

- **PHP 8.2 or newer** (was 8.1). `composer.json` sets `config.platform.php` to
  8.2.0, so dependencies are always resolved for 8.2 whatever PHP version runs
  `composer update`. Keep that setting in step with `require.php`.
  - PHP 8.3: the full test suite passes with the current lock file.
  - PHP 8.2: the dependencies resolve, every application file parses and the
    application boots; the full suite has not been run on it.
- The same PHP extensions as before, plus those Laravel 12 requires
  (`ctype`, `filter`, `hash`, `mbstring`, `openssl`, `session`, `tokenizer`).

## Dependency changes

| Package | Before | After | Notes |
|---|---|---|---|
| `laravel/framework` | 8.83 | 12.69 | |
| `laravel/sanctum` | 2 | 4 | The existing `personal_access_tokens` migration is unchanged. |
| `laravel/tinker` | 2.5 | 2.10 | |
| `spatie/laravel-permission` | 5 | 6 | Middleware namespace is `Spatie\Permission\Middleware`; config replaced with the v6 default (ours had no custom settings). |
| `maatwebsite/excel` | 3.1 | 3.1.64+ | Same major version. |
| `kyslik/column-sortable` | 6 | 7 | Same API. |
| `guzzlehttp/guzzle` | 7.0 | 7.8+ | |
| `fruitcake/laravel-cors` | 2 | removed | Laravel's built-in `Illuminate\Http\Middleware\HandleCors` reads the same `config/cors.php`. |
| `psr/simple-cache` | pinned 1.0 | unpinned | The pin conflicted with Laravel 12. |
| `laravelcollective/html` | 6 | removed earlier | Abandoned; replaced by plain Blade forms. |
| `livewire/livewire` | 2 | removed earlier | Unused. |
| `facade/ignition` (dev) | 2 | `spatie/laravel-ignition` 2 | Its successor. |
| `phpunit/phpunit` (dev) | 9 | 11 | |
| `nunomaduro/collision` (dev) | 5 | 8 | |
| `barryvdh/laravel-debugbar` (dev) | 3.6 | 3.16 | |

## Code changes

- **`app/Http/Kernel.php`**: built-in CORS middleware; Spatie 6 middleware
  namespace; `$routeMiddleware` renamed to `$middlewareAliases`.
- **Passwords**: `User` uses the `hashed` cast instead of a
  `setPasswordAttribute` mutator that always called `bcrypt()`. The cast hashes
  plain-text passwords and leaves existing hashes untouched. With the mutator,
  any framework code that writes an already-hashed password (Laravel 11+
  re-hashes passwords on `Auth::attempt` when the cost changes) would have
  hashed it twice and locked the user out. Existing cost-10 hashes keep
  working; a test checks this.
- **Permission tables migration**: refreshed from the v6 stub under the same
  filename. It creates the same tables and columns, and creates nothing when
  the tables are already there.
- **Tests**: PHPUnit 11 needs static data providers and `#[DataProvider]`
  attributes; `phpunit.xml` uses `<source>` instead of `<coverage>`; the user
  factory hashes its default password once with `Hash::make`.

Behaviour is unchanged: all tests pass, including the 226 recorded
distribution scenarios and a smoke test that renders the pages.

## Deploying

These steps were rehearsed on 2026-12-22 in a clean copy with PHP 8.3 and
MariaDB 10.11 (`--no-dev`, `APP_DEBUG=false`, cached config, routes and views).

1. Make sure the server runs **PHP 8.2+**.
2. Deploy the code, then:
   ```
   composer install --no-dev --optimize-autoloader
   rm -f bootstrap/cache/*.php          # cached package/provider lists from Laravel 8
   php artisan migrate                  # an existing database records the permission tables migration and gets two unique keys
   php artisan optimize:clear
   ```
3. If you cache config or routes in production, rebuild them:
   `php artisan config:cache && php artisan route:cache`.
4. Log in and run one distribution on a copy of production data to confirm.

Rollback: redeploy the previous commit and run `composer install` again. The two
unique keys can stay; the earlier code works with them.

## Corrections (2026-12-22)

Installing the project on PHP 8.3 showed that the October upgrade did not
deliver what this page said:

- **It needed PHP 8.4.1, not 8.2.** `composer update` had run on PHP 8.4, so the
  lock file held seven packages that refuse PHP 8.2 (six Symfony 8.1 packages
  that need 8.4.1, and `maennchen/zipstream-php` 3.2.2 that needs 8.3).
  `composer install` failed on PHP 8.2 and 8.3. Pinning the platform to 8.2.0
  and updating within the existing version constraints fixed it.
- **"No advisories" had expired.** By December, `composer audit` listed 86
  advisories in 14 of the locked packages (13 rated high). The same update
  brings it back to none.
- **The rooms page still crashed on Linux.** `RoomsController` imported
  `App\Models\room`. The smoke test did not notice, because earlier code in the
  same process had already loaded the class under its real name.
  `ClassNameCaseTest` now checks the spelling of every reference to an
  application class.

- **`php artisan migrate` failed on the existing database** ("table
  'permissions' already exists"). The page said databases that had the tables
  would skip the migration, but the latest existing database has the tables
  without a record of the migration. The migration now does nothing when the
  tables exist (`ExistingDatabaseMigrationTest`).

If you deployed the October version on PHP 8.4.1 or newer it works, but update
to get the security fixes.

After these corrections, the migrations and every page were run against a local
copy of the existing database, and all of them succeeded. The one slow page is
the Excel export: 22 seconds and 6,104 queries for the real rotation.
