<?php

namespace Logivelle\Laravel;

use Illuminate\Console\Command;
use Logivelle\Sdk\Client;

final class FlushCommand extends Command
{
    protected $signature = 'logivelle:flush {--limit=20}';

    protected $description = 'Retry pending Logivelle deliveries';

    public function handle(Client $client): int
    {
        if (! config('logivelle.enabled') || ! config('logivelle.buffer')) {
            $this->error('Logivelle or its buffer is disabled.');

            return self::FAILURE;
        }
        $report = $client->flush(max(1, min(1000, (int) $this->option('limit'))));
        $this->line(json_encode($report));

        return $report['dropped'] ? self::FAILURE : self::SUCCESS;
    }
}
