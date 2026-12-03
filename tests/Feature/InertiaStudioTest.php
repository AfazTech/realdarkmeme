<?php
namespace Tests\Feature;

use App\Models\{User,Channel,Video,Render};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InertiaStudioTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void {
        parent::setUp();
        config(['frontend.inertia'=>true]);
    }

    private function inertiaHeaders(): array {
        return ['X-Inertia'=>'true','X-Inertia-Version'=>is_file(public_path('build/manifest.json'))?hash_file('xxh128',public_path('build/manifest.json')):'','Accept'=>'text/html, application/xhtml+xml'];
    }

    private function admin(): User {
        return User::create(['username'=>'inertia-test-admin','password'=>Str::random(32)]);
    }

    public function test_library_defaults_to_ready_unpublished_videos_and_all_is_explicit(): void {
        $this->actingAs($this->admin());
        $channel=Channel::create(['label'=>'Source','peer_id'=>'-1001234567890','enabled'=>true]);
        $sender=\App\Models\Sender::create(['name'=>'Fixture','type'=>'telegram','enabled'=>true,'destination'=>'@fixture']);
        $videos=[];
        foreach(['ready','ready','queued','ready'] as $i=>$status){
            $v=Video::create(['channel_id'=>$channel->id,'telegram_message_id'=>$i+1,'status'=>$status]);
            $render=Render::create(['video_id'=>$v->id,'version'=>1,'status'=>'ready','caption'=>'Fixture']);
            $v->update(['current_render_id'=>$render->id]);
            $videos[]=$v;
            if($i===1||$i===3){
                \App\Models\Publication::create(['video_id'=>$v->id,'render_id'=>$render->id,'sender_id'=>$sender->id,'destination'=>'@fixture','status'=>$i===1?'sent':'failed']);
            }
        }
        // An older successful delivery still means the video has been published.
        $new=Render::create(['video_id'=>$videos[1]->id,'version'=>2,'status'=>'ready','caption'=>'New']);
        $videos[1]->update(['current_render_id'=>$new->id]);
        $this->get('/videos',$this->inertiaHeaders())->assertOk()->assertJsonPath('props.filter','unpublished')
            ->assertJsonPath('props.videos.total',2)->assertJsonPath('props.videos.data.0.id',$videos[3]->id)
            ->assertJsonPath('props.videos.data.1.id',$videos[0]->id)->assertJsonPath('props.videos.data.0.published',false);
        $this->get('/videos?status=all',$this->inertiaHeaders())->assertOk()->assertJsonPath('props.videos.total',4);
        $this->get('/videos?status=published',$this->inertiaHeaders())->assertOk()->assertJsonPath('props.videos.total',1)->assertJsonPath('props.videos.data.0.id',$videos[1]->id)->assertJsonPath('props.videos.data.0.published',true);
        $this->get('/videos?status=ready',$this->inertiaHeaders())->assertOk()->assertJsonPath('props.videos.total',3);
        config(['frontend.inertia'=>false]);
        $this->get('/videos')->assertOk()->assertSee('library-grid')->assertSee('Unpublished');
    }

    public function test_guest_gets_react_login_and_protected_pages_require_auth(): void {
        $this->get('/login',$this->inertiaHeaders())->assertOk()->assertHeader('X-Inertia','true')->assertJsonPath('component','Login');
        $this->get('/',$this->inertiaHeaders())->assertRedirect('/login');
    }

    public function test_pages_return_safe_inertia_props(): void {
        $user=$this->admin();
        $source=Channel::create(['label'=>'Source','peer_id'=>'-1001234567890','enabled'=>true]);
        $video=Video::create(['channel_id'=>$source->id,'telegram_message_id'=>1,'status'=>'ready','source_path'=>'fixture-source-path']);
        $render=Render::create(['video_id'=>$video->id,'version'=>1,'status'=>'ready','poster_path'=>'fixture-poster-path']);
        $video->update(['current_render_id'=>$render->id]);
        $this->actingAs($user)->get('/',$this->inertiaHeaders())->assertOk()->assertJsonPath('component','Dashboard')->assertJsonPath('props.videos.0.id',$video->id)->assertJsonMissingPath('props.videos.0.current_render')->assertDontSee('fixture-source-path')->assertDontSee('fixture-poster-path')->assertJsonMissingPath('props.auth.password');
        $this->get('/channels',$this->inertiaHeaders())->assertOk()->assertJsonPath('component','Channels')->assertJsonPath('props.channels.0.peer_id',$source->peer_id);
        $this->get('/telegram',$this->inertiaHeaders())->assertOk()->assertJsonPath('component','Telegram')->assertJsonMissingPath('props.api_hash');
    }

    public function test_channel_changes_use_inertia_redirects_and_validation(): void {
        $this->actingAs($this->admin())->from('/channels')->post('/channels',['label'=>'Source','peer_id'=>'-1001234567890'],$this->inertiaHeaders())->assertRedirect('/channels');
        $source=Channel::firstOrFail();
        $this->from('/channels')->patch('/channels/'.$source->id,['label'=>'Renamed','enabled'=>false],$this->inertiaHeaders())->assertStatus(303)->assertRedirect('/channels');
        $this->assertDatabaseHas('channels',['id'=>$source->id,'label'=>'Renamed','enabled'=>false]);
        $this->from('/channels')->post('/channels',['label'=>'','peer_id'=>'invalid!'],$this->inertiaHeaders())->assertRedirect('/channels')->assertSessionHasErrors('label');
    }

    public function test_partial_reload_returns_only_requested_page_data(): void {
        $this->actingAs($this->admin())->get('/',array_merge($this->inertiaHeaders(),['X-Inertia-Partial-Component'=>'Dashboard','X-Inertia-Partial-Data'=>'health']))
            ->assertOk()->assertJsonStructure(['props'=>['health']])->assertJsonMissingPath('props.videos');
    }

    public function test_initial_html_has_inertia_root_and_build_assets(): void {
        if(!is_file(public_path('build/manifest.json'))) $this->markTestSkipped('Build assets are generated by npm run build.');
        $this->actingAs($this->admin())->get('/')->assertOk()->assertSee('data-page',false)->assertSee('/build/assets/',false);
    }
    public function test_all_remaining_pages_use_inertia(): void {
        $this->actingAs($this->admin());
        $source=Channel::create(['label'=>'Source','peer_id'=>'-1001234567890','enabled'=>true]);
        $video=Video::create(['channel_id'=>$source->id,'telegram_message_id'=>1,'status'=>'ready','source_path'=>'fixture-source-path']);
        foreach ([
            '/videos'=>'Videos','/videos/'.$video->id=>'VideoDetail','/queues'=>'Queues',
            '/queues?tab=jobs'=>'Queues','/queues?tab=failed'=>'Queues','/queues?tab=renders'=>'Queues','/queues?tab=telegram'=>'Queues',
            '/senders'=>'Senders','/settings'=>'StudioSettings','/settings/media'=>'MediaSettings',
            '/settings/rendering/cover'=>'RenderSettings','/settings/rendering/output'=>'RenderSettings',
            '/app-settings'=>'AppSettings','/app-settings/captions'=>'CaptionSettings','/app-settings/security'=>'SecuritySettings',
        ] as $url=>$component) {
            $this->get($url,$this->inertiaHeaders())->assertOk()->assertHeader('X-Inertia','true')->assertJsonPath('component',$component);
        }
        $this->get('/videos/'.$video->id,$this->inertiaHeaders())->assertDontSee('fixture-source-path');
    }

    public function test_sender_and_queue_props_do_not_include_secret_fields(): void {
        $this->actingAs($this->admin());
        $sender=\App\Models\Sender::create(['name'=>'Fixture','type'=>'telegram','enabled'=>true,'destination'=>'@fixture','api_url'=>'https://api.telegram.org/bot','token'=>Str::random(50)]);
        $this->get('/senders',$this->inertiaHeaders())->assertOk()->assertJsonPath('props.senders.0.has_token',true)->assertJsonMissingPath('props.senders.0.token')->assertDontSee($sender->token);
        \DB::table('jobs')->insert(['queue'=>'telegram','payload'=>json_encode(['displayName'=>'App\\Jobs\\TelegramAuthJob','private_data'=>Str::random(50)]),'attempts'=>0,'reserved_at'=>null,'available_at'=>time(),'created_at'=>time()]);
        $this->get('/queues?tab=jobs',$this->inertiaHeaders())->assertOk()->assertJsonPath('props.jobs.data.0.name','TelegramAuthJob')->assertJsonMissingPath('props.jobs.data.0.payload')->assertDontSee('private_data');
    }
    public function test_flash_notification_has_unique_id_and_clears_on_partial_reload(): void {
        $this->actingAs($this->admin());
        $this->withSession(['ok'=>'Channel verification queued.','_flash'=>['old'=>['ok'],'new'=>[]]])->get('/channels',$this->inertiaHeaders())
            ->assertOk()->assertJsonPath('props.flash.ok','Channel verification queued.')
            ->assertJsonStructure(['props'=>['flash'=>['notice_id']]]);
        $this->get('/channels',array_merge($this->inertiaHeaders(),[
            'X-Inertia-Partial-Component'=>'Channels','X-Inertia-Partial-Data'=>'channels,operation'
        ]))->assertOk()->assertJsonPath('props.flash.ok',null)->assertJsonPath('props.flash.notice_id',null);
    }
}
