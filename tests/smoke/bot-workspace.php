<?php
/** Standalone regression test; always uses an isolated SQLite memory database. */
use App\Models\{ActivityLog,Channel,Publication,Render,User,Video};
use App\Services\{BotLibrary,BotNotificationPreferences,ReadyVideoNotifications};
use Illuminate\Support\Facades\{Artisan,DB};
use Illuminate\Validation\ValidationException;

putenv('APP_ENV=testing');
putenv('APP_CONFIG_CACHE=/tmp/rdm-workspace-unused-config-'.getmypid().'.php');
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
putenv('CACHE_STORE=array');
putenv('QUEUE_CONNECTION=sync');
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','database.connections.sqlite.url'=>null]);
DB::purge('sqlite');
if(DB::connection()->getDatabaseName()!==':memory:')throw new RuntimeException('Unsafe test database.');
if(Artisan::call('migrate',['--force'=>true])!==0)throw new RuntimeException(Artisan::output());
function check(bool $ok,string $label): void {
    if(!$ok)throw new RuntimeException('FAIL: '.$label);
    echo "PASS: $label\n";
}
$u=User::create(['username'=>'workspace-fixture','password'=>'fixture-password']);
$adminId=DB::table('bot_admins')->insertGetId(['user_id'=>$u->id,'telegram_user_id'=>12345,'notifications'=>true,'event_cursor'=>0]);
$admin=fn()=>DB::table('bot_admins')->find($adminId);
$c=Channel::create(['label'=>'Source A','peer_id'=>'-1001234567890','enabled'=>true]);
$d=Channel::create(['label'=>'Source B','peer_id'=>'-1001234567891','enabled'=>true]);
$make=function($n,$source,$status,$title) {
    $v=Video::create(['channel_id'=>$source->id,'telegram_message_id'=>$n,'status'=>$status,'title'=>$title]);
    $r=Render::create(['video_id'=>$v->id,'version'=>1,'status'=>$status]);
    $v->update(['current_render_id'=>$r->id]);return $v;
};
$ready=$make(1,$c,'ready','Review this');
$sent=$make(2,$d,'ready','Published video');
$queued=$make(3,$c,'ready','Pending delivery');
$partial=$make(4,$c,'ready','Partial delivery');
$failed=$make(5,$c,'failed','Broken render');
$processing=$make(6,$d,'processing','Processing');
$pub=function($v,$status,$destination){return Publication::create(['video_id'=>$v->id,'render_id'=>$v->current_render_id,'destination'=>$destination,'status'=>$status]);};
$p=$pub($sent,'sent','@a');
$pub($queued,'queued','@a');
$pub($partial,'sent','@a');
$error=$pub($partial,'uncertain','@b');
$l=app(BotLibrary::class);
check($l->counts()===['all'=>6,'ready'=>1,'published'=>1,'publishing'=>1,'partial'=>1,'publish_failed'=>1,'processing'=>1,'failed'=>1,'ignored'=>0],'workspace counts distinguish render and delivery');
$prefs=$l->change($admin(),['filter'=>'ready','channel'=>$c->id,'search'=>'Review','sort'=>'old']);
check($l->query($prefs)->pluck('id')->all()===[$ready->id],'combined channel/search/status filters');
check($l->preferences($admin())===$prefs,'filters persist');
$prefs=$l->change($admin(),['reset'=>true,'filter'=>'published']);
check($l->query($prefs)->pluck('id')->all()===[$sent->id]&&$prefs['search']==='','dashboard shortcut resets stale filters');
check(count($l->channels(1)['items'])===2,'source channel selector');
try{$l->change($admin(),['filter'=>'invalid']);throw new RuntimeException('Invalid filter accepted');}catch(ValidationException){}
$n=app(ReadyVideoNotifications::class);
ActivityLog::record('publish.sent','Publication '.$p->id.' / sender 1');
check($n->events()===[],'new event groups default off');
BotNotificationPreferences::set($admin(),'published','on');
check($n->events()===[],'enabling does not replay historical alerts');
ActivityLog::record('publish.sent','Publication '.$p->id.' / sender 1');
$event=ActivityLog::max('id');
check($n->events()===[['telegram_id'=>12345,'event_id'=>$event]],'publish delivery alert selected');
check($n->notification($event,$admin())['video_id']===$sent->id,'publication alert resolves video');
DB::table('bot_admins')->where('id',$adminId)->update(['event_cursor'=>$event]);
BotNotificationPreferences::set($admin(),'publish_error','on');
ActivityLog::record('publish.uncertain','Publication '.$error->id);
$event=ActivityLog::max('id');
check(str_contains($n->notification($event,$admin())['text'],'uncertain'),'ambiguous delivery alert is explicit');
DB::table('bot_admins')->where('id',$adminId)->update(['event_cursor'=>$event]);
BotNotificationPreferences::set($admin(),'mode','text');
ActivityLog::record('render.ready','Video '.$ready->id.' / version 1');
$event=ActivityLog::max('id');
check($n->notification($event,$admin())['mode']==='text','ready notification text mode');
BotNotificationPreferences::set($admin(),'ready','off');
check($n->notification($event,$admin())===null,'ready notification disabled immediately');
DB::table('bot_admins')->where('id',$adminId)->update(['notifications'=>false]);
check($n->events()===[],'master mute');
echo "All workspace regression checks passed.\n";

DB::table('bot_admins')->where('id',$adminId)->update(['notifications'=>true]);
BotNotificationPreferences::set($admin(),'ready','on');
ActivityLog::record('render.ready','Video '.$ready->id.' / version 1');
$event=ActivityLog::max('id');
check($n->current($event,$admin())?->id===$ready->id,'ready alert eligible before ignore');
$actions=app(App\Actions\VideoActions::class);
$actions->ignore($ready,$u->id,$ready->current_render_id);
check($ready->fresh()->status==='ignored','ready video becomes ignored');
check($l->counts()['ready']===0&&$l->counts()['ignored']===1,'ignored excluded from ready workspace');
check($l->query(['filter'=>'ignored','channel'=>0,'search'=>'','sort'=>'new'])->first()->id===$ready->id,'ignored filter returns archived video');
check($n->current($event,$admin())===null,'ignored render not eligible for notification');
try{$actions->approve($ready,$u->id,$ready->current_render_id);throw new RuntimeException('Ignored video approved');}catch(ValidationException){}
try{$actions->ignore($sent,$u->id,$sent->current_render_id);throw new RuntimeException('Published video ignored');}catch(ValidationException){}
try{$actions->ignore($queued,$u->id,$queued->current_render_id);throw new RuntimeException('Approved video ignored');}catch(ValidationException){}
try{$actions->ignore($processing,$u->id,$processing->current_render_id);throw new RuntimeException('Processing video ignored');}catch(ValidationException){}
try{$actions->restore($ready,$u->id,$ready->current_render_id+1);throw new RuntimeException('Stale restore accepted');}catch(ValidationException){}
$actions->restore($ready,$u->id,$ready->current_render_id);
check($ready->fresh()->status==='ready'&&$l->counts()['ready']===1,'restore returns ready without rerender');
$actions->ignore($failed,$u->id,$failed->current_render_id);
$actions->restore($failed,$u->id,$failed->current_render_id);
check($failed->fresh()->status==='failed','restore preserves failed status');
check(ActivityLog::where('event','video.ignored')->count()===2,'ignore audit trail');
echo "All ignore regression checks passed.\n";
