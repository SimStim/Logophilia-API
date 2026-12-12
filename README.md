# Logophilia-API

Just a simple API for Logophilia.EU. No framework, no external dependencies.

## Security

This API is restricted to requests originating from `logophilia.eu`.

- **CORS**: Allowed for `https://logophilia.eu` and `https://www.logophilia.eu`.
- **API Keys**: All requests must include an `X-Api-key` header with a valid key. Keys live in the gitignored
  `.env` file, which is read directly as INI (`parse_ini_file()`) on every request — no dotenv package. The
  website uses `HTTP_X_API_KEY` (changed by hand). The mobile app uses the `API_APP_KEYS` list:
  comma-separated, newest first — the first entry is the current app key, later entries are stale.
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
- **Middleware**: Handled by `App\Middleware\CorsMiddleware` and `App\Middleware\AuthMiddleware`.
- **Rate Limiting**: POST endpoints are limited per client IP and route (4 per hour) by `App\Middleware\RateLimitMiddleware`.
- **Tests**: `composer install` once, then `composer test` (or `php tests/run.php`) runs the test suite (guards, atomic counters, rate limiter, email guard, API key check).
