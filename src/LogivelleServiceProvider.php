<?php

namespace Logivelle\Laravel;

use Illuminate\Support\ServiceProvider;
use Logivelle\Sdk\Client;
use Monolog\Handler\NullHandler;

final class LogivelleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/logivelle.php', 'logivelle');
        $config = $this->app['config'];
        $this->app->singleton(Client::class, static fn ($app) => new Client(
            (string) $config->get('logivelle.url'),
            $config->get('logivelle.streams'),
            $app->environment(),
            $config->get('logivelle.buffer'),
            $config->get('logivelle.timeout_ms'),
            $config->get('logivelle.mask'),
        ));
        if (! $config->get('logivelle.enabled') || ! $config->get('logivelle.url')) {
            return;
        }
        $this->app->scoped(Delivery::class);
        $routes = $config->get('logivelle.channels');
        $routes[$config->get('logging.default')] ??= $config->get('logivelle.default_stream');
        foreach ($routes as $channel => $stream) {
            if (! $config->get("logivelle.streams.$stream.key")) {
                continue;
            }
            $path = "logging.channels.$channel";
            $settings = $config->get($path, ['driver' => 'monolog', 'handler' => NullHandler::class]);
            $tap = AttachHandler::class.':'.$stream;
            if (! in_array($tap, $settings['tap'] ?? [], true)) {
                $settings['tap'][] = $tap;
            }
            $config->set($path, $settings);
        }
    }

    public function boot(): void
    {
        if (config('logivelle.enabled') && config('logivelle.url')) {
            Diagnostics::register($this->app);
        }
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/logivelle.php' => config_path('logivelle.php')], 'logivelle-config');
            $this->commands([TestCommand::class, FlushCommand::class, DeployCommand::class]);
        }
    }
}
