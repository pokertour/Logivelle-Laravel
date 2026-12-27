<?php

namespace Logivelle\Laravel;

use Illuminate\Contracts\Bus\Dispatcher;
use Logivelle\Sdk\Client;
use Throwable;

use function Illuminate\Support\defer;

final class Delivery
{
    private array $pending = [];

    public bool $busy = false;

    public function __construct(private Client $client) {}

    public function add(string $stream, ?string $event): void
    {
        if ($this->busy || $event === null) {
            return;
        }

        $size = max(1, min(50, (int) config('logivelle.batch', 1)));
        $queue = config('logivelle.queue');
        $connection = config('queue.default');
        if (in_array(config("queue.connections.$connection.driver", $connection), ['sync', 'null', 'deferred'], true)) {
            $queue = null;
        }
        if ($size === 1 && $queue) {
            $this->send($stream, [$event], $queue);

            return;
        }
        if ($size === 1) {
            defer(fn () => $this->send($stream, [$event], null))->always();

            return;
        }
        if (! $this->pending) {
            defer(function () use ($size, $queue) {
                $pending = $this->pending;
                $this->pending = [];
                foreach ($pending as $stream => $events) {
                    $batch = [];
                    $bytes = 0;
                    foreach ($events as $event) {
                        if (count($batch) >= $size || $bytes + strlen($event) > 524200) {
                            $this->send($stream, $batch, $queue);
                            $batch = [];
                            $bytes = 0;
                        }
                        $batch[] = $event;
                        $bytes += strlen($event);
                    }
                    $this->send($stream, $batch, $queue);
                }
            })->always();
        }
        $this->pending[$stream][] = $event;
    }

    private function send(string $stream, array $events, ?string $queue): void
    {
        $this->busy = true;
        try {
            if ($queue) {
                app(Dispatcher::class)->dispatch(new SendEvents($stream, $this->client->route($stream), $events, $queue));
            } else {
                $this->client->sendPrepared($stream, $events);
            }
        } catch (Throwable) {
            if ($queue) {
                if (config('logivelle.batch', 1) > 1) {
                    $this->client->sendPrepared($stream, $events);
                } else {
                    defer(fn () => $this->send($stream, $events, null))->always();
                }
            }
        } finally {
            $this->busy = false;
        }
    }
}
