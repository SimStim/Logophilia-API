# Logophilia-API

Just a simple API for Logophilia.EU. No framework; Composer is used only for PSR-4
autoloading.

## Documentation

- [Endpoint reference](docs/ENDPOINTS.md)

## Requirements

- PHP 8.5 or newer
- Composer
- Writable `downloads/` and `uploads/` directories (the API refuses to start if either is missing)

## Development

```sh
composer install
composer test           # PHPUnit + the process-level suite
composer test:phpunit   # PHPUnit only (tests/Unit + tests/Integration)
composer test:process   # the original harness (tests/run.php)
composer coverage       # PHPUnit with an Xdebug line-coverage report
```

Coverage needs Xdebug in `coverage` mode; the `coverage` script sets
`XDEBUG_MODE=coverage` for that invocation. PhpStorm uses the same data via
*Run → … with Coverage*.

## Project structure

- `public/index.php` — bootstrap, middleware, routing
- `src/Config.php` — every runtime value: paths, API keys, limits, recipients
- `src/Controllers/` — read the `Request`, call services, return a `Result`
- `src/Services/` — email verification, mail, submissions, downloads
- `src/Middleware/` — CORS, API key authentication, rate limiting
- `src/Http/` — `Request` input, `Result` response data, `Responder` emitter
- `tests/Unit/` — PHPUnit tests with mail/DNS seams
- `tests/Integration/` — HTTP smoke test against the real bootstrap
- `tests/run.php` — process-level suite (concurrency, rate limiting, DNS)

## Security

This API is restricted to requests originating from `logophilia.eu`.

- **CORS**: Allowed for `https://logophilia.eu` and `https://www.logophilia.eu`.
- **API Keys**: All requests must include an `X-Api-key` header with a valid key. Keys live in the gitignored
  `.env` file, which `App\Config::fromEnvironment()` reads as INI (`parse_ini_file()`) once per request — no
  dotenv package. The website uses `HTTP_X_API_KEY` (changed by hand). The mobile app uses the `API_APP_KEYS`
  list: comma-separated, newest first — the first entry is the current app key, later entries are stale.
- **App Key Rotation**: The app always calls `GET /` first. When it authenticates with a stale app key, the
  greeting response carries `"usha": "<current app key>"` (Sanskrit for dawn), and the app switches to it
  before touching other endpoints; stale keys are refused everywhere else. To rotate: generate a key
  (`php -r 'echo bin2hex(random_bytes(32));'`), prepend it to `API_APP_KEYS`, save — effective on the next
  request, no restart. Remove stale entries only when old installs can be assumed gone: removing one revokes
  it immediately. Holders of the current app key, the website key, or no key never receive a key in a response.
- **Referrer Check**: Requests without an `Origin` header (e.g., direct navigation) must have a `Referer` from the
  allowed domains.
- **Native Clients**: A mobile app that sends the reserved `X-Client: eu.logophilia.hermes` header (exact value) is
  exempt from the CORS and Referrer checks. The header is not CORS-safelisted, so a web page cannot reach the
  exemption. API key and rate limiting still apply.
- **Middleware**: Handled by `App\Middleware\CorsMiddleware`, `App\Middleware\AuthMiddleware`, and
  `App\Middleware\RateLimitMiddleware`.
- **Rate Limiting**: POST endpoints are limited per client IP and route (4 per hour) by `App\Middleware\RateLimitMiddleware`.
- **Download Safety**: Hidden files, `.hash` files, `.sent` counters, symlinks, and paths outside `downloads/` are rejected.
- **Error Handling**: Uncaught exceptions are logged server-side and returned as a generic JSON `500` response.
- **Tests**: `composer install` once, then `composer test` (or `php tests/run.php`) runs the test suite (guards, atomic counters, rate limiter, email guard, API key check).
