<?php
namespace Tests\Feature;

use App\Models\{User,Setting,Channel,Video,Render};
use App\Services\{BotAdminAccess,ManagementBotConfig};
use App\Actions\VideoActions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http,Queue,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ManagementBotTest extends TestCase
{
    use RefreshDatabase;
    private function admin(): User { return User::create(['username'=>'bot-test-'.Str::random(8),'password'=>Str::random(32)]); }
    private function configure(int $id=123456): string {
        $token=$id.':'.Str::random(32);
        Http::fake(fn($request)=>Http::response(['ok'=>true,'result'=>['id'=>(int)preg_replace('~^.*?/bot([0-9]+):.*$~','$1',$request->url()),'is_bot'=>true,'username'=>'fixture_management_bot']]));
        app(ManagementBotConfig::class)->save($token,true);
        return $token;
    }
    private function code(string $url): string {return explode('link_',$url,2)[1];}

    public function test_token_is_encrypted_and_not_in_panel_props(): void {
        $admin=$this->admin();
        $token=$this->configure();
        $this->assertStringNotContainsString($token,Setting::fetch(ManagementBotConfig::KEY));
        $this->assertSame($token,app(ManagementBotConfig::class)->read(true)['token']);
        config(['frontend.inertia'=>true]);
        $this->actingAs($admin)->get('/bot',['X-Inertia'=>'true','X-Inertia-Version'=>hash_file('xxh128',public_path('build/manifest.json'))])
            ->assertOk()->assertJsonPath('component','ManagementBot')->assertJsonPath('props.bot.configured',true)->assertJsonMissingPath('props.bot.token')->assertDontSee($token);
    }

    public function test_pairing_is_authenticated_expiring_single_use_and_revocable(): void {
        $this->configure();
        $user=$this->admin();
        $config=app(ManagementBotConfig::class)->read();
        $access=app(BotAdminAccess::class);
        $this->post('/bot/link')->assertRedirect('/login');
        $this->actingAs($user)->from('/bot')->post('/bot/link')->assertRedirect('/bot')->assertSessionHas('bot_pair_link');
        $code=$this->code(session('bot_pair_link'));
        $this->assertNotSame($code,DB::table('bot_pairings')->value('digest'));
        $this->assertFalse($access->pair(Str::random(48),123,$config['generation']));
        $this->assertFalse($access->pair($code,123,'wrong-generation'));
        $this->assertTrue($access->pair($code,123,$config['generation']));
        $this->assertFalse($access->pair($code,456,$config['generation']));
        $this->assertSame($user->id,$access->admin(123)->user_id);
        $this->from('/bot')->post('/bot/unlink')->assertRedirect('/bot');
        $this->assertNull($access->admin(123));
        $expired=$this->code($access->issue($user->id,$config));
        $this->travel(6)->minutes();
        $this->assertFalse($access->pair($expired,123,$config['generation']));
    }

    public function test_pairing_prevents_other_panel_user_claiming_same_telegram_identity(): void {
        $this->configure();$c=app(ManagementBotConfig::class)->read();$a=app(BotAdminAccess::class);
        $u=$this->admin();$other=$this->admin();
        $this->assertTrue($a->pair($this->code($a->issue($u->id,$c)),123,$c['generation']));
        $this->assertFalse($a->pair($this->code($a->issue($other->id,$c)),123,$c['generation']));
        $this->assertSame($u->id,$a->admin(123)->user_id);
        $this->configure(654321);
        $this->assertNull($a->admin(123));
        $this->assertDatabaseCount('bot_pairings',0);
    }
    public function test_video_actions_reject_stale_render_and_sync_caption(): void {
        Queue::fake();Storage::fake('private');
        $user=$this->admin();
        $c=Channel::create(['label'=>'Source','peer_id'=>'-1001234567890','enabled'=>true]);
        Storage::disk('private')->put('fixture.mp4','fixture');
        $v=Video::create(['channel_id'=>$c->id,'telegram_message_id'=>1,'status'=>'ready','source_path'=>'fixture.mp4','caption_body'=>'old body']);
        $r=Render::create(['video_id'=>$v->id,'version'=>1,'status'=>'ready','output_path'=>'fixture.mp4']);
        $v->update(['current_render_id'=>$r->id]);
        try {app(VideoActions::class)->remake($v,['title'=>'New title'],$user->id,$r->id+1);$this->fail('Stale action accepted');}
        catch(ValidationException){}
        $this->assertSame('ready',$v->fresh()->status);
        app(VideoActions::class)->remake($v,['title'=>'New title'],$user->id,$r->id);
        $this->assertSame('queued',$v->fresh()->status);
        $this->assertSame('old body',$v->fresh()->caption_body);
        $this->assertSame("New title\n\nold body",$v->fresh()->caption);
        Queue::assertPushed(\App\Jobs\ProcessVideo::class,1);
    }
    public function test_management_bot_and_sender_can_share_token_in_either_configuration_order(): void {
        $user=$this->admin();
        $token=$this->configure();
        $payload=['name'=>'Shared bot','type'=>'telegram','destination'=>'@fixture_channel','api_url'=>'https://api.telegram.org/bot','token'=>$token];
        $this->actingAs($user)->from('/senders')->post('/senders',$payload)->assertRedirect('/senders')->assertSessionHasNoErrors();
        $sender=\App\Models\Sender::firstOrFail();
        $this->assertSame($token,$sender->token);
        $this->from('/senders')->patch('/senders/'.$sender->id,$payload+['enabled'=>true])->assertRedirect('/senders')->assertSessionHasNoErrors();
        $access=app(BotAdminAccess::class);
        $config=app(ManagementBotConfig::class);
        $this->assertTrue($access->pair($this->code($access->issue($user->id,$config->read())),123,$config->read()['generation']));
        $this->from('/bot')->post('/bot/config',['token'=>$token,'enabled'=>true])->assertRedirect('/bot')->assertSessionHasNoErrors();
        $this->assertSame($token,$config->read(true)['token']);
        $this->assertSame($user->id,$access->admin(123)->user_id);
        $this->assertSame($token,$sender->fresh()->token);
    }
}
