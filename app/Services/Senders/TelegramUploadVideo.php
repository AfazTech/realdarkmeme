<?php
declare(strict_types=1);

namespace App\Services\Senders;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

final class TelegramUploadVideo
{
    // Stay below the official 50 MB limit, including a safety margin.
    private const LIMIT=47000000;

    private function inspect(string $path): array
    {
        $p=new Process(['ffprobe','-v','error','-show_streams','-show_format','-of','json',$path]);
        $p->setTimeout(15);
        $p->mustRun();
        $data=json_decode($p->getOutput(),true,32,JSON_THROW_ON_ERROR);
        $video=null;$audio=null;$count=0;
        foreach($data['streams']??[] as $stream){
            if($stream['codec_type']==='video'){
                $count++;
                if(!$video&&!($stream['disposition']['attached_pic']??0))$video=$stream;
            }
            if($stream['codec_type']==='audio'&&!$audio)$audio=$stream;
        }
        $seconds=(float)($video['duration']??0);
        if($seconds<=0)$seconds=(float)($data['format']['duration']??0);
        if(!$video||!is_finite($seconds)||$seconds<=0||empty($video['width'])||empty($video['height']))
            throw new PreparationFailed('Invalid video output. Render it again before publishing.');
        return ['seconds'=>$seconds,'duration'=>(int)ceil($seconds),'width'=>(int)$video['width'],'height'=>(int)$video['height'],
            'codec'=>$video['codec_name']??'','pixel_format'=>$video['pix_fmt']??'','audio'=>$audio!==null,
            'audio_codec'=>$audio['codec_name']??null,'video_count'=>$count];
    }

    private function run(array $args,string $target,int $timeout): bool
    {
        $p=new Process(array_merge($args,['-movflags','+faststart','-f','mp4',$target]));
        $p->setTimeout($timeout);
        $p->run();
        clearstatcache(true,$target);
        return $p->isSuccessful()&&is_file($target)&&filesize($target)>1024;
    }

    public function prepare(string $source,int $limit=self::LIMIT): array
    {
        $disk=Storage::disk('private');
        $disk->makeDirectory('publish-temp');
        $target=$disk->path('publish-temp/'.bin2hex(random_bytes(16)).'.mp4');
        try {
            $input=$this->inspect($source);
            $base=[config('realdarkmeme.ffmpeg'),'-hide_banner','-loglevel','error','-y','-threads','2','-i',$source,
                '-map','0:V:0','-map','0:a:0?','-map_metadata','-1','-map_chapters','-1','-sn','-dn'];
            $compatible=$input['codec']==='h264'&&$input['pixel_format']==='yuv420p'
                &&(!$input['audio']||$input['audio_codec']==='aac');
            $success=$compatible&&$this->run(array_merge($base,['-c','copy']),$target,60)&&filesize($target)<=$limit;
            if(!$success){
                // Constrain the bitrate by the complete video duration, never truncate.
                $audioRate=$input['audio']?96000:0;
                foreach([0.88,0.70] as $margin){
                    $rate=(int)floor($limit*8*$margin/$input['seconds']-$audioRate);
                    if($rate<80000)break;
                    $args=array_merge($base,['-c:v','libx264','-threads','2','-filter_threads','1','-preset','veryfast','-crf','22',
                        '-pix_fmt','yuv420p','-vf','scale=trunc(iw/2)*2:trunc(ih/2)*2',
                        '-maxrate',(string)$rate,'-bufsize',(string)$rate,'-c:a','aac','-b:a','96k']);
                    if($this->run($args,$target,300)&&filesize($target)<=$limit){$success=true;break;}
                }
            }
            if(!$success)throw new PreparationFailed('Could not fit the complete video within Telegram upload limit. Reduce the render resolution or quality.');
            $out=$this->inspect($target);
            if($out['video_count']!==1||$out['codec']!=='h264'||$out['pixel_format']!=='yuv420p'
                ||$out['audio']!==$input['audio']||abs($out['seconds']-$input['seconds'])>0.15)
                throw new PreparationFailed('The prepared upload did not preserve the complete video. No message was sent.');
            return ['path'=>$target,'duration'=>$out['duration'],'width'=>$out['width'],'height'=>$out['height']];
        } catch(\Throwable $e){
            if(is_file($target))unlink($target);
            if($e instanceof PreparationFailed)throw $e;
            throw new PreparationFailed('Telegram video preparation failed before upload.',0,$e);
        }
    }
}
