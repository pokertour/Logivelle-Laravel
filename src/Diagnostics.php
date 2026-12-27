<?php

namespace Logivelle\Laravel;

use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Factory;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Log;
use Throwable;

final class Diagnostics
{
    private array $counts = [];

    private int $reports = 0;

    public static function register($app): void
    {
        $app->scoped(self::class);
        $events = $app['events'];
        if (config('logivelle.propagate')) {
            $app->afterResolving(Kernel::class, fn ($kernel) => $kernel->pushMiddleware(RequestId::class));
            if ($app->resolved(Kernel::class)) {
                $app->make(Kernel::class)->pushMiddleware(RequestId::class);
            }
            $app->afterResolving(Factory::class, function ($factory) {
                $factory->globalRequestMiddleware(function ($request) {
                    $id = app()->bound('request') ? request()->attributes->get('_logivelle_id') : null;
                    $host = strtolower($request->getUri()->getHost());

                    return $id && ! $request->hasHeader('X-Request-ID') && in_array($host, config('logivelle.hosts', []), true)
                        ? $request->withHeader('X-Request-ID', $id) : $request;
                });
            });
        }
        if (config('logivelle.failures')) {
            $events->listen(JobFailed::class, static function ($event) {
                try {
                    if ($event->job->resolveName() !== SendEvents::class) {
                        Log::error('Queued job failed', ['exception' => $event->exception, 'job' => $event->job->resolveName()]);
                    }
                } catch (Throwable) {
                }
            });
            $events->listen(ScheduledTaskFailed::class, static function ($event) {
                try {
                    Log::error('Scheduled task failed', ['exception' => $event->exception, 'logivelle_stream' => config('logivelle.streams.schedule.key') ? 'schedule' : config('logivelle.default_stream')]);
                } catch (Throwable) {
                }
            });
        }
        if (config('logivelle.slow_ms') || config('logivelle.repeats')) {
            $events->listen(QueryExecuted::class, static function ($event) {
                try {
                    if (! app(Delivery::class)->busy && ! app()->runningInConsole()) {
                        app(self::class)->query($event);
                    }
                } catch (Throwable) {
                }
            });
        }
    }

    public function query(QueryExecuted $event): void
    {
        if ($this->reports >= 10) {
            return;
        }
        $key = hash('sha256', $event->connectionName."\0".$event->sql);
        $threshold = config('logivelle.repeats');
        $slow = config('logivelle.slow_ms');
        $count = 0;
        if ($threshold > 1 && (isset($this->counts[$key]) || count($this->counts) < 256)) {
            $count = $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
        }
        $repeat = $threshold > 1 && $count === $threshold;
        if ($repeat || ($slow > 0 && $event->time >= $slow)) {
            $this->reports++;
            Log::warning($repeat ? 'Possible N+1 query' : 'Slow SQL query', ['duration_ms' => $event->time, 'query_id' => $key, 'occurrences' => $count]);
        }
    }
}
