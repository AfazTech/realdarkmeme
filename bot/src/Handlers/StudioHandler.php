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
        $edit=$callback&&isset($message['text'])?(int)($message['message_id']??0):null;
        try {
            if($callback)$this->client->answerCallbackQuery((string)$callback['id'])->await();
            if(!$callback&&preg_match('/^\/start(?:@[A-Za-z0-9_]+)?\s+link_([a-f0-9]{48})$/D',$text,$m)){
                $this->bridge->request('pair',['telegram_id'=>$id,'code'=>$m[1]]);
                $this->menu($id,'Your administrator account is linked.');return;
            }
            $auth=$this->bridge->request('auth',['telegram_id'=>$id]);
            if($callback){
                $data=(string)($callback['data']??'');
                if(preg_match('/^rdm:list:(\d{1,4})$/D',$data,$m)){$this->library($id,(int)$m[1],$edit);return;}
                if($data==='rdm:health'){$this->health($id,$edit);return;}
                if($data==='rdm:menu'){$this->menu($id,edit:$edit);return;}
                if($data==='rdm:notifications'){$this->notifications($id,$auth,$edit);return;}
                if(in_array($data,['rdm:mute','rdm:unmute'],true)){
                    $enabled=$data==='rdm:unmute';
                    $this->bridge->request('mute',['telegram_id'=>$id,'enabled'=>$enabled]);
                    $this->notifications($id,['notifications'=>$enabled],$edit);return;
                }
                if(preg_match('/^rdm:(video|preview|file|remake|retry|publish|approve|title|caption):(\d+):(\d+)$/D',$data,$m)){
                    $op=$m[1];$video=(int)$m[2];$render=(int)$m[3];
                    if($op==='video'){$this->detail($id,$video,$edit);return;}
                    if($op==='preview'||$op==='file'){$this->preview($id,$video,$render,$op==='file');return;}
                    if($op==='publish'){
                        $this->send($id,'Confirm publishing video #'.$video.' to ALL enabled Senders.',[[['text'=>'Confirm publish','callback_data'=>'rdm:approve:'.$video.':'.$render]],[['text'=>'Cancel','callback_data'=>'rdm:video:'.$video.':'.$render]]],$edit);return;
                    }
                    if($op==='title'||$op==='caption'){
                        $label=$op==='title'?'title':'additional caption';
                        $this->client->sendMessage($id,"Edit ".$label." · Video #".$video."\n\nReply to this message with the new ".$label.".\n\nEdit ref: ".$op.':'.$video.':'.$render,
                            ['force_reply'=>true,'selective'=>false,'input_field_placeholder'=>'New '.$label],protectContent:true)->await();return;
                    }
                    $this->bridge->request($op,['telegram_id'=>$id,'video_id'=>$video,'render_id'=>$render]);
                    $this->detail($id,$video,$edit,$op==='approve'?'Approved. Publishing has been queued.':'Render queued. You will receive a notification when complete.');return;
                }
                $this->menu($id,edit:$edit);return;
            }
            $reply=$message['reply_to_message']??[];
            if((string)($reply['from']['id']??'')===(string)($auth['bot_id']??'')&&!empty($reply['from']['is_bot'])
                &&preg_match('/\nEdit ref: (title|caption):(\d+):(\d+)$/D',(string)($reply['text']??''),$m)&&$text!==''&&!str_starts_with($text,'/')){
                $op=$m[1]==='title'?'remake':'caption';
                $this->bridge->request($op,['telegram_id'=>$id,'video_id'=>(int)$m[2],'render_id'=>(int)$m[3],$m[1]=>$text]);
                $this->detail($id,(int)$m[2],null,$op==='remake'?'Title and caption updated; render queued.':'Caption saved.');return;
            }
            if(preg_match('/^\/(title|caption)(?:@[A-Za-z0-9_]+)?\s+(\d+)\s+(\d+)\s+(.+)$/sD',$text,$m)){
                $op=$m[1]==='title'?'remake':'caption';
                $this->bridge->request($op,['telegram_id'=>$id,'video_id'=>(int)$m[2],'render_id'=>(int)$m[3],$m[1]=>$m[4]]);
                $this->send($id,$op==='remake'?'Title and caption updated; render queued.':'Caption saved.');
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
    private function preview(int $id,int $video,int $render,bool $document): void {
        $progress=$this->client->sendMessage($id,"⏳ Preparing video #".$video."…",protectContent:true)->await();
        $messageId=(int)($progress['result']['message_id']??0);
        try {
            $p=$this->bridge->request('preview',['telegram_id'=>$id,'video_id'=>$video,'render_id'=>$render]);
            $this->bridge->request('auth',['telegram_id'=>$id]);
            $this->client->sendChatAction($id,$document?'upload_document':'upload_video')->await();
            $suffix=':'.$video.':'.$render;
            $caption='🎬 Video #'.$video.' · '.($p['excerpt']?'Preview excerpt · ':'').$p['duration'].'s';
            $keys=['inline_keyboard'=>[[['text'=>'‹ Video details','callback_data'=>'rdm:video'.$suffix]],[['text'=>'📎 Send as file','callback_data'=>'rdm:file'.$suffix]]]];
            if($document){
                $this->client->sendDocument($id,new Media($p['path']),$caption,keyboard:$keys,extraParams:['protect_content'=>true])->await();
            }else{
                $result=$this->client->sendVideo($id,new Media($p['path']),$caption,keyboard:$keys,extraParams:['protect_content'=>true],
                    duration:$p['duration'],width:$p['width'],height:$p['height'],supportsStreaming:true)->await();
                if(isset($result['result']['video']['duration'])&&(int)$result['result']['video']['duration']<=0){
                    $bad=(int)($result['result']['message_id']??0);
                    if($bad)try{$this->client->deleteMessage($id,$bad)->await();}catch(\Throwable){}
                    $this->client->sendDocument($id,new Media($p['path']),$caption."\nTelegram could not read video metadata; sent as a file.",keyboard:$keys,extraParams:['protect_content'=>true])->await();
                }
            }
        }finally{
            if($messageId)try{$this->client->deleteMessage($id,$messageId)->await();}catch(\Throwable){}
        }
    }
    private function send(int $id,string $text,array $rows=[],?int $edit=null): void {
        $keyboard=['inline_keyboard'=>$rows];
        if($edit){
            try{$this->client->editMessageText($id,$edit,$text,$keyboard)->await();return;}
            catch(\Throwable $e){if(str_contains(strtolower($e->getMessage()),'message is not modified'))return;}
        }
        $this->client->sendMessage($id,$text,$keyboard,protectContent:true)->await();
    }
    private function menu(int $id,string $message='',?int $edit=null): void {
        $this->send($id,"🎬 RealDarkMeme Studio\n━━━━━━━━━━━━━━━━\n".($message!==''?$message."\n\n":'')."Manage your video workflow.",[[['text'=>'🎞 Video library','callback_data'=>'rdm:list:1']],[['text'=>'🩺 System health','callback_data'=>'rdm:health'],['text'=>'🔔 Notifications','callback_data'=>'rdm:notifications']]],$edit);
    }
    private function notifications(int $id,array $auth,?int $edit=null): void {
        $on=$auth['notifications'];
        $this->send($id,"🔔 Notifications\n━━━━━━━━━━━━━━━━\nStatus: ".($on?'Enabled':'Muted')."\n\nReceive updates for new videos, render results and publications.",[[['text'=>$on?'🔕 Mute notifications':'🔔 Enable notifications','callback_data'=>$on?'rdm:mute':'rdm:unmute']],[['text'=>'‹ Main menu','callback_data'=>'rdm:menu']]],$edit);
    }
    private function status(string $s): string {
        return match($s){'ready'=>'✅ Ready','failed'=>'❌ Failed','queued'=>'⏳ Queued','processing'=>'⚙️ Rendering','downloading'=>'📥 Downloading',default=>ucfirst($s)};
    }
    private function library(int $id,int $page,?int $edit=null): void {
        $data=$this->bridge->request('list',['telegram_id'=>$id,'page'=>$page]);$rows=[];
        foreach($data['items'] as $v)$rows[]=[['text'=>$this->status($v['status']).' · #'.$v['id'].' · '.mb_substr(preg_replace('/\s+/u',' ',$v['title']),0,26),'callback_data'=>'rdm:video:'.$v['id'].':'.$v['render_id']]];
        $nav=[];
        if($page>1)$nav[]=['text'=>'‹ Previous','callback_data'=>'rdm:list:'.($page-1)];
        if($page<$data['last'])$nav[]=['text'=>'Next ›','callback_data'=>'rdm:list:'.($page+1)];
        if($nav)$rows[]=$nav;
        $rows[]=[['text'=>'↻ Refresh','callback_data'=>'rdm:list:'.$page],['text'=>'‹ Main menu','callback_data'=>'rdm:menu']];
        $this->send($id,"🎞 Video library\n━━━━━━━━━━━━━━━━\nPage ".$data['page'].' of '.$data['last']."\n\n".($data['items']?'Select a video to view or manage it.':'No videos yet.'),$rows,$edit);
    }
    private function detail(int $id,int $video,?int $edit=null,string $notice=''): void {
        $v=$this->bridge->request('video',['telegram_id'=>$id,'video_id'=>$video]);
        $suffix=':'.$video.':'.$v['render_id'];$rows=[];
        if($v['has_video'])$rows[]=[['text'=>'▶️ Watch video','callback_data'=>'rdm:preview'.$suffix],['text'=>'📎 File','callback_data'=>'rdm:file'.$suffix]];
        if($v['status']==='ready'&&!$v['approved'])$rows[]=[['text'=>'✅ Approve & publish','callback_data'=>'rdm:publish'.$suffix]];
        if(in_array($v['status'],['ready','failed'],true))$rows[]=[['text'=>'🔄 Remake','callback_data'=>'rdm:remake'.$suffix],['text'=>'✏️ Edit title','callback_data'=>'rdm:title'.$suffix]];
        if($v['status']==='failed')$rows[]=[['text'=>'↻ Retry render','callback_data'=>'rdm:retry'.$suffix]];
        if($v['status']==='ready'&&!$v['approved'])$rows[]=[['text'=>'📝 Edit caption','callback_data'=>'rdm:caption'.$suffix]];
        $rows[]=[['text'=>'↻ Refresh','callback_data'=>'rdm:video'.$suffix],['text'=>'🌐 Web panel','url'=>$v['panel_url']]];
        $rows[]=[['text'=>'‹ Video library','callback_data'=>'rdm:list:1'],['text'=>'⌂ Menu','callback_data'=>'rdm:menu']];
        $this->send($id,"🎬 Video #".$video.' · '.($v['version']?'V'.$v['version']:'Original')."\n━━━━━━━━━━━━━━━━\n".$this->status($v['status']).' · '.$v['progress']."%\nSource: ".($v['channel']??'—')."\nApproval: ".($v['approved']?'Approved':'Pending')."\n\n".($notice!==''?$notice."\n\n":'')."Title\n".$v['title']."\n\nCaption\n".($v['caption']?:'—'),$rows,$edit);
    }
    private function health(int $id,?int $edit=null): void {
        $h=$this->bridge->request('health',['telegram_id'=>$id]);$text="🩺 System health\n━━━━━━━━━━━━━━━━\n".($h['ready']?'✅ Ready':'⚠️ Needs attention')."\n\nTelegram: ".($h['connected']?'✅ Connected':'❌ Not connected')."\nSources: ".$h['verified'].' / '.$h['sources']."\nListener: ".($h['listening']?'✅ Listening':$h['listener'])."\n";
        foreach($h['workers'] as $k=>$v)$text.=$k.': '.($v==='active'?'✅ Active':$v)."\n";
        $this->send($id,$text."\nSenders: ".$h['senders']."\nPending jobs: ".$h['pending']."\nFailed jobs: ".$h['failed'],[[['text'=>'↻ Refresh','callback_data'=>'rdm:health'],['text'=>'‹ Main menu','callback_data'=>'rdm:menu']]],$edit);
    }
}
