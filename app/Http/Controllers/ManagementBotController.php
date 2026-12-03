<?php
namespace App\Http\Controllers;
use App\Services\{ManagementBotConfig,BotAdminAccess,StudioHealthStatus};
use App\Support\StudioPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ManagementBotController
{
    public function index(Request $request,ManagementBotConfig $config) {
        $state=$config->read();
        $admin=DB::table('bot_admins')->where('user_id',$request->user()->id)->first(['telegram_user_id','notifications','created_at']);
        $admins=DB::table('bot_admins')->join('users','users.id','=','bot_admins.user_id')->orderBy('users.username')->get(['users.id','users.username','bot_admins.telegram_user_id','bot_admins.notifications']);
        return StudioPage::render('ManagementBot','bot.index',[
            'bot'=>array_diff_key($state,['generation'=>true]),'admin'=>$admin,'admins'=>$admins,
            'pairLink'=>$request->session()->get('bot_pair_link'),
            'service'=>app(StudioHealthStatus::class)->service('rdm-bot.service'),
            'notifyService'=>app(StudioHealthStatus::class)->service('rdm-notify.service'),
        ]);
    }
    public function save(Request $request,ManagementBotConfig $config) {
        $v=$request->validate(['token'=>'nullable|string|max:225','enabled'=>'required|boolean']);
        $config->save($v['token']??null,(bool)$v['enabled']);
        return back()->with('ok','Management bot configuration saved.');
    }
    public function link(Request $request,ManagementBotConfig $config,BotAdminAccess $access) {
        return back()->with('bot_pair_link',$access->issue($request->user()->id,$config->read()));
    }
    public function unlink(Request $request,BotAdminAccess $access) {
        $access->revoke($request->user()->id);
        return back()->with('ok','Your Telegram administrator access was revoked.');
    }
    public function notifications(Request $request) {
        $v=$request->validate(['notifications'=>'required|boolean']);
        DB::table('bot_admins')->where('user_id',$request->user()->id)->update([
            'notifications'=>(bool)$v['notifications'],'event_cursor'=>(int)DB::table('activity_logs')->max('id'),'updated_at'=>now()
        ]);
        return back()->with('ok','Notification preference updated.');
    }
}
