<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class BotNotificationPreferences
{
    public const GROUPS=[
        'ready'=>['render.ready'],
        'published'=>['publish.sent'],
        'publish_error'=>['publish.failed','publish.uncertain'],
        'render_error'=>['render.failed','telegram.download_failed'],
        'incoming'=>['telegram.received'],
    ];
    public static function get(object $admin): array {
        $saved=json_decode($admin->notification_preferences??'null',true)??[];
        return array_replace(['ready'=>true,'published'=>false,'publish_error'=>false,'render_error'=>false,'incoming'=>false,'mode'=>'video','since'=>[]],$saved);
    }
    public static function events(object $admin): array {
        $p=self::get($admin);$events=[];
        foreach(self::GROUPS as $key=>$names)if($p[$key])$events=array_merge($events,$names);
        return $events;
    }
    public static function eligible(Builder $query,object $admin): Builder {
        $p=self::get($admin);
        return $query->where(function($q)use($p){
            $q->whereRaw('1 = 0');
            foreach(self::GROUPS as $key=>$names)if($p[$key])
                $q->orWhere(fn($part)=>$part->whereIn('event',$names)->where('id','>',(int)($p['since'][$key]??0)));
        });
    }
    public static function set(object $admin,string $key,string $value): array {
        return DB::transaction(function()use($admin,$key,$value){
            $locked=DB::table('bot_admins')->where('id',$admin->id)->lockForUpdate()->first();
            if(!$locked||$locked->telegram_user_id!=$admin->telegram_user_id)throw ValidationException::withMessages(['bot'=>'Access changed.']);
            $p=self::get($locked);
            if($key==='mode'&&in_array($value,['video','text'],true))$p[$key]=$value;
            elseif(isset(self::GROUPS[$key])&&in_array($value,['on','off'],true)){
                if($value==='on'&&!$p[$key])$p['since'][$key]=(int)ActivityLog::max('id');
                $p[$key]=$value==='on';
            }else throw ValidationException::withMessages(['bot'=>'Invalid notification preference.']);
            DB::table('bot_admins')->where('id',$admin->id)->update(['notification_preferences'=>json_encode($p,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
            return $p;
        });
    }
}
