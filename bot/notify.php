<?php
declare(strict_types=1);
require __DIR__.'/vendor/autoload.php';

use StudioBot\{Bridge,Runtime};
use Neili\Media;
use function Amp\delay;

try {
    $bridge=new Bridge();
    $config=Runtime::config($bridge);
    $client=Runtime::client($config,900);
    $identity=$client->getMe()->await();
    if((string)($identity['result']['id']??'')!==$config['bot_id'])throw new RuntimeException('Identity mismatch');
    fwrite(STDOUT,"Ready video notification service initialized\n");
    $backoff=[];
    while(Runtime::unchanged($bridge,$config)){
        foreach($bridge->request('events') as $event){
            $id=$event['telegram_id'];
            if(($backoff[$id]??0)>time())continue;
            $media=null;$result=null;
            try {
                $params=['telegram_id'=>$id,'event_id'=>$event['event_id']];
                $eventData=$bridge->request('notification_event',$params);
                if(!$eventData){$bridge->request('ack',$params);continue;}
                if($eventData['mode']==='text'){
                    $suffix=':'.$eventData['video_id'].':'.$eventData['render_id'];
                    $rows=[[['text'=>'Video details','callback_data'=>'rdm:video'.$suffix]]];
                    if($eventData['kind']==='ready'){
                        $rows[]=[['text'=>'Watch video','callback_data'=>'rdm:preview'.$suffix],['text'=>'Approve & publish','callback_data'=>'rdm:publish'.$suffix]];
                        $rows[]=[['text'=>'Ignore video','callback_data'=>'rdm:ignore'.$suffix]];
                    }
                    $rows[]=[['text'=>'Notification settings','callback_data'=>'rdm:notifications']];
                    if($bridge->request('notification_event',$params)!==$eventData)continue;
                    $result=$client->sendMessage($id,$eventData['text'],['inline_keyboard'=>$rows])->await();
                    if(empty($result['result']['message_id']))throw new RuntimeException('Missing message ID');
                    $bridge->request('ack',$params);unset($backoff[$id]);continue;
                }
                $media=$bridge->request('ready_media',$params);
                if($media&&$bridge->request('ready_check',$params+['render_id'=>$media['render_id']])){
                    $suffix=':'.$media['video_id'].':'.$media['render_id'];
                    $keyboard=['inline_keyboard'=>[
                        [['text'=>'✅ Approve & publish','callback_data'=>'rdm:publish'.$suffix],['text'=>'⊘ Ignore','callback_data'=>'rdm:ignore'.$suffix]],
                        [['text'=>'✏️ Edit title','callback_data'=>'rdm:title'.$suffix],['text'=>'📝 Edit caption','callback_data'=>'rdm:caption'.$suffix]],
                        [['text'=>'🔄 Remake','callback_data'=>'rdm:remake'.$suffix],['text'=>'Video details','callback_data'=>'rdm:video'.$suffix]],
                        [['text'=>'🌐 Web panel','url'=>$media['panel_url']]],
                    ]];
                    $label='✅ Ready · #'.$media['video_id'].' · V'.$media['version']."\n\n";
                    $caption=$label.mb_substr($media['caption'],0,1024-mb_strlen($label));
                    $result=$client->sendVideo($id,new Media($media['path']),$caption,keyboard:$keyboard,
                        duration:$media['duration'],width:$media['width'],height:$media['height'],
                        thumbnail:new Media($media['thumbnail']),cover:new Media($media['cover']),supportsStreaming:true)->await();
                    if(empty($result['result']['message_id']))throw new RuntimeException('Missing message ID');
                }
                if(!$media||!isset($result['result']['message_id'])){
                    $latest=$bridge->request('notification_event',$params);
                    if($latest)continue;
                }
                $bridge->request('ack',$params);
                unset($backoff[$id]);
            }catch(Throwable){
                $backoff[$id]=time()+60;
                fwrite(STDERR,"Ready video delivery not confirmed; will retry.\n");
            }finally{
                foreach(['path','thumbnail','cover'] as $key){
                    $path=$media[$key]??null;
                    if($path&&is_file($path))unlink($path);
                }
            }
        }
        delay(5);
    }
} catch(Throwable) {
    fwrite(STDERR,"Notification service stopped; check configuration and Telegram connectivity.\n");
    exit(1);
}
