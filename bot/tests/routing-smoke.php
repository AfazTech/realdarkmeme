<?php
/** Run against a fresh unconfigured test database, never production. */
require dirname(__DIR__).'/vendor/autoload.php';
use Reactor\Testing\{FakeTelegram,UpdateFactory};
use Reactor\Core\App;
use Reactor\Core\Bootstrappers\{MiddlewareBootstrapper,RouterBootstrapper};
use StudioBot\{Bridge,StudioProvider};

$bridge=new Bridge();
$config=$bridge->request('config');
if($config['configured']||$config['enabled'])throw new RuntimeException('Use a fresh unconfigured test database.');
$fake=new FakeTelegram();
$client=$fake->client();
$handlers=[['directory'=>dirname(__DIR__).'/src/Handlers','namespace'=>'StudioBot\\Handlers']];
$middleware=[['directory'=>dirname(__DIR__).'/src/Middleware','namespace'=>'StudioBot\\Middleware']];
$app=new App(basePath:dirname(__DIR__),handlerSources:$handlers,middlewareSources:$middleware,providers:[new StudioProvider($bridge,$client)],bootstrappers:[new MiddlewareBootstrapper($middleware),new RouterBootstrapper($handlers)]);
$app->processUpdate(UpdateFactory::message(111,'/videos'));
$client->flush();
$requests=$fake->requests();
if(!str_contains(end($requests)['params']['text']??'','disabled'))throw new RuntimeException('Expected the disabled bot rejection.');
echo "Reactor command routing and bridge: PASS\n";
$before=count($requests);
$app->processUpdate(UpdateFactory::message(111,'/videos',-999));
$client->flush();
if(count($fake->requests())!==$before)throw new RuntimeException('Group update was not ignored.');
echo "Private chat restriction: PASS\n";
$app->processUpdate(UpdateFactory::callback(111,'rdm:video:1:0'));
$client->flush();
$requests=$fake->requests();
if(!str_contains(end($requests)['params']['text']??'','disabled'))throw new RuntimeException('Expected disabled callback rejection.');
echo "Reactor callback routing: PASS\n";
