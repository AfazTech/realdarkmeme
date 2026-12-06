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
                if(preg_match('/^rdm:workspace:([a-z_]+)$/D',$data,$m)){$this->library($id,1,$edit,['reset'=>true,'filter'=>$m[1]]);return;}
                if(preg_match('/^rdm:filter:([a-z_]+)$/D',$data,$m)){$this->library($id,1,$edit,['filter'=>$m[1]]);return;}
                if(preg_match('/^rdm:channels:(\d+)$/D',$data,$m)){$this->channels($id,(int)$m[1],$edit);return;}
                if(preg_match('/^rdm:channel:(\d+)$/D',$data,$m)){$this->library($id,1,$edit,['channel'=>(int)$m[1]]);return;}
                if(preg_match('/^rdm:sort:(new|old)$/D',$data,$m)){$this->library($id,1,$edit,['sort'=>$m[1]]);return;}
                if($data==='rdm:reset'){$this->library($id,1,$edit,['reset'=>true]);return;}
                if($data==='rdm:searchclear'){$this->library($id,1,$edit,['search'=>'']);return;}
                if($data==='rdm:search'){
                    $this->client->sendMessage($id,"Search by video ID, title, caption or OCR.\nReply with your search query.\nSearch ref: videos",['force_reply'=>true,'input_field_placeholder'=>'Video title or ID'])->await();return;
                }
                if(preg_match('/^rdm:np:([a-z_]+):(on|off|video|text)$/D',$data,$m)){
                    $auth['preferences']=$this->bridge->request('notification_pref',['telegram_id'=>$id,'key'=>$m[1],'value'=>$m[2]]);
                    $this->notifications($id,$auth,$edit);return;
                }
                if($data==='rdm:health'){$this->health($id,$edit);return;}
                if($data==='rdm:menu'){$this->menu($id,edit:$edit);return;}
                if($data==='rdm:notifications'){$this->notifications($id,$auth,$edit);return;}
                if(in_array($data,['rdm:mute','rdm:unmute'],true)){
                    $enabled=$data==='rdm:unmute';
                    $this->bridge->request('mute',['telegram_id'=>$id,'enabled'=>$enabled]);
                    $auth['notifications']=$enabled;$this->notifications($id,$auth,$edit);return;
                }
                if(preg_match('/^rdm:(video|preview|file|remake|retry|publish|approve|title|caption|ignore|restore):(\d+):(\d+)$/D',$data,$m)){
                    $op=$m[1];$video=(int)$m[2];$render=(int)$m[3];
                    if($op==='video'){$this->detail($id,$video,$edit);return;}
                    if(in_array($op,['ignore','restore'],true)){
                        $this->bridge->request($op,['telegram_id'=>$id,'video_id'=>$video,'render_id'=>$render]);
                        $this->detail($id,$video,$edit,$op==='ignore'?'Video ignored. Restore it anytime from Ignored.':'Video restored.');return;
                    }
                    if($op==='preview'||$op==='file'){$this->preview($id,$video,$render,$op==='file');return;}
                    if($op==='publish'){
                        $info=$this->bridge->request('publish_info',['telegram_id'=>$id,'video_id'=>$video,'render_id'=>$render]);
                        $rows=[];$text="Publish review · #".$video."\n".$info['title']."\n\n";
                        if(!$info['senders'])$text.="No configured senders are currently enabled.";
                        else{
                            $text.="This version will be queued to all ".count($info['senders'])." enabled senders:";
                            foreach(array_slice($info['senders'],0,20) as $sender)$text.="\n• ".mb_substr($sender['name'],0,80)." (".$sender['type'].")";
                            if(count($info['senders'])>20)$text.="\n… and more.";
                            $rows[]=[$this->button('Confirm publish','approve:'.$video.':'.$render)];
                        }
                        $rows[]=[$this->button('Cancel','video:'.$video.':'.$render)];
                        $this->send($id,$text,$rows,$edit);return;
                    }
                    if($op==='title'||$op==='caption'){
                        $label=$op==='title'?'title':'additional caption';
                        $this->client->sendMessage($id,"Edit ".$label." · Video #".$video."\n\nReply to this message with the new ".$label.".\n\nEdit ref: ".$op.':'.$video.':'.$render,
                            ['force_reply'=>true,'selective'=>false,'input_field_placeholder'=>'New '.$label])->await();return;
                    }
                    $result=$this->bridge->request($op,['telegram_id'=>$id,'video_id'=>$video,'render_id'=>$render]);
                    $this->detail($id,$video,$edit,$op==='approve'?'Approved. Queued to '.($result['senders']??0).' sender(s).':'Render queued.');return;
                }
                $this->menu($id,edit:$edit);return;
            }
            $reply=$message['reply_to_message']??[];
            if((string)($reply['from']['id']??'')===(string)($auth['bot_id']??'')&&!empty($reply['from']['is_bot'])
                &&str_ends_with((string)($reply['text']??''),"\nSearch ref: videos")&&$text!==''&&!str_starts_with($text,'/')){
                $this->library($id,1,null,['search'=>$text]);return;
            }
            if(preg_match('/^\/search(?:@[A-Za-z0-9_]+)?\s+(.+)$/sD',$text,$m)){$this->library($id,1,null,['search'=>$m[1]]);return;}
            if(preg_match('/^\/(ready|published|publishing|failed|ignored)$/D',$text,$m)){$this->library($id,1,null,['reset'=>true,'filter'=>$m[1]]);return;}
            if($text==='/notifications'){$this->notifications($id,$auth);return;}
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
        $progress=$this->client->sendMessage($id,"⏳ Preparing video #".$video."…")->await();
        $messageId=(int)($progress['result']['message_id']??0);
        try {
            $p=$this->bridge->request('preview',['telegram_id'=>$id,'video_id'=>$video,'render_id'=>$render]);
            $this->bridge->request('auth',['telegram_id'=>$id]);
            $this->client->sendChatAction($id,$document?'upload_document':'upload_video')->await();
            $suffix=':'.$video.':'.$render;
            $caption='🎬 Video #'.$video.' · '.($p['excerpt']?'Preview excerpt · ':'').$p['duration'].'s';
            $keys=['inline_keyboard'=>[[['text'=>'‹ Video details','callback_data'=>'rdm:video'.$suffix]],[['text'=>'📎 Send as file','callback_data'=>'rdm:file'.$suffix]]]];
            if($document){
                $this->client->sendDocument($id,new Media($p['path']),$caption,keyboard:$keys)->await();
            }else{
                $result=$this->client->sendVideo($id,new Media($p['path']),$caption,keyboard:$keys,
                    duration:$p['duration'],width:$p['width'],height:$p['height'],supportsStreaming:true)->await();
                if(isset($result['result']['video']['duration'])&&(int)$result['result']['video']['duration']<=0){
                    $bad=(int)($result['result']['message_id']??0);
                    if($bad)try{$this->client->deleteMessage($id,$bad)->await();}catch(\Throwable){}
                    $this->client->sendDocument($id,new Media($p['path']),$caption."\nTelegram could not read video metadata; sent as a file.",keyboard:$keys)->await();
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
        $this->client->sendMessage($id,$text,$keyboard)->await();
    }
    private function button(string $text,string $callback): array {return ['text'=>$text,'callback_data'=>'rdm:'.$callback];}
    private function menu(int $id,string $message='',?int $edit=null): void {
        $c=$this->bridge->request('dashboard',['telegram_id'=>$id]);
        $rows=[
            [$this->button('✅ Ready · '.$c['ready'],'workspace:ready'),$this->button('📤 Published · '.$c['published'],'workspace:published')],
            [$this->button('⏳ Publishing · '.$c['publishing'],'workspace:publishing'),$this->button('⚠️ Partial · '.$c['partial'],'workspace:partial')],
            [$this->button('❌ Publish errors · '.$c['publish_failed'],'workspace:publish_failed'),$this->button('⚙️ Processing · '.$c['processing'],'workspace:processing')],
            [$this->button('Render errors · '.$c['failed'],'workspace:failed'),$this->button('All videos · '.$c['all'],'workspace:all')],
            [$this->button('Ignored · '.$c['ignored'],'workspace:ignored')],
            [$this->button('🔔 Notifications','notifications'),$this->button('System health','health')],
            [$this->button('Search','search'),$this->button('Refresh','menu')],
        ];
        $this->send($id,"RealDarkMeme Studio\n━━━━━━━━━━━━━━━━\n".($message!==''?$message."\n\n":'')."Review queue: ".$c['ready']."\nPublished (current version): ".$c['published']."\nChoose a workspace.",$rows,$edit);
    }
    private function notifications(int $id,array $auth,?int $edit=null): void {
        $on=$auth['notifications'];$p=$auth['preferences'];
        $rows=[[$this->button($on?'🔕 Pause all':'🔔 Resume all',$on?'mute':'unmute')]];
        foreach(['ready'=>'Ready for review','published'=>'Published (per sender)','publish_error'=>'Publication errors','render_error'=>'Render / download errors','incoming'=>'New source videos'] as $key=>$label)
            $rows[]=[ $this->button(($p[$key]?'✅ ':'◻️ ').$label,'np:'.$key.':'.($p[$key]?'off':'on')) ];
        $rows[]=[ $this->button(($p['mode']==='video'?'✓ ':'').'Full video','np:mode:video'),$this->button(($p['mode']==='text'?'✓ ':'').'Text only','np:mode:text') ];
        $rows[]=[$this->button('‹ Main menu','menu')];
        $this->send($id,"Notification center\n━━━━━━━━━━━━━━━━\nStatus: ".($on?'Active':'Paused')."\n\nSelect events individually. Ready alerts can include the full video or a lightweight text with action buttons. Preferences are saved for your account.",$rows,$edit);
    }
    private function status(string $s): string {
        return match($s){'ready'=>'✅ Ready','failed'=>'❌ Failed','queued'=>'⏳ Queued','processing'=>'⚙️ Rendering','downloading'=>'📥 Downloading','ignored'=>'⊘ Ignored',default=>ucfirst($s)};
    }
    private function publicationStatus(array $v): string {
        if($v['status']!=='ready')return $this->status($v['status']);
        $c=$v['publication_counts'];$total=array_sum($c);$sent=$c['sent']??0;
        if(!$total)return $this->status($v['status']);
        if($sent===$total)return '📤 Published';
        if($sent)return '⚠️ Partial '.$sent.'/'.$total;
        if(($c['failed']??0)+($c['uncertain']??0))return '❌ Publish error';
        return '⏳ Publishing';
    }
    private function library(int $id,int $page,?int $edit=null,array $change=[]): void {
        $data=$this->bridge->request($change?'library_pref':'list',['telegram_id'=>$id,'page'=>$page]+$change);
        $p=$data['preferences'];$rows=[];
        foreach([['all'=>'All','ready'=>'Ready','published'=>'Published'],['publishing'=>'Publishing','partial'=>'Partial','publish_failed'=>'Pub errors'],['processing'=>'Processing','failed'=>'Render errors','ignored'=>'Ignored']] as $group){
            $row=[];foreach($group as $key=>$label)$row[]=$this->button(($p['filter']===$key?'✓ ':'').$label,'filter:'.$key);
            $rows[]=$row;
        }
        foreach($data['items'] as $v)$rows[]=[$this->button($this->publicationStatus($v).' · #'.$v['id'].' · '.mb_substr(preg_replace('/\s+/u',' ',$v['title']),0,34),'video:'.$v['id'].':'.$v['render_id'])];
        $nav=[];
        if($data['page']>1)$nav[]=$this->button('‹ Previous','list:'.($data['page']-1));
        $nav[]=$this->button('↻ '.$data['page'].'/'.$data['last'],'list:'.$data['page']);
        if($data['page']<$data['last'])$nav[]=$this->button('Next ›','list:'.($data['page']+1));
        $rows[]=$nav;
        $rows[]=[$this->button('Source channel','channels:1'),$this->button($p['sort']==='new'?'Newest ↓':'Oldest ↑','sort:'.($p['sort']==='new'?'old':'new'))];
        $rows[]=[$this->button('Search','search'),$this->button('Reset filters','reset')];
        if($p['search']!=='')$rows[]=[$this->button('Clear search','searchclear')];
        $rows[]=[$this->button('‹ Main menu','menu')];
        $this->send($id,"Video workspace · ".$data['total']." results\n━━━━━━━━━━━━━━━━\nFilter: ".str_replace('_',' ',$p['filter'])."\nSource: ".($data['channel_label']??'All channels')."\nSearch: ".($p['search']?:'—')."\nPage ".$data['page'].' / '.$data['last']."\n\n".($data['items']?'Select a video.':'No matching videos.'),$rows,$edit);
    }
    private function channels(int $id,int $page,?int $edit): void {
        $d=$this->bridge->request('channels',['telegram_id'=>$id,'page'=>$page]);
        $rows=[[$this->button('All source channels','channel:0')]];
        foreach($d['items'] as $c)$rows[]=[$this->button(mb_substr($c['label'],0,48),'channel:'.$c['id'])];
        $nav=[];if($page>1)$nav[]=$this->button('‹ Previous','channels:'.($page-1));
        if($page<$d['last'])$nav[]=$this->button('Next ›','channels:'.($page+1));
        if($nav)$rows[]=$nav;
        $rows[]=[$this->button('‹ Video workspace','list:1')];
        $this->send($id,"Filter by source channel\nPage ".$d['page'].' / '.$d['last'],$rows,$edit);
    }
    private function detail(int $id,int $video,?int $edit=null,string $notice=''): void {
        $v=$this->bridge->request('video',['telegram_id'=>$id,'video_id'=>$video]);
        $suffix=':'.$video.':'.$v['render_id'];$rows=[];
        if($v['can_ignore'])$rows[]=[$this->button('⊘ Ignore video','ignore'.$suffix)];
        if($v['status']==='ignored')$rows[]=[$this->button('↶ Restore video','restore'.$suffix)];
        if($v['has_video'])$rows[]=[['text'=>'▶️ Watch video','callback_data'=>'rdm:preview'.$suffix],['text'=>'📎 File','callback_data'=>'rdm:file'.$suffix]];
        if($v['status']==='ready'&&!$v['approved'])$rows[]=[['text'=>'✅ Approve & publish','callback_data'=>'rdm:publish'.$suffix]];
        if(in_array($v['status'],['ready','failed'],true))$rows[]=[['text'=>'🔄 Remake','callback_data'=>'rdm:remake'.$suffix],['text'=>'✏️ Edit title','callback_data'=>'rdm:title'.$suffix]];
        if($v['status']==='failed')$rows[]=[['text'=>'↻ Retry render','callback_data'=>'rdm:retry'.$suffix]];
        if($v['status']==='ready'&&!$v['approved'])$rows[]=[['text'=>'📝 Edit caption','callback_data'=>'rdm:caption'.$suffix]];
        $rows[]=[['text'=>'↻ Refresh','callback_data'=>'rdm:video'.$suffix],['text'=>'🌐 Web panel','url'=>$v['panel_url']]];
        $rows[]=[['text'=>'‹ Video library','callback_data'=>'rdm:list:1'],['text'=>'⌂ Menu','callback_data'=>'rdm:menu']];
        $delivery="";
        foreach(array_slice($v['publications'],0,15) as $p)$delivery.="\n• ".mb_substr($p['name'],0,50).": ".$p['status'].($p['sent_at']?' · '.$p['sent_at']:'');
        if(count($v['publications'])>15)$delivery.="\nMore senders in web panel.";
        $this->send($id,"🎬 Video #".$video.' · '.($v['version']?'V'.$v['version']:'Original')."\n━━━━━━━━━━━━━━━━\n".$this->publicationStatus($v).' · '.$v['progress']."%\nSource: ".($v['channel']??'—')."\nApproval: ".($v['approved']?'Approved':'Pending').($delivery?"\nDelivery by sender:".$delivery:'')."\n\n".($notice!==''?$notice."\n\n":'')."Title\n".$v['title']."\n\nCaption\n".($v['caption']?:'—'),$rows,$edit);
    }
    private function health(int $id,?int $edit=null): void {
        $h=$this->bridge->request('health',['telegram_id'=>$id]);$text="🩺 System health\n━━━━━━━━━━━━━━━━\n".($h['ready']?'✅ Ready':'⚠️ Needs attention')."\n\nTelegram: ".($h['connected']?'✅ Connected':'❌ Not connected')."\nSources: ".$h['verified'].' / '.$h['sources']."\nListener: ".($h['listening']?'✅ Listening':$h['listener'])."\n";
        foreach($h['workers'] as $k=>$v)$text.=$k.': '.($v==='active'?'✅ Active':$v)."\n";
        $this->send($id,$text."\nSenders: ".$h['senders']."\nPending jobs: ".$h['pending']."\nFailed jobs: ".$h['failed'],[[['text'=>'↻ Refresh','callback_data'=>'rdm:health'],['text'=>'‹ Main menu','callback_data'=>'rdm:menu']]],$edit);
    }
}
