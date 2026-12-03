<?php
namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\{Crypt,DB,Http};
use Illuminate\Validation\ValidationException;
use Throwable;

class ManagementBotConfig
{
    const KEY='management_bot_config';

    public function read(bool $secret=false): array {
        $config=json_decode((string)Setting::fetch(self::KEY,''),true);
        if(!is_array($config)) return ['configured'=>false,'enabled'=>false,'generation'=>''];
        $result=['configured'=>!empty($config['token']),'enabled'=>(bool)($config['enabled']??false),
            'username'=>$config['username']??null,'bot_id'=>$config['bot_id']??null,'generation'=>$config['generation']??''];
        if($secret&&$result['configured']) $result['token']=Crypt::decryptString($config['token']);
        return $result;
    }
    public function identify(string $token): array {
        try {
            $r=Http::acceptJson()->connectTimeout(5)->timeout(12)->withOptions(['allow_redirects'=>false])
                ->post('https://api.telegram.org/bot'.$token.'/getMe');
            $result=$r->json('result');
            if(!$r->successful()||$r->json('ok')!==true||!is_array($result)||empty($result['is_bot'])
                ||!preg_match('/^[A-Za-z0-9_]{5,32}$/D',(string)($result['username']??''))||empty($result['id']))
                throw new \RuntimeException();
            return ['id'=>(string)$result['id'],'username'=>$result['username']];
        } catch(Throwable) {
            throw ValidationException::withMessages(['token'=>'Telegram could not verify this bot token. Check it and try again.']);
        }
    }
    public function save(?string $token,bool $enabled): void {
        $old=$this->read(true);
        $token=trim((string)$token);
        if($token!==''){
            if(!preg_match('/^[0-9]{5,20}:[A-Za-z0-9_-]{20,200}$/D',$token))
                throw ValidationException::withMessages(['token'=>'Invalid bot token format.']);
            $identity=$this->identify($token);
        } else {
            if(!$old['configured'])throw ValidationException::withMessages(['token'=>'Enter the management bot token first.']);
            $token=$old['token'];
            $identity=['id'=>$old['bot_id'],'username'=>$old['username']];
        }
        // Never allow the management poller to use an existing publishing bot.
        foreach(\App\Models\Sender::whereNotNull('token')->cursor() as $sender){
            if(explode(':',(string)$sender->token,2)[0]===explode(':',$token,2)[0])
                throw ValidationException::withMessages(['token'=>'Use a separate bot from your publishing Senders.']);
        }
        DB::transaction(function()use($identity,$token,$enabled,$old){
            if(($old['bot_id']??null)!==$identity['id']) DB::table('bot_admins')->delete();
            DB::table('bot_pairings')->delete();
            Setting::store(self::KEY,json_encode(['token'=>Crypt::encryptString($token),'enabled'=>$enabled,
                'username'=>$identity['username'],'bot_id'=>$identity['id'],'generation'=>bin2hex(random_bytes(16))],JSON_THROW_ON_ERROR));
        });
    }
}
