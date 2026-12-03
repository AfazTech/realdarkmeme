<?php
namespace StudioBot;
use Neili\{Client,Poller};
use Reactor\Contracts\{ServiceProviderInterface,LoggerInterface};
use Reactor\Core\Container;
final class StudioProvider implements ServiceProviderInterface {
    public function __construct(private Bridge $bridge,private Client $client){}
    public function register(Container $c): void {
        $c->instance(LoggerInterface::class,new SafeLogger());
        $c->instance(Bridge::class,$this->bridge);
        $c->instance(Client::class,$this->client);
        $c->singleton(Poller::class,fn()=>new Poller($this->client));
    }
    public function boot(Container $c): void {}
}
