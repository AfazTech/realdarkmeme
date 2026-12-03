<?php
namespace App\Services;

use App\Models\{ActivityLog,Video};
use App\Services\Senders\{TelegramUploadVideo,TelegramVideoCover};
use Illuminate\Support\Facades\{DB,Storage};

final class ReadyVideoNotifications
{
    public function events(): array {
        $out=[];
        foreach(DB::table('bot_admins')->where('notifications',true)->orderBy('id')->get() as $admin){
            $event=ActivityLog::where('id','>',$admin->event_cursor)->where('event','render.ready')->oldest('id')->first();
            if($event)$out[]=['telegram_id'=>(int)$admin->telegram_user_id,'event_id'=>$event->id];
        }
        return $out;
    }

    public function current(int $eventId,object $admin): ?Video {
        if(!$admin->notifications||$eventId<=$admin->event_cursor)return null;
        $event=ActivityLog::whereKey($eventId)->where('event','render.ready')->first();
        if(!$event||!preg_match('/^Video (\d+) \/ version (\d+)$/D',$event->detail,$m))return null;
        $video=Video::with('currentRender')->find((int)$m[1]);
        $render=$video?->currentRender;
        if(!$video||$video->status!=='ready'||!$render||$render->status!=='ready'||(int)$render->version!==(int)$m[2]||$render->publications()->exists())return null;
        return $video;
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
