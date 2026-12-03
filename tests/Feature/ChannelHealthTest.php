<?php
namespace Tests\Feature;
use App\Jobs\CheckSourceChannel;
use App\Models\{Channel,User,Sender};
use App\Services\{TelegramAuthClient,TelegramAuthState,StudioHealthStatus};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache,Queue};
use Tests\TestCase;

class ChannelHealthTest extends TestCase
{
    use RefreshDatabase;
    private function connected(): void {
        $state=\Mockery::mock(TelegramAuthState::class);
        $state->shouldReceive('read')->andReturn(['state'=>'connected','busy'=>false]);
        $this->app->instance(TelegramAuthState::class,$state);
    }
    public function test_username_is_resolved_in_worker_and_saved_as_numeric_peer(): void {
        Queue::fake();
        $this->connected();
        $admin=User::create(['username'=>'admin','password'=>'secret']);
        $this->actingAs($admin)->post('/channels',['peer_id'=>'https://t.me/example_channel','label'=>'Example'])->assertSessionHas('ok');
        $this->assertDatabaseCount('channels',0);
        $job=Queue::pushed(CheckSourceChannel::class)->first();
        $this->assertSame('@example_channel',$job->peer);
        $client=\Mockery::mock(TelegramAuthClient::class);
        $client->shouldReceive('run')->once()->with('channel',['peer'=>'@example_channel'])->andReturn(['ok'=>true,'state'=>'connected','peer_id'=>'-1001234567890','access'=>'accessible','message'=>'Verified']);
        $job->handle($client);
        $this->assertDatabaseHas('channels',['peer_id'=>'-1001234567890','enabled'=>true,'access_status'=>'accessible']);
        $this->assertFalse(Cache::get(CheckSourceChannel::key($admin->id))['busy']);
    }
    public function test_access_check_records_denial_without_deleting_source(): void {
        Queue::fake();
        $this->connected();
        $admin=User::create(['username'=>'admin','password'=>'secret']);
        $channel=Channel::create(['peer_id'=>'-1001234567890','label'=>'Source','enabled'=>true]);
        $this->actingAs($admin)->post('/channels/'.$channel->id.'/check')->assertSessionHas('ok');
        $client=\Mockery::mock(TelegramAuthClient::class);
        $client->shouldReceive('run')->once()->andReturn(['ok'=>false,'state'=>'connected','access'=>'no_access','message'=>'No access']);
        Queue::pushed(CheckSourceChannel::class)->first()->handle($client);
        $this->assertSame('no_access',$channel->fresh()->access_status);
        $this->get('/channels')->assertOk()->assertSee('No access')->assertSee('Check access');
    }
    public function test_dashboard_never_marks_listener_ready_without_heartbeat(): void {
        $this->connected();
        $admin=User::create(['username'=>'admin','password'=>'secret']);
        Channel::create(['peer_id'=>'-1001234567890','label'=>'Source','enabled'=>true,'access_status'=>'accessible','access_checked_at'=>now()]);
        Sender::create(['name'=>'Main','type'=>'telegram','enabled'=>true,'destination'=>'@example','token'=>'123456789:ABCDEFGHIJKLMNOPQRSTUVWXYZ123456']);
        $health=\Mockery::mock(StudioHealthStatus::class)->makePartial();
        $health->shouldReceive('service')->andReturn('active');
        $this->app->instance(StudioHealthStatus::class,$health);
        $this->actingAs($admin)->get('/')->assertOk()->assertSee('System Health')->assertSee('Waiting for heartbeat')->assertSee('Needs attention');
    }
}
