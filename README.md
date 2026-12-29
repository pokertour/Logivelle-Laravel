# Logivelle Laravel

Laravel 13 integration for [Logivelle](https://github.com/pokertour/Logivelle), built on [Logivelle PHP](https://github.com/pokertour/Logivelle-PHP). Requires PHP 8.3+, cURL, mbstring and a Monolog-backed default channel.

[![Packagist](https://img.shields.io/packagist/v/logivelle/laravel)](https://packagist.org/packages/logivelle/laravel)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)

## Install from Packagist

Composer installs the PHP SDK automatically. Run this in the Laravel application root.

```sh
composer require logivelle/laravel
```

Package discovery registers the provider. Remove any older Logivelle listener or duplicate file collector for the same events. In Logivelle, open **Streams and settings** and create one API-enabled stream per destination. Add only the keys you need to the server environment. Keep them out of source control.

```dotenv
LOGIVELLE_URL=https://logs.example.org
LOGIVELLE_KEY_APP=replace_with_app_key
LOGIVELLE_KEY_SECURITY=replace_with_security_key
LOGIVELLE_KEY_SCHEDULE=replace_with_schedule_key
```

```sh
php artisan config:clear
php artisan logivelle:test
php artisan logivelle:test security
php artisan logivelle:test schedule
```

A successful test prints **sent** and exits with code zero. Verify the destination in Logivelle. Refresh cached configuration and restart persistent workers after changes.

## Send events

```php
use Illuminate\Support\Facades\Log;

Log::info('Application started');
Log::channel('security')->warning('Login failed', ['reason' => 'bad_password']);
Log::channel('schedule')->info('Backup completed');
```

The default channel sends to app. A configured security or schedule key enables that named channel. Existing local handlers are preserved. Newly created named channels send to Logivelle only. Select the schedule channel explicitly inside scheduled tasks. Use a single configured channel per call. Avoid stacking multiple routed channels together or adding a second exception reporter.

Laravel exceptions reported through the default logger include class, basename and line number. Exceptions suppressed by Laravel are not sent. During HTTP requests the handler reuses a valid X-Request-ID or creates a request-scoped ID. Pass a trusted request_id in log context for jobs or cross-service correlation. Treat inbound correlation values as untrusted metadata. An explicit logivelle_stream in context overrides routing. Never use user input to select a stream.

## Deferred delivery (v0.1.3+)

Automatic Monolog forwarding uses Laravel 13's `defer()->always()`. Local handlers run immediately. The package captures routing, request ID, channel and release when you log. Laravel runs the HTTP delivery after sending the response, including 4xx and 5xx responses, or at command completion and after a queued job attempt, including failures. Synchronous jobs use the enclosing lifecycle. No extra worker, queue connection or configuration is required.

Keep Laravel's default `Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks` middleware if you customize the global middleware stack. Restart persistent workers after upgrading. On an existing installation run `composer update logivelle/laravel` if your version constraint allows v0.1.3.

Each event still occupies the PHP worker during delivery. Pending callbacks live in memory until Laravel runs them. Abrupt process termination can lose events before the first attempt. Long-running commands without job boundaries can accumulate callbacks. Use a file channel with Logivelle Agent for continuous high-volume workloads. Direct PHP SDK calls, `logivelle:test` and `logivelle:flush` remain synchronous so callers can inspect delivery results.

## Custom channels and protection

**Use as many streams as you need.** The three supplied names are examples. Create one destination per stream in Logivelle and store a separate key for each. Adding a custom environment variable alone does not register a channel.

Run `php artisan vendor:publish --tag=logivelle-config`. Edit config/logivelle.php to map channel names to arbitrary local aliases and environment variable names. For example, add these entries before the return and inside the channels map respectively.

```php
$streams['billing'] = ['key' => env('MY_PAYMENTS_TOKEN'), 'mode' => 'standard'];
// In the channels array
// 'payments' => 'billing',
```

For this example, put the billing stream key in `MY_PAYMENTS_TOKEN` and add the uncommented mapping `'payments' => 'billing'` alongside existing channel mappings. Refresh the config cache and restart persistent workers. Run `php artisan logivelle:test billing` to test the alias, then `Log::channel('payments')->info('Invoice paid')` to test the channel. Verify both events in billing. Repeat with a new alias and key for every additional destination.

Each stream supports standard, signed, strict, hybrid and hybrid_strict. Consult the [signing and mTLS guide](https://github.com/pokertour/Logivelle-PHP#signing-and-mtls) before enabling a protected mode. Example for the security stream with Linux and OpenSSL 3.5+:

```dotenv
LOGIVELLE_MODE_SECURITY=hybrid
LOGIVELLE_DIR_SECURITY=/run/secrets/logivelle/security
```

Set mask in the published file to additional sensitive field names. The SDK masks common secret fields before sending or buffering. Protect free text, local logs and credentials separately. Use LOGIVELLE_RELEASE for deployment correlation. LOGIVELLE_ENABLED=false disables automatic forwarding. The default delivery timeout is 1500 ms per event, configurable via LOGIVELLE_TIMEOUT_MS.

## Retry outages

Set LOGIVELLE_BUFFER to an absolute, private persistent directory (0700) outside the web root, with PDO SQLite enabled. Use the same OS user for PHP and the scheduler. Add this to routes/console.php and run Laravel's scheduler.

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('logivelle:flush --limit=20')->everyMinute()->withoutOverlapping();
```

Inspect the command's sent, dropped and pending counts. Only transient failures are buffered. The local queue holds up to 1000 events for up to 24 hours, with possible duplicates on uncertain delivery. Drain it before changing URLs or tokens. See [buffer and privacy](https://github.com/pokertour/Logivelle-PHP#buffer-and-privacy).

## Development

From this repository run `composer install` and `composer test`. Tests use an isolated loopback receiver and Laravel logging, without production credentials.

## AI coding assistant prompt

> Integrate logivelle/laravel with the existing Laravel 13 logger. Preserve local outputs, use separate app, security and schedule keys, remove duplicate forwarding, and propagate request_id to jobs. Keep secrets in server environment variables. Test each configured destination with Artisan and never print tokens.

## License

The original code and documentation are available under the [MIT License](LICENSE). Keep the copyright and permission notice with copies or substantial portions of the software. Third-party components retain their own licenses. See the [Logivelle name and logo policy](https://github.com/pokertour/Logivelle/blob/main/TRADEMARKS.md).

## Optional delivery and diagnostics (0.1.4)

Existing installations can keep deferred forwarding. If you published the config, merge the new keys from config/logivelle.php, rebuild the config cache and restart workers. Direct SDK calls and Artisan diagnostics stay synchronous.

~~~dotenv
QUEUE_CONNECTION=database
LOGIVELLE_QUEUE=logivelle
LOGIVELLE_BATCH=10
LOGIVELLE_SLOW_MS=500
LOGIVELLE_SQL_REPEATS=10
LOGIVELLE_FAILURES=true
LOGIVELLE_PROPAGATE=true
LOGIVELLE_HOSTS=orders.internal,billing.internal
~~~

Enable each setting independently. Use an existing asynchronous Laravel connection with a working APP_KEY and a worker such as `php artisan queue:work --queue=logivelle`. Keep the regular application workers running. The queue name is optional. Sync, null and deferred drivers fall back to deferred HTTP. Jobs are encrypted and contain masked events and a destination fingerprint. Changing the URL or key discards old jobs. Transient errors retry after 10, 60 and 300 seconds. Monitor failed_jobs for terminal failures. Queue dispatch exceptions fall back to deferred delivery. Delivery can duplicate on uncertain outcomes. SQLite retries apply only outside the Laravel queue.

Batch size defaults to one. With a queue and size one, dispatch happens immediately. Larger sizes collect in memory until termination and split by stream, up to 50 events and 512 KiB per request. A crash before dispatch loses pending events. A rejected batch can affect every event in it. Leave batching off for long commands or strict ordering.

HTTP SQL monitoring records a query fingerprint, count and duration without bindings or SQL text. It checks up to 256 distinct statements for repeated SQL and emits up to ten warnings per request. Repetition is a clue for N+1. Both thresholds default to zero. Failure reporting adds job and scheduler failure events. Configure a schedule key to isolate scheduled failures. Laravel's own exception logger may also report the exception.

Propagation adds X-Request-ID to responses and Laravel HTTP client requests for exact lowercase hosts in LOGIVELLE_HOSTS. Configure trusted destinations only and avoid cross-host redirects. Incoming IDs are untrusted correlation hints. Existing outbound IDs take precedence.

### Git release markers

Set LOGIVELLE_RELEASE to the deployed commit SHA in the application environment. After each successful deployment run this once per affected stream from CI with the matching environment and credentials.

~~~sh
php artisan logivelle:deploy "$(git rev-parse HEAD)" app
~~~

With no arguments the command uses the configured release and default stream.
