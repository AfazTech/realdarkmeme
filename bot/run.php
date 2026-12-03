<?php
declare(strict_types=1);
require __DIR__.'/vendor/autoload.php';

use StudioBot\{Bridge,Runtime,StudioProvider};
use Reactor\Core\App;
use Reactor\Core\Bootstrappers\{MiddlewareBootstrapper,RouterBootstrapper};
use Revolt\EventLoop;

try {
    $bridge=new Bridge();
    $config=Runtime::config($bridge);
    $client=Runtime::client($config);
    $identity=$client->getMe()->await();
    if((string)($identity['result']['id']??'')!==$config['bot_id'])throw new RuntimeException('Identity mismatch');
    $handlers=[['directory'=>__DIR__.'/src/Handlers','namespace'=>'StudioBot\\Handlers']];
    $middleware=[['directory'=>__DIR__.'/src/Middleware','namespace'=>'StudioBot\\Middleware']];
    $app=new App(basePath:__DIR__,handlerSources:$handlers,middlewareSources:$middleware,
        providers:[new StudioProvider($bridge,$client)],
        bootstrappers:[new MiddlewareBootstrapper($middleware),new RouterBootstrapper($handlers)]);
    EventLoop::repeat(10,function()use($bridge,$config){if(!Runtime::unchanged($bridge,$config))exit(0);});
    fwrite(STDOUT,"Management bot initialized\n");
    $app->start();
} catch(Throwable) {
    fwrite(STDERR,"Management bot stopped; check configuration and Telegram connectivity.\n");
    exit(1);
}
