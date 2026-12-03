<?php
declare(strict_types=1);
require __DIR__.'/vendor/autoload.php';

use StudioBot\{Bridge,Runtime};
use function Amp\delay;
$labels=['telegram.received'=>'New video received','telegram.download_failed'=>'Video download failed',
    'render.ready'=>'Video ready for review','render.failed'=>'Rendering failed',
    'publish.sent'=>'Publication sent','publish.failed'=>'Publication failed','publish.uncertain'=>'Publication outcome uncertain. Check the destination before retrying.'];
try {
    $bridge=new Bridge();
    $config=Runtime::config($bridge);
    $client=Runtime::client($config);
    $identity=$client->getMe()->await();
    if((string)($identity['result']['id']??'')!==$config['bot_id'])throw new RuntimeException('Identity mismatch');
    fwrite(STDOUT,"Notification service initialized\n");
    $backoff=[];
    while(Runtime::unchanged($bridge,$config)){
        foreach($bridge->request('events') as $event){
            $id=$event['telegram_id'];
            if(($backoff[$id]??0)>time())continue;
            try {
                $auth=$bridge->request('auth',['telegram_id'=>$id]);
                if(!$auth['notifications'])continue;
                $text=($labels[$event['event']]??'Studio event').($event['video_id']?"\nVideo #".$event['video_id']:'');
                $keyboard=$event['video_id']?['inline_keyboard'=>[[['text'=>'Open video','callback_data'=>'rdm:video:'.$event['video_id'].':0']]]]:null;
                $client->sendMessage($id,$text,$keyboard,protectContent:true)->await();
                $bridge->request('ack',['telegram_id'=>$id,'event_id'=>$event['event_id']]);
                unset($backoff[$id]);
            }catch(Throwable){$backoff[$id]=time()+60;}
        }
        delay(5);
    }
} catch(Throwable) {
    fwrite(STDERR,"Notification service stopped; check configuration and Telegram connectivity.\n");
    exit(1);
}
