<?php
namespace App\Services;

use App\Models\{Channel,Sender};
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Throwable;

class StudioHealthStatus
{
    public function service(string $unit): string
    {
        if (app()->environment('testing')) return 'unknown';
        try {
            $p=new Process(['/usr/bin/systemctl','is-active',$unit]);
            $p->setTimeout(2);
            $p->run();
            $state=trim($p->getOutput());
            return in_array($state,['active','inactive','failed','activating','deactivating','reloading'],true)?$state:'unknown';
        } catch(Throwable) { return 'unknown'; }
    }

    public function snapshot(): array
    {
        $auth=app(TelegramAuthState::class)->read();
        $connected=$auth['state']==='connected'&&!$auth['busy'];
        $sources=Channel::where('enabled',true)->count();
        $verified=Channel::where('enabled',true)->where('access_status','accessible')->where('access_checked_at','>=',now()->subDay())->count();
        $listener=$this->service('rdm-listener.service');
        $heartbeat=storage_path('app/private/telegram/listener.heartbeat');
        clearstatcache(true,$heartbeat);
        $seen=is_file($heartbeat)?filemtime($heartbeat):false;
        $fresh=$seen!==false && $seen>=time()-45;
        $listening=$listener==='active'&&$fresh;
        $workers=[];
        foreach(['Render'=>'rdm-render.service','Publish'=>'rdm-publish.service','Telegram Auth'=>'rdm-telegram.service'] as $name=>$unit) $workers[$name]=$this->service($unit);
        $senders=Sender::where('enabled',true)->whereNotNull('token')->where('destination','<>','')->count();
        $failed=DB::table('failed_jobs')->count();
        $pending=DB::table('jobs')->count();
        return [
            'connected'=>$connected,'auth_busy'=>$auth['busy'],'sources'=>$sources,'verified'=>$verified,
            'listener'=>$listener,'listening'=>$listening,'heartbeat'=>$seen?:null,'workers'=>$workers,
            'senders'=>$senders,'failed'=>$failed,'pending'=>$pending,
            'ready'=>$connected&&$sources>0&&$sources===$verified&&$listening&&count(array_filter($workers,fn($s)=>$s==='active'))===count($workers)&&$senders>0&&$failed===0
        ];
    }
}
