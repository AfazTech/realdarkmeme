<?php
namespace App\Actions;
use App\Models\{Video,ActivityLog,Publication,Sender};
use App\Jobs\{ProcessVideo,PublishVideo};
use App\Support\RenderSettings;
use Illuminate\Support\Facades\{DB,Storage,Validator};
use Illuminate\Validation\ValidationException;
final class VideoActions
{
 private function checkVersion(Video $video,?int $expected): void {
    if($expected!==null && (int)($video->current_render_id??0)!==$expected)
        throw ValidationException::withMessages(['video'=>'This video version changed. Open the latest version and try again.']);
 }
 public function ignore(Video $video,int $actor,?int $expected=null): void {
    DB::transaction(function()use($video,$actor,$expected){
        $locked=Video::whereKey($video->id)->lockForUpdate()->firstOrFail();
        $this->checkVersion($locked,$expected);
        if($locked->status==='ignored')return;
        if(!$locked->canIgnore())throw ValidationException::withMessages(['video'=>'Only ready or failed videos without any publication can be ignored.']);
        $locked->update(['ignored_from_status'=>$locked->status,'status'=>'ignored']);
        ActivityLog::record('video.ignored','Video '.$locked->id,$actor);
    });
 }
 public function restore(Video $video,int $actor,?int $expected=null): void {
    DB::transaction(function()use($video,$actor,$expected){
        $locked=Video::whereKey($video->id)->lockForUpdate()->firstOrFail();
        $this->checkVersion($locked,$expected);
        if($locked->status!=='ignored')throw ValidationException::withMessages(['video'=>'This video is not ignored.']);
        $previous=$locked->ignored_from_status;
        if(!in_array($previous,['ready','failed'],true))throw ValidationException::withMessages(['video'=>'Previous status is unavailable.']);
        $locked->update(['status'=>$previous,'ignored_from_status'=>null]);
        ActivityLog::record('video.restored','Video '.$locked->id,$actor);
    });
 }
 public function caption(Video $video, array $input, int $actor, ?int $expected=null): void
 {
     $data=Validator::make($input,['caption_body'=>'nullable|string|max:6500'])->validate();
     $body=trim((string)($data['caption_body']??''));
     DB::transaction(function()use($video,$body,$expected) {
         $locked=Video::query()->whereKey($video->id)->lockForUpdate()->firstOrFail();
         $render=$locked->currentRender;
         $this->checkVersion($locked,$expected);
         if($locked->status!=='ready'||!$render||$render->status!=='ready')
             throw ValidationException::withMessages(['caption_body'=>'Wait for the current render to finish before editing its caption.']);
         if($render->publications()->exists())
             throw ValidationException::withMessages(['caption_body'=>'This version is already approved. Create a new version to edit its caption.']);
         $caption=RenderSettings::caption((string)($locked->title??$render->title??''),$body);
         if(mb_strlen($caption)>1024)
             throw ValidationException::withMessages(['caption_body'=>'Title, caption, hashtags and footer exceed the Telegram limit of 1,024 characters.']);
         $render->update(['caption'=>$caption]);
         $locked->update(['caption_body'=>$body,'caption'=>$caption]);
     });
     ActivityLog::record('video.caption.updated','Video '.$video->id,$actor);

 }

 public function remake(Video $video,array $input,int $actor,?int $expected=null): void{
    // A title-only Remake must not depend on values from a collapsed settings panel.
    $v=Validator::make($input,['title'=>'nullable|string|max:300','settings'=>'sometimes|array'])->validate();
    $base=RenderSettings::current();
    $current=array_replace($base,array_intersect_key($video->overrides??[],$base));
    $submitted=$input['settings']??[];
    $clean=RenderSettings::validate(array_replace($current,is_array($submitted)?$submitted:[]));
    $overrides=[];
    foreach($clean as $key=>$val)if($val!==($base[$key]??null))$overrides[$key]=$val;
    DB::transaction(function()use($video,$v,$overrides,$input,$expected){
       $locked=Video::whereKey($video->id)->lockForUpdate()->firstOrFail();
       if(!in_array($locked->status,['ready','failed'],true)||!$locked->source_path||!Storage::disk('private')->exists($locked->source_path))
           throw ValidationException::withMessages(['video'=>'The original video must exist and the previous render must be complete.']);
       $this->checkVersion($locked,$expected);
       $title=array_key_exists('title',$input)?trim((string)($v['title']??'')):$locked->title;
       $changes=['title'=>$title,'overrides'=>$overrides,'status'=>'queued','progress'=>0,'error'=>null];
       // Keep the administrator's extra text independent of the title.
       $body=(string)($locked->caption_body??'');
       $caption=RenderSettings::caption((string)$title,$body);
       if(mb_strlen($caption)>1024)
           throw ValidationException::withMessages(['title'=>'Title, caption, hashtags and footer exceed the Telegram caption limit of 1,024 characters.']);
       $changes['caption']=$caption;
       $locked->update($changes);
       ProcessVideo::dispatch($locked->id)->onQueue('render')->afterCommit();
    });
    ActivityLog::record('video.remake','Video '.$video->id,$actor);

 }
 public function retry(Video $video,int $actor,?int $expected=null): void {
    DB::transaction(function()use($video,$expected){
        $locked=Video::whereKey($video->id)->lockForUpdate()->firstOrFail();
        $this->checkVersion($locked,$expected);
        if($locked->status!=='failed'||!$locked->source_path||!Storage::disk('private')->exists($locked->source_path))
            throw ValidationException::withMessages(['video'=>'Only failed renders with an existing source can be retried.']);
        $locked->update(['status'=>'queued','error'=>null,'progress'=>0]);
        ProcessVideo::dispatch($locked->id)->onQueue('render')->afterCommit();
    });
    ActivityLog::record('video.retry','Video '.$video->id,$actor);
 }
    public function approve(Video $video,int $actor,?int $expected=null): int
    {
        $publications=DB::transaction(function() use ($video,$actor,$expected) {
            $v=Video::query()->whereKey($video->id)->lockForUpdate()->firstOrFail();
            $render=$v->currentRender;
            $this->checkVersion($v,$expected);
            if ($v->status!=='ready'||!$render||$render->status!=='ready')
                throw ValidationException::withMessages(['publish'=>'Only a ready version can be approved.']);
            if (!$render->output_path||!Storage::disk('private')->exists($render->output_path))
                throw ValidationException::withMessages(['publish'=>'Output file is missing.']);
            if (Publication::where('render_id',$render->id)->exists())
                throw ValidationException::withMessages(['publish'=>'This version has already been approved.']);
            $senders=Sender::query()->where('enabled',true)->whereNotNull('token')->where('destination','!=','')->get();
            if ($senders->isEmpty())
                throw ValidationException::withMessages(['publish'=>'Enable and configure at least one Sender in App Settings.']);
            $publications=[];
            foreach ($senders as $sender) {
                if ($sender->type==='telegram' && mb_strlen($render->caption)>1024)
                    throw ValidationException::withMessages(['publish'=>'Telegram caption exceeds 1,024 characters.']);
                $p=Publication::create([
                    'video_id'=>$v->id,'render_id'=>$render->id,'sender_id'=>$sender->id,
                    'destination'=>$sender->destination,'status'=>'queued','approved_by'=>$actor,
                ]);
                $publications[]=$p;
                PublishVideo::dispatch($p->id)->onQueue('publish')->afterCommit();
            }
            return $publications;
        });
        ActivityLog::record('publish.approved','Video '.$video->id.' / '.count($publications).' senders',$actor);
        return count($publications);
    }

}
