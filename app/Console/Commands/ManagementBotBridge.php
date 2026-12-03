<?php
namespace App\Console\Commands;

use App\Actions\VideoActions;
use App\Models\{ActivityLog,Video,Publication};
use App\Services\{ManagementBotConfig,BotAdminAccess,StudioHealthStatus};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Throwable;

/** Private, local process bridge. No HTTP route or externally exposed API. */
class ManagementBotBridge extends Command
{
    protected $signature='rdm:bot-bridge';
    protected $description='Internal JSON stdin/stdout bridge for the isolated Reactor bot';
    private const EVENTS=['telegram.received','telegram.download_failed','render.ready','render.failed','publish.sent','publish.failed','publish.uncertain'];

    public function handle(ManagementBotConfig $config,BotAdminAccess $access,VideoActions $actions): int {
        try {
            $r=json_decode(stream_get_contents(STDIN,32768),true,32,JSON_THROW_ON_ERROR);
            $result=$this->dispatchRequest($r,$config,$access,$actions);
            $out=['ok'=>true,'data'=>$result];
        } catch(ValidationException $e) {
            $out=['ok'=>false,'message'=>collect($e->errors())->flatten()->first()??'Invalid operation.'];
        } catch(Throwable) {
            $out=['ok'=>false,'message'=>'Operation failed. Check the studio configuration and retry.'];
        }
        $this->line(json_encode($out,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
    private function dispatchRequest(array $r,ManagementBotConfig $config,BotAdminAccess $access,VideoActions $actions): mixed {
        $op=$r['op']??'';
        $cfg=$config->read($op==='config');
        if($op==='config')return $cfg;
        if(!$cfg['enabled']||!is_string($r['generation']??null)||!hash_equals($cfg['generation'],$r['generation']))
            $this->reject('Bot configuration changed or is disabled.');
        if($op==='events')return $this->events();
        $id=filter_var($r['telegram_id']??null,FILTER_VALIDATE_INT);
        if(!$id||$id<=0)$this->reject('Private Telegram account required.');
        if($op==='pair'){
            if(!$access->pair((string)($r['code']??''),$id,$cfg['generation']))$this->reject('Invalid, expired or already used link. Generate a new link in the panel.');
            return ['linked'=>true];
        }
        $admin=$access->admin($id);
        if(!$admin)$this->reject('Access denied. Connect your Telegram account from the web panel.');
        if($op==='auth')return ['linked'=>true,'notifications'=>(bool)$admin->notifications];
        if($op==='ack'){
            $event=(int)($r['event_id']??0);
            DB::table('bot_admins')->where('id',$admin->id)->where('telegram_user_id',$id)->where('notifications',true)->where('event_cursor','<',$event)->update(['event_cursor'=>$event]);
            return true;
        }
        if($op==='mute'){
            DB::table('bot_admins')->where('id',$admin->id)->update(['notifications'=>(bool)($r['enabled']??false),'event_cursor'=>(int)ActivityLog::max('id')]);
            return true;
        }
        if($op==='health')return app(StudioHealthStatus::class)->snapshot();
        if($op==='list'){
            $page=max(1,min(1000,(int)($r['page']??1)));
            $items=Video::with('currentRender')->latest('id')->paginate(8,['*'],'page',$page);
            return ['page'=>$items->currentPage(),'last'=>$items->lastPage(),'items'=>$items->getCollection()->map(fn($v)=>$this->summary($v))->all()];
        }
        $v=Video::find((int)($r['video_id']??0));
        if(!$v)$this->reject('Video not found.');
        if($op==='video')return $this->summary($v);
        if($op==='preview')return $this->preview($v);
        $expected=filter_var($r['render_id']??null,FILTER_VALIDATE_INT);
        if($expected===false||$expected<0)$this->reject('Open the latest version first.');
        $actor=(int)$admin->user_id;
        return match($op){
            'remake'=>$actions->remake($v,array_key_exists('title',$r)?['title'=>$r['title']]:[],$actor,$expected),
            'caption'=>$actions->caption($v,['caption_body'=>$r['caption']??''],$actor,$expected),
            'retry'=>$actions->retry($v,$actor,$expected),
            'approve'=>['senders'=>$actions->approve($v,$actor,$expected)],
            default=>$this->reject('Unsupported operation.')
        };
    }
    private function summary(Video $v): array {
        $render=$v->currentRender;
        return ['id'=>$v->id,'title'=>mb_substr($v->title??$v->ocr_text??'Untitled video',0,300),
            'status'=>$v->status,'progress'=>$v->progress,'render_id'=>(int)($v->current_render_id??0),'version'=>$render?->version,
            'approved'=>$render?->publications()->exists()??false,'caption'=>mb_substr($render?->caption??$v->caption??'',0,1024),
            'panel_url'=>rtrim(config('app.url'),'/').'/videos/'.$v->id];
    }
    private function preview(Video $v): array {
        $render=$v->currentRender;
        $disk=Storage::disk('private');
        $file=$render?->status==='ready'?$render->output_path:$v->source_path;
        if(!$file||!$disk->exists($file))$this->reject('Video file is not available yet.');
        if($disk->size($file)<=49*1024*1024)return ['path'=>$disk->path($file),'excerpt'=>false];
        // Never upload a huge lossless MP4 to the standard Bot API.
        $folder='bot-previews';$disk->makeDirectory($folder);
        $key=hash('sha256',$file.':'.$disk->size($file).':'.$disk->lastModified($file));
        $target=$folder.'/'.$key.'.mp4';
        if(!$disk->exists($target)){
            $temp=$disk->path($folder.'/'.bin2hex(random_bytes(12)).'.mp4');
            try {
                $p=new Process([config('realdarkmeme.ffmpeg'),'-hide_banner','-loglevel','error','-y','-threads','2','-i',$disk->path($file),
                    '-t','30','-vf','scale=360:640:force_original_aspect_ratio=decrease:force_divisible_by=2','-filter_threads','1','-c:v','libx264','-threads','2',
                    '-preset','veryfast','-crf','28','-r','24','-c:a','aac','-b:a','64k','-movflags','+faststart',$temp]);
                $p->setTimeout(65);$p->run();
                if(!$p->isSuccessful()||!is_file($temp)||filesize($temp)<1024||filesize($temp)>49*1024*1024)$this->reject('Preview could not be generated. Use the web panel.');
                rename($temp,$disk->path($target));
            } finally {if(is_file($temp))unlink($temp);}
        }
        return ['path'=>$disk->path($target),'excerpt'=>true];
    }
    private function events(): array {
        $out=[];
        foreach(DB::table('bot_admins')->where('notifications',true)->orderBy('id')->get() as $admin){
            $event=ActivityLog::where('id','>',$admin->event_cursor)->whereIn('event',self::EVENTS)->oldest('id')->first();
            if(!$event)continue;
            $vid=null;
            if(preg_match('/^Video (\d+)/',$event->detail,$m))$vid=(int)$m[1];
            elseif(preg_match('/^Publication (\d+)/',$event->detail,$m))$vid=Publication::find((int)$m[1])?->video_id;
            $out[]=['telegram_id'=>(int)$admin->telegram_user_id,'event_id'=>$event->id,'event'=>$event->event,'video_id'=>$vid];
        }
        return $out;
    }
    private function reject(string $message): never {
        throw ValidationException::withMessages(['bot'=>$message]);
    }
}
