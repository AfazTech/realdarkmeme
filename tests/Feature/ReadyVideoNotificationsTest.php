<?php
namespace Tests\Feature;

use App\Models\{ActivityLog,Channel,Publication,Render,User,Video};
use App\Services\ReadyVideoNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Storage};
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ReadyVideoNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_current_unapproved_ready_renders_notify_linked_admins(): void {
        $service=app(ReadyVideoNotifications::class);
        $user=User::create(['username'=>'fixture','password'=>'fixture-password']);
        $adminId=DB::table('bot_admins')->insertGetId(['user_id'=>$user->id,'telegram_user_id'=>123456,'notifications'=>true,'event_cursor'=>0]);
        $admin=fn()=>DB::table('bot_admins')->find($adminId);
        $channel=Channel::create(['label'=>'Fixture','peer_id'=>'-1001234567890','enabled'=>true]);
        $video=Video::create(['channel_id'=>$channel->id,'telegram_message_id'=>1,'status'=>'ready','title'=>'Title']);
        $render=Render::create(['video_id'=>$video->id,'version'=>1,'status'=>'ready','caption'=>'Title']);
        $video->update(['current_render_id'=>$render->id]);
        foreach(['telegram.received','publish.sent','publish.failed','render.failed','telegram.download_failed'] as $name)
            ActivityLog::record($name,'Video '.$video->id);
        $this->assertSame([],$service->events());
        ActivityLog::record('render.ready','Video '.$video->id.' / version 1');
        $event=ActivityLog::max('id');
        $this->assertSame([['telegram_id'=>123456,'event_id'=>$event]],$service->events());
        $this->assertSame($video->id,$service->current($event,$admin())->id);
        $this->assertNull($service->current($event-1,$admin()));
        DB::table('bot_admins')->where('id',$adminId)->update(['notifications'=>false]);
        $this->assertSame([],$service->events());
        $this->assertNull($service->current($event,$admin()));
        DB::table('bot_admins')->where('id',$adminId)->update(['notifications'=>true,'event_cursor'=>$event]);
        $this->assertSame([],$service->events());
        $this->assertNull($service->current($event,$admin()));
        $new=Render::create(['video_id'=>$video->id,'version'=>2,'status'=>'ready','caption'=>'Title']);
        $video->update(['current_render_id'=>$new->id]);
        ActivityLog::record('render.ready','Video '.$video->id.' / version 1');
        $this->assertNull($service->current(ActivityLog::max('id'),$admin()));
        ActivityLog::record('render.ready','Video '.$video->id.' / version 2');
        $this->assertSame($new->id,$service->current(ActivityLog::max('id'),$admin())->current_render_id);
        Publication::create(['video_id'=>$video->id,'render_id'=>$new->id,'destination'=>'@fixture','status'=>'queued']);
        $this->assertNull($service->current(ActivityLog::max('id'),$admin()));
    }

    public function test_ready_notification_prepares_full_video_and_artwork(): void {
        Storage::fake('private');
        $disk=Storage::disk('private');
        $source=$disk->path('fixture.mp4');
        $p=new Process(['ffmpeg','-v','error','-y','-f','lavfi','-i','testsrc2=size=128x192:rate=25','-t','2','-c:v','libx264','-threads','1','-pix_fmt','yuv420p',$source]);
        $p->setTimeout(20);$p->mustRun();
        $hash=hash_file('sha256',$source);
        $channel=Channel::create(['label'=>'Fixture','peer_id'=>'-1001234567890','enabled'=>true]);
        $video=Video::create(['channel_id'=>$channel->id,'telegram_message_id'=>2,'status'=>'ready']);
        $render=Render::create(['video_id'=>$video->id,'version'=>1,'status'=>'ready','output_path'=>'fixture.mp4','caption'=>"Title\n\nExtra\n\n#tag\n\n@fixture"]);
        $video->update(['current_render_id'=>$render->id]);
        $media=app(ReadyVideoNotifications::class)->prepare($video->fresh());
        try {
            $this->assertSame(2,$media['duration']);
            $this->assertSame($render->id,$media['render_id']);
            $this->assertSame($render->caption,$media['caption']);
            $this->assertSame($hash,hash_file('sha256',$source));
            $this->assertNotSame($source,$media['path']);
            $this->assertFileExists($media['path']);
            $this->assertSame(IMAGETYPE_JPEG,getimagesize($media['cover'])[2]);
            $this->assertLessThanOrEqual(320,max(array_slice(getimagesize($media['thumbnail']),0,2)));
        } finally {
            foreach(['path','cover','thumbnail'] as $key)unlink($media[$key]);
        }
    }
}
