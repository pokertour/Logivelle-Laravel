<?php

namespace Logivelle\Laravel;

use Illuminate\Console\Command;
use Logivelle\Sdk\Client;

final class TestCommand extends Command
{
    protected $signature = 'logivelle:test {stream?}';

    protected $description = 'Send a connection test to a configured Logivelle stream';

    public function handle(Client $client): int
    {
        if (! config('logivelle.enabled')) {
            $this->error('Logivelle is disabled.');

            return self::FAILURE;
        }
        $stream = $this->argument('stream') ?? config('logivelle.default_stream');
        $status = $client->send('Logivelle connection test', 'info', $stream);
        $this->line("Logivelle · $stream · $status");

        return $status === 'sent' ? self::SUCCESS : self::FAILURE;
    }
}
