<?php

use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;
use Logivelle\Laravel\FlushCommand;
use Logivelle\Laravel\LogivelleServiceProvider;
use Logivelle\Laravel\TestCommand;
use Symfony\Component\Console\Tester\CommandTester;

require __DIR__.'/server.php';
$app = new Application(dirname(__DIR__));
Facade::setFacadeApplication($app);
$app->instance('env', 'testing');
$app->instance('config', new Repository([
    'logging' => ['default' => 'single', 'channels' => ['single' => ['driver' => 'single', 'path' => "$dir/app.log"]]],
    'logivelle' => ['url' => $url, 'buffer' => $dir, 'streams' => ['app' => ['key' => 'first'], 'security' => ['key' => 'second'], 'schedule' => ['key' => 'third']]],
]));
$app->register(LogivelleServiceProvider::class);
Log::info('hello', ['request_id' => 'abc']);
Log::channel('security')->warning('failed', ['password' => 'very-secret', 'request_id' => 'abc']);
Log::channel('schedule')->info('backup');
Log::error('error', ['exception' => new Exception('test')]);
Log::info('ignored', ['logivelle_stream' => 'unknown']);
check(str_contains(file_get_contents("$dir/app.log"), 'hello'), 'local output');
$lines = file("$dir/requests");
check(count($lines) === 4 && ! str_contains(implode('', $lines), 'very-secret'), 'exactly four redacted events');
$events = array_map(fn ($line) => json_decode($line, true), $lines);
check(array_column($events, 0) === ['Bearer first', 'Bearer second', 'Bearer third', 'Bearer first'], 'routing');
check($events[1][1]['request_id'] === 'abc' && $events[3][1]['exception']['class'] === 'Exception', 'metadata');
$command = new TestCommand;
$command->setLaravel($app);
$tester = new CommandTester($command);
check($tester->execute(['stream' => 'security']) === 0 && str_contains($tester->getDisplay(), 'sent'), 'test command');
check($tester->execute(['stream' => 'missing']) === 1, 'missing destination');
file_put_contents("$dir/status", '503');
Log::warning('buffer me');
unlink("$dir/status");
$flush = new FlushCommand;
$flush->setLaravel($app);
$tester = new CommandTester($flush);
check($tester->execute([]) === 0 && json_decode($tester->getDisplay(), true)['sent'] === 1, 'flush command');
$app->instance('request', Request::create('/checkout'));
(new ReflectionProperty($app, 'isRunningInConsole'))->setValue($app, false);
Log::info('request one');
Log::channel('security')->warning('request one security');
$app->instance('request', Request::create('/next'));
Log::info('request two');
$ids = array_map(fn ($line) => json_decode($line, true)[1]['request_id'], array_slice(file("$dir/requests"), -3));
check($ids[0] && $ids[0] === $ids[1] && $ids[2] !== $ids[0], 'request lifetime');
echo "Laravel SDK OK\n";
