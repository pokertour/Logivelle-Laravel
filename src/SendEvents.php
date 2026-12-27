<?php

namespace Logivelle\Laravel;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Logivelle\Sdk\Client;
use RuntimeException;

final class SendEvents implements ShouldBeEncrypted, ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 4;

    public array $backoff = [10, 60, 300];

    public function __construct(
        private string $stream,
        private string $route,
        private array $events,
        public string $queue,
    ) {}

    public function handle(Client $client): void
    {
        if (! config('logivelle.enabled') || ! hash_equals($this->route, $client->route($this->stream))) {
            return;
        }
        $status = $client->sendPrepared($this->stream, $this->events, false);
        if (in_array($status, ['retry', 'failed'], true)) {
            if ($this->job && $this->attempts() < $this->tries) {
                $this->release($this->backoff[max(0, $this->attempts() - 1)]);

                return;
            }
        }
        if ($status !== 'sent') {
            $this->fail(new RuntimeException('Logivelle delivery: '.$status));
        }
    }
}
