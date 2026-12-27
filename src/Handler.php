<?php

namespace Logivelle\Laravel;

use Logivelle\Sdk\Client;
use Monolog\Handler\AbstractHandler;
use Monolog\LogRecord;
use Throwable;

use function Illuminate\Support\defer;

final class Handler extends AbstractHandler
{
    private bool $busy = false;

    public function __construct(private readonly string $stream)
    {
        parent::__construct();
    }

    public function handle(LogRecord $record): bool
    {
        if ($this->busy) {
            return false;
        }
        $this->busy = true;
        try {
            $context = $record->context;
            $stream = $context['logivelle_stream'] ?? $this->stream;
            unset($context['logivelle_stream']);
            $id = $context['request_id'] ?? null;
            unset($context['request_id']);
            if (app()->bound('request') && ! app()->runningInConsole()) {
                $request = app('request');
                $correlation = $request->attributes->get('_logivelle_id') ?? $request->header('X-Request-ID');
                if (! is_string($correlation) || ! preg_match('/^[a-zA-Z0-9._:-]{1,128}$/D', $correlation)) {
                    $correlation = bin2hex(random_bytes(16));
                }
                $request->attributes->set('_logivelle_id', $correlation);
                $id ??= $correlation;
            }
            $message = $record->message;
            if ($message === '' && ($context['exception'] ?? null) instanceof Throwable) {
                $message = $context['exception']::class;
            }
            // Capture the destination and request metadata before Laravel changes scope.
            $client = app(Client::class);
            $level = strtolower($record->level->getName());
            $channel = $record->channel;
            $release = config('logivelle.release');

            defer(function () use ($client, $message, $level, $stream, $context, $id, $channel, $release): void {
                $this->busy = true;
                try {
                    $client->send($message, $level, $stream, $context, $id, ['channel' => $channel], $release);
                } catch (Throwable) {
                    // Reporting a delivery failure through this logger would enqueue it again.
                } finally {
                    $this->busy = false;
                }
            })->always();
        } catch (Throwable) {
            // Logging failures must never interrupt the local handlers.
        } finally {
            $this->busy = false;
        }

        return false;
    }
}
