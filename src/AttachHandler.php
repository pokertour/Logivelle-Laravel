<?php

namespace Logivelle\Laravel;

use Illuminate\Log\Logger;
use Monolog\Logger as Monolog;

final class AttachHandler
{
    public function __invoke(Logger $logger, string $stream): void
    {
        $engine = $logger->getLogger();
        if (! $engine instanceof Monolog) {
            return;
        }
        // A stack can inherit our handler from its child channels.
        $handlers = array_filter($engine->getHandlers(), fn ($h) => ! ($h instanceof Handler));
        $engine->setHandlers([new Handler($stream), ...$handlers]);
    }
}
