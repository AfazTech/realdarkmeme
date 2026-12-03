<?php
namespace App\Http\Controllers;
use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use App\Models\{Channel,ActivityLog};
use Illuminate\Validation\ValidationException;
use App\Jobs\CheckSourceChannel;
use App\Services\TelegramAuthState;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Support\Str;
class ChannelController extends Controller
{
 public function index(){
    $data=['channels'=>Channel::whereNull('removed_at')->withCount('videos')->latest()->get(),'operation'=>Cache::get(CheckSourceChannel::key(auth()->id()))];
    if(config('frontend.inertia')) return \Inertia\Inertia::render('Channels',$data);
    return view('channels.index',$data);
 }
 public function store(Request $r){
    $v=$r->validate(['peer_id'=>'required|string|max:80','label'=>'required|string|max:120']);
    $v['peer_id']=trim($v['peer_id']);
    if(preg_match('~^(?:@?[A-Za-z][A-Za-z0-9_]{3,31}|https://t\.me/[A-Za-z][A-Za-z0-9_]{3,31}/?)$~D',$v['peer_id'])) {
        $peer='@'.ltrim(rtrim(preg_replace('~^https://t\.me/~','',$v['peer_id']),'/'),'@');
        return $this->queueCheck($peer,$v['label']);
    }
    if(!preg_match('/^-100[0-9]{5,20}$/D',$v['peer_id']))throw ValidationException::withMessages(['peer_id'=>'Enter a valid channel username or numeric peer ID starting with -100.']);
    DB::transaction(function()use($v){
        $channel=Channel::where('peer_id',$v['peer_id'])->lockForUpdate()->first();
        if($channel&&!$channel->removed_at)throw ValidationException::withMessages(['peer_id'=>'This channel is already configured.']);
        if($channel)$channel->update(['label'=>$v['label'],'enabled'=>true,'removed_at'=>null,'access_status'=>'unchecked','access_checked_at'=>null]);
        else Channel::create($v+['enabled'=>true]);
        ActivityLog::record('channel.add',$v['peer_id'],auth()->id());
    });
    return back()->with('ok','Source channel added.');
 }
 public function check(Channel $channel) { abort_if($channel->removed_at,404); return $this->queueCheck($channel->peer_id,$channel->label,$channel->id); }
 private function queueCheck(string $peer,string $label,?int $id=null) {
    if(app(TelegramAuthState::class)->read()['state']!=='connected') throw ValidationException::withMessages(['peer_id'=>'Connect the Telegram account before checking a channel.']);
    $userId=auth()->id(); $key=CheckSourceChannel::key($userId);
    $lock=Cache::lock($key.':lock',10);
    if(!$lock->get()) throw ValidationException::withMessages(['peer_id'=>'Another channel check is starting.']);
    try {
        if(Cache::get($key)['busy']??false) throw ValidationException::withMessages(['peer_id'=>'A channel check is already queued.']);
        $operation=(string)Str::uuid();
        Cache::put($key,['id'=>$operation,'busy'=>true],180);
        try { CheckSourceChannel::dispatch($userId,$operation,$peer,$label,$id); }
        catch (\Throwable $e) { Cache::forget($key); throw $e; }
    } finally { $lock->release(); }
    return back()->with('ok','Channel verification queued.');
 }
 public function update(Request $r,Channel $channel){
    $v=$r->validate(['label'=>'required|string|max:120','enabled'=>'sometimes|boolean']);
    abort_unless(Channel::whereKey($channel->id)->whereNull('removed_at')->update(['label'=>$v['label'],'enabled'=>$r->boolean('enabled')]),404);
    ActivityLog::record('channel.update',$channel->peer_id,auth()->id());
    return back()->with('ok','Channel settings saved.');
 }
 public function destroy(Channel $channel){
    Channel::whereKey($channel->id)->whereNull('removed_at')->update(['enabled'=>false,'removed_at'=>now()]);
    ActivityLog::record('channel.remove',$channel->peer_id,auth()->id());
    return back()->with('ok','Source channel removed. Existing videos are preserved.');
 }
}
