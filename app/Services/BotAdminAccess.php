<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BotAdminAccess
{
    public function issue(int $userId, array $config): string {
        if(!$config['configured']||!$config['enabled'])
            throw ValidationException::withMessages(['bot'=>'Configure and enable the management bot first.']);
        $code=bin2hex(random_bytes(24));
        DB::table('bot_pairings')->updateOrInsert(['user_id'=>$userId],[
            'digest'=>hash('sha256',$code),'generation'=>$config['generation'],'expires_at'=>now()->addMinutes(5),
            'created_at'=>now(),'updated_at'=>now()
        ]);
        return 'https://t.me/'.$config['username'].'?start=link_'.$code;
    }
    public function pair(string $code,int $telegramId,string $generation): bool {
        if($telegramId<=0||!preg_match('/^[a-f0-9]{48}$/D',$code))return false;
        return DB::transaction(function()use($code,$telegramId,$generation){
            $digest=hash('sha256',$code);
            $pair=DB::table('bot_pairings')->where('digest',$digest)->where('generation',$generation)->where('expires_at','>',now())->first();
            if(!$pair)return false;
            if(DB::table('bot_admins')->where('telegram_user_id',$telegramId)->where('user_id','!=',$pair->user_id)->exists())return false;
            if(DB::table('bot_pairings')->where('digest',$digest)->where('generation',$generation)->where('expires_at','>',now())->delete()!==1)return false;
            DB::table('bot_admins')->updateOrInsert(['user_id'=>$pair->user_id],[
                'telegram_user_id'=>$telegramId,'notifications'=>true,'event_cursor'=>(int)DB::table('activity_logs')->max('id'),
                'created_at'=>now(),'updated_at'=>now()
            ]);
            return true;
        });
    }
    public function revoke(int $userId): void {
        DB::transaction(function()use($userId){
            DB::table('bot_pairings')->where('user_id',$userId)->delete();
            DB::table('bot_admins')->where('user_id',$userId)->delete();
        });
    }
    public function admin(int $telegramId): ?object {
        return DB::table('bot_admins')->where('telegram_user_id',$telegramId)->first();
    }
}
