<?php
namespace App\Services;

use App\Models\{ActivityLog,Video,Publication};
use App\Services\Senders\{TelegramUploadVideo,TelegramVideoCover};
use Illuminate\Support\Facades\{DB,Storage};

final class ReadyVideoNotifications
{
    public function events(): array {
        $out=[];
        foreach(DB::table('bot_admins')->where('notifications',true)->orderBy('id')->get() as $admin){
            $event=BotNotificationPreferences::eligible(ActivityLog::where('id','>',$admin->event_cursor),$admin)->oldest('id')->first();
            if($event)$out[]=['telegram_id'=>(int)$admin->telegram_user_id,'event_id'=>$event->id];
        }
        return $out;
    }

    public function current(int $eventId,object $admin): ?Video {
        if(!$admin->notifications||$eventId<=$admin->event_cursor||!in_array('render.ready',BotNotificationPreferences::events($admin),true))return null;
        $event=BotNotificationPreferences::eligible(ActivityLog::whereKey($eventId)->where('event','render.ready'),$admin)->first();
        if(!$event||!preg_match('/^Video (\d+) \/ version (\d+)$/D',$event->detail,$m))return null;
        $video=Video::with('currentRender')->find((int)$m[1]);
        $render=$video?->currentRender;
        if(!$video||$video->status!=='ready'||!$render||$render->status!=='ready'||(int)$render->version!==(int)$m[2]||$render->publications()->exists())return null;
        return $video;
    }

    public function notification(int $eventId,object $admin): ?array {
        if(!$admin->notifications||$eventId<=$admin->event_cursor)return null;
        $event=BotNotificationPreferences::eligible(ActivityLog::whereKey($eventId),$admin)->first();
        if(!$event)return null;
        if($event->event==='render.ready'){
            $video=$this->current($eventId,$admin);
            if(!$video)return null;
            return ['mode'=>BotNotificationPreferences::get($admin)['mode'],'kind'=>'ready','video_id'=>$video->id,
                'render_id'=>$video->current_render_id,'text'=>'✅ Ready for review · #'.$video->id.' · V'.$video->currentRender->version."\n".mb_substr($video->title??'Untitled',0,300)];
        }
        $publication=null;
        if(str_starts_with($event->event,'publish.')){
            if(!preg_match('/^Publication (\d+)(?: \/ sender \d+)?$/D',$event->detail,$m))return null;
            $publication=Publication::with(['video','sender'])->find((int)$m[1]);
            $video=$publication?->video;
        }else{
            if(!preg_match('/^Video (\d+)(?: |:|$)/',$event->detail,$m))return null;
            $video=Video::find((int)$m[1]);
        }
        if(!$video)return null;
        $label=match($event->event){
            'publish.sent'=>'📤 Published',
            'publish.failed'=>'❌ Publication failed',
            'publish.uncertain'=>'⚠️ Delivery uncertain — verify before retrying',
            'render.failed'=>'❌ Render failed',
            'telegram.download_failed'=>'❌ Download failed',
            'telegram.received'=>'📥 New video received',
            default=>'Video update'
        };
        $text=$label.' · #'.$video->id."\n".mb_substr($video->title??'Untitled',0,300);
        if($publication)$text.="\nSender: ".mb_substr($publication->sender?->name??'Removed sender',0,100);
        return ['mode'=>'text','kind'=>$event->event,'video_id'=>$video->id,'render_id'=>(int)($video->current_render_id??0),'text'=>$text];
    }

    public function prepare(Video $video): array {
        $render=$video->currentRender;
        $disk=Storage::disk('private');
        if(!$render->output_path||!$disk->exists($render->output_path))throw new \RuntimeException('Rendered output missing.');
        $source=$disk->path($render->output_path);
        $files=[];
        try {
            $files=app(TelegramVideoCover::class)->prepare($source);
            $media=app(TelegramUploadVideo::class)->prepare($source);
            return $files+$media+[
                'video_id'=>$video->id,'render_id'=>$render->id,'version'=>$render->version,
                'caption'=>mb_substr((string)$render->caption,0,1024),
                'panel_url'=>rtrim(config('app.url'),'/').'/videos/'.$video->id,
            ];
        }catch(\Throwable $e){
            foreach($files as $path)if(is_file($path))unlink($path);
            throw $e;
        }
    }
}
