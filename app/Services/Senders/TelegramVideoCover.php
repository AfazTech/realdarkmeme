<?php
declare(strict_types=1);

namespace App\Services\Senders;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

final class TelegramVideoCover
{
    /** Extract the exact rendered artwork before the upload MP4 is stripped of attached pictures. */
    public function prepare(string $source): array
    {
        $disk=Storage::disk('private');
        $disk->makeDirectory('publish-temp');
        $prefix=$disk->path('publish-temp/'.bin2hex(random_bytes(16)));
        $cover=$prefix.'-cover.jpg';
        $thumbnail=$prefix.'-thumb.jpg';
        try {
            $probe=new Process(['ffprobe','-v','error','-select_streams','v','-show_entries','stream=index:stream_disposition=attached_pic','-of','json',$source]);
            $probe->setTimeout(15);
            $probe->mustRun();
            $streams=json_decode($probe->getOutput(),true,32,JSON_THROW_ON_ERROR)['streams']??[];
            $map='0:V:0';
            foreach($streams as $stream){
                if($stream['disposition']['attached_pic']??0){
                    $map='0:'.(int)$stream['index'];
                    break;
                }
            }
            $this->jpeg($source,$map,'scale=1080:1920:force_original_aspect_ratio=decrease:force_divisible_by=2',$cover);
            $this->jpeg($cover,'0:v:0','scale=320:320:force_original_aspect_ratio=decrease:force_divisible_by=2',$thumbnail);
            $size=getimagesize($thumbnail);
            if(!$size||$size[0]>320||$size[1]>320||filesize($thumbnail)>=200000)
                throw new PreparationFailed('Telegram thumbnail is invalid.');
            return ['cover'=>$cover,'thumbnail'=>$thumbnail];
        } catch(\Throwable $e) {
            foreach([$cover,$thumbnail] as $path)if(is_file($path))unlink($path);
            if($e instanceof PreparationFailed)throw $e;
            throw new PreparationFailed('Could not prepare the video cover before upload.',0,$e);
        }
    }

    private function jpeg(string $source,string $map,string $scale,string $target): void
    {
        $p=new Process([config('realdarkmeme.ffmpeg'),'-hide_banner','-loglevel','error','-y','-threads','2','-i',$source,
            '-map',$map,'-frames:v','1','-vf',$scale,'-filter_threads','1','-c:v','mjpeg','-threads','1','-q:v','3',$target]);
        $p->setTimeout(30);
        $p->mustRun();
        $size=getimagesize($target);
        if(!$size||$size[2]!==IMAGETYPE_JPEG)throw new PreparationFailed('Rendered cover is not a valid JPEG.');
    }
}
