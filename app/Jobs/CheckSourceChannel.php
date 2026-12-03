<?php
namespace App\Jobs;
use App\Models\Channel;
use App\Services\TelegramAuthClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

class CheckSourceChannel implements ShouldQueue
{
    use Queueable;
    public int $tries=1;
    public int $timeout=105;
    public function __construct(public int $userId, public string $operation, public string $peer, public string $label, public ?int $channelId=null) {
        $this->onConnection('database')->onQueue('telegram');
    }
    public static function key(int $userId): string { return 'channel-operation:'.$userId; }
    public function handle(TelegramAuthClient $client): void {
        $key=self::key($this->userId);
        if ((Cache::get($key)['id']??null)!==$this->operation) return;
        try {
            $result=$client->run('channel',['peer'=>$this->peer]);
            $status=$result['access']??'unknown';
            if (!in_array($status,['accessible','no_access','unknown'],true)) $status='unknown';
            $id=(string)($result['peer_id']??'');
            $message=(string)($result['message']??'Channel could not be verified.');
            if ((Cache::get($key)['id']??null)!==$this->operation) return;
            if ($this->channelId !== null) {
                Channel::whereKey($this->channelId)->whereNull('removed_at')->where('peer_id',$this->peer)->update(['access_status'=>$status,'access_checked_at'=>now()]);
            } elseif (preg_match('/^-100[0-9]{5,20}$/D',$id)) {
                $channel=Channel::firstOrCreate(['peer_id'=>$id],['label'=>$this->label,'enabled'=>$status==='accessible']);
                if ($channel->wasRecentlyCreated || $channel->removed_at) {
                    $channel->update(['label'=>$this->label,'enabled'=>$status==='accessible','removed_at'=>null,'access_status'=>$status,'access_checked_at'=>now()]);
                    $message='Channel added. '.$message;
                } else {
                    $message='This channel is already configured.';
                }
            }
            Cache::put($key,['id'=>$this->operation,'busy'=>false,'message'=>$message,'ok'=>$status==='accessible'],600);
        } catch(Throwable $e) {
            report($e);
            $this->failed($e);
        }
    }
    public function failed(?Throwable $e): void {
        $key=self::key($this->userId);
        if ((Cache::get($key)['id']??null)===$this->operation) {
            if ($this->channelId!==null) Channel::whereKey($this->channelId)->whereNull('removed_at')->update(['access_status'=>'unknown','access_checked_at'=>now()]);
            Cache::put($key,['id'=>$this->operation,'busy'=>false,'ok'=>false,'message'=>'Channel verification failed. Check Telegram connection and try again.'],600);
        }
    }
}
