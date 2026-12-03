<?php
namespace StudioBot;
use Neili\{Client,Settings};
final class Runtime {
    public static function client(array $config,int $timeout=90): Client {
        return new Client((new Settings())->setAccessToken($config['token'])
            ->setApiUrl('https://api.telegram.org/bot')->setApiVerifySSL(true)
            ->setTimeout($timeout,8)->setPollerTimeout(20)->setPollerMaxConcurrency(4)
            ->setPollerAllowedUpdates(['message','callback_query']));
    }
    public static function config(Bridge $bridge): array {
        while(true){
            try {
                $c=$bridge->request('config');
                if(($c['configured']??false)&&($c['enabled']??false)){
                    $bridge->generation($c['generation']);
                    return $c;
                }
            }catch(\Throwable){}
            \Amp\delay(5);
        }
    }
    public static function unchanged(Bridge $bridge,array $config): bool {
        try {
            $new=$bridge->request('config');
            return ($new['enabled']??false)&&hash_equals($config['generation'],$new['generation']??'');
        } catch(\Throwable) {return false;}
    }
}
