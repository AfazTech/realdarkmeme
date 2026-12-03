<?php
namespace StudioBot\Handlers;
use Neili\{Client,Media};
use Reactor\Attributes\{Fallback,Callback,OnUpdate};
use StudioBot\{Bridge,BotOperationException};

#[Fallback(priority:100)]
#[Callback(data:'studio',pattern:'/^rdm:/')]
#[OnUpdate('message,callback_query')]
final class StudioHandler
{
    public function __construct(private Client $client,private Bridge $bridge){}
    public function execute(array $update,array $params=[]): void {
        $callback=$update['callback_query']??null;
        $message=$callback['message']??$update['message']??[];
        $user=$callback['from']??$message['from']??[];
        $id=(int)($user['id']??0);
        if($id<=0||($message['chat']['type']??'')!=='private'||(int)($message['chat']['id']??0)!==$id||!empty($user['is_bot']))return;
        $text=trim((string)($message['text']??''));
        try {
            if($callback)$this->client->answerCallbackQuery((string)$callback['id'])->await();
            if(!$callback&&preg_match('/^\/start(?:@[A-Za-z0-9_]+)?\s+link_([a-f0-9]{48})$/D',$text,$m)){
                $this->bridge->request('pair',['telegram_id'=>$id,'code'=>$m[1]]);
                $this->menu($id,'Your administrator account is linked.');return;
            }
            $this->bridge->request('auth',['telegram_id'=>$id]);
            if($callback){
                $data=(string)($callback['data']??'');
                if(preg_match('/^rdm:list:(\d{1,4})$/D',$data,$m)){$this->library($id,(int)$m[1]);return;}
                if($data==='rdm:health'){$this->health($id);return;}
                if($data==='rdm:menu'){$this->menu($id);return;}
                if(preg_match('/^rdm:(video|preview|remake|retry|publish|approve|title|caption):(\d+):(\d+)$/D',$data,$m)){
                    $op=$m[1];$video=(int)$m[2];$render=(int)$m[3];
                    if($op==='video'){$this->detail($id,$video);return;}
                    if($op==='preview'){
                        $p=$this->bridge->request('preview',['telegram_id'=>$id,'video_id'=>$video]);
                        $this->bridge->request('auth',['telegram_id'=>$id]);
                        $this->client->sendVideo($id,new Media($p['path']),$p['excerpt']?'Preview excerpt (up to 30 seconds)':'Video #'.$video,extraParams:['protect_content'=>true],supportsStreaming:true)->await();return;
                    }
                    if($op==='publish'){
                        $this->send($id,'Confirm publishing video #'.$video.' to ALL enabled Senders.',[[['text'=>'Confirm publish','callback_data'=>'rdm:approve:'.$video.':'.$render]],[['text'=>'Cancel','callback_data'=>'rdm:video:'.$video.':'.$render]]]);return;
                    }
                    if($op==='title'||$op==='caption'){
                        $this->send($id,'Send /'.$op.' '.$video.' '.$render.' followed by the new text. Example: /'.$op.' '.$video.' '.$render.' Your text');return;
                    }
                    $this->bridge->request($op,['telegram_id'=>$id,'video_id'=>$video,'render_id'=>$render]);
                    $this->send($id,$op==='approve'?'Approved. Publishing has been queued.':'Render queued. You will receive a notification when complete.');
                    $this->detail($id,$video);return;
                }
                $this->menu($id);return;
            }
            if(preg_match('/^\/(title|caption)(?:@[A-Za-z0-9_]+)?\s+(\d+)\s+(\d+)\s+(.+)$/sD',$text,$m)){
                $op=$m[1]==='title'?'remake':'caption';
                $this->bridge->request($op,['telegram_id'=>$id,'video_id'=>(int)$m[2],'render_id'=>(int)$m[3],$m[1]=>$m[4]]);
                $this->send($id,$op==='remake'?'Title updated; render queued.':'Caption saved.');
                $this->detail($id,(int)$m[2]);return;
            }
            if(preg_match('/^\/video\s+(\d+)$/D',$text,$m)){$this->detail($id,(int)$m[1]);return;}
            if($text==='/videos'){$this->library($id,1);return;}
            if($text==='/health'){$this->health($id);return;}
            if($text==='/mute'||$text==='/unmute'){
                $this->bridge->request('mute',['telegram_id'=>$id,'enabled'=>$text==='/unmute']);$this->menu($id,'Notification preference saved.');return;
            }
            $this->menu($id);
        }catch(BotOperationException $e){$this->send($id,$e->getMessage());}
        catch(\Throwable){try{$this->send($id,'Operation failed. Please try again or check the web panel.');}catch(\Throwable){}}
    }
    private function send(int $id,string $text,array $rows=[]): void {
        $this->client->sendMessage($id,$text,$rows?['inline_keyboard'=>$rows]:null,protectContent:true)->await();
    }
    private function menu(int $id,string $message='RealDarkMeme Management Bot'): void {
        $this->send($id,$message."\n/videos — Video library\n/health — System health\n/mute — Disable notifications\n/unmute — Enable notifications",[[['text'=>'Video library','callback_data'=>'rdm:list:1']],[['text'=>'System health','callback_data'=>'rdm:health']]]);
    }
    private function library(int $id,int $page): void {
        $data=$this->bridge->request('list',['telegram_id'=>$id,'page'=>$page]);$rows=[];
        foreach($data['items'] as $v)$rows[]=[['text'=>'#'.$v['id'].' · '.$v['status'].' · '.mb_substr($v['title'],0,28),'callback_data'=>'rdm:video:'.$v['id'].':'.$v['render_id']]];
        $nav=[];
        if($page>1)$nav[]=['text'=>'Previous','callback_data'=>'rdm:list:'.($page-1)];
        if($page<$data['last'])$nav[]=['text'=>'Next','callback_data'=>'rdm:list:'.($page+1)];
        if($nav)$rows[]=$nav;
        $rows[]=[['text'=>'Menu','callback_data'=>'rdm:menu']];
        $this->send($id,'Video library · Page '.$data['page'].' / '.$data['last'],$rows);
    }
    private function detail(int $id,int $video): void {
        $v=$this->bridge->request('video',['telegram_id'=>$id,'video_id'=>$video]);
        $suffix=':'.$video.':'.$v['render_id'];$rows=[[['text'=>'Watch video','callback_data'=>'rdm:preview'.$suffix]],[['text'=>'Refresh','callback_data'=>'rdm:video'.$suffix],['text'=>'Open panel','url'=>$v['panel_url']]]];
        if(in_array($v['status'],['ready','failed'],true))$rows[]=[['text'=>'Remake','callback_data'=>'rdm:remake'.$suffix],['text'=>'Edit title','callback_data'=>'rdm:title'.$suffix]];
        if($v['status']==='failed')$rows[]=[['text'=>'Retry render','callback_data'=>'rdm:retry'.$suffix]];
        if($v['status']==='ready'&&!$v['approved'])$rows[]=[['text'=>'Edit caption','callback_data'=>'rdm:caption'.$suffix],['text'=>'Publish','callback_data'=>'rdm:publish'.$suffix]];
        $rows[]=[['text'=>'Video library','callback_data'=>'rdm:list:1']];
        $this->send($id,'Video #'.$video.' · '.($v['version']?'V'.$v['version']:'No render')."\n".$v['status'].' · '.$v['progress']."%\n\n".$v['title']."\n\n".$v['caption'],$rows);
    }
    private function health(int $id): void {
        $h=$this->bridge->request('health',['telegram_id'=>$id]);$text='System Health: '.($h['ready']?'Ready':'Needs attention')."\nTelegram: ".($h['connected']?'Connected':'Not connected')."\nSources: ".$h['verified'].' / '.$h['sources']."\nListener: ".($h['listening']?'Listening':$h['listener'])."\n";
        foreach($h['workers'] as $k=>$v)$text.=$k.': '.$v."\n";
        $this->send($id,$text.'Senders: '.$h['senders']."\nPending: ".$h['pending']."\nFailed: ".$h['failed']);
    }
}
