<?php

namespace Logivelle\Laravel;

use Illuminate\Console\Command;
use Logivelle\Sdk\Client;

final class DeployCommand extends Command
{
    protected $signature = 'logivelle:deploy {release?} {stream?}';

    protected $description = 'Report a deployment to a configured Logivelle stream';

    public function handle(Client $client): int
    {
        if (! config('logivelle.enabled')) {
            $this->error('Logivelle is disabled.');

            return self::FAILURE;
        }
        $stream = $this->argument('stream') ?? config('logivelle.default_stream');
        $status = $client->deployment((string) ($this->argument('release') ?? config('logivelle.release')), $stream);
        $this->line("Logivelle · $stream · $status");

        return $status === 'sent' ? self::SUCCESS : self::FAILURE;
    }
}
