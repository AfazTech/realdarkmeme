<?php
namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

final class BotVideoPreview
{
    private const LIMIT=49*1024*1024;

    private function inspect(string $path): array {
        $p=new Process(['ffprobe','-v','error','-show_streams','-show_format','-of','json',$path]);
        $p->setTimeout(10);$p->mustRun();
        $data=json_decode($p->getOutput(),true,32,JSON_THROW_ON_ERROR);
        $streams=array_values(array_filter($data['streams']??[],fn($s)=>($s['codec_type']??'')==='video'&&!($s['disposition']['attached_pic']??0)));
        $video=$streams[0]??[];
        $duration=(float)($video['duration']??$data['format']['duration']??0);
        if(!is_finite($duration)||$duration<=0||empty($video['width'])||empty($video['height']))
            throw ValidationException::withMessages(['bot'=>'This video is incomplete or invalid. Try rendering it again.']);
        return ['duration'=>max(1,(int)ceil($duration)),'seconds'=>$duration,'width'=>(int)$video['width'],'height'=>(int)$video['height'],
            'codec'=>$video['codec_name']??'','pixel_format'=>$video['pix_fmt']??'','audio'=>array_values(array_filter($data['streams']??[],fn($s)=>($s['codec_type']??'')==='audio')),
            'video_count'=>count(array_filter($data['streams']??[],fn($s)=>($s['codec_type']??'')==='video')),'format'=>$data['format']['format_name']??''];
    }

    public function prepare(string $file): array {
        $disk=Storage::disk('private');
        $source=$disk->path($file);
        $meta=$this->inspect($source);
        $excerpt=$disk->size($file)>self::LIMIT;
        $copy=!$excerpt&&$meta['codec']==='h264'&&$meta['pixel_format']==='yuv420p'
            &&collect($meta['audio'])->every(fn($s)=>($s['codec_name']??'')==='aac');
        $folder='bot-previews';
        $disk->makeDirectory($folder);
        $key=hash('sha256','telegram-v2:'.$file.':'.$disk->size($file).':'.$disk->lastModified($file));
        $target=$folder.'/'.$key.'.mp4';
        $path=$disk->path($target);
        if(!$disk->exists($target)){
            $temp=$disk->path($folder.'/'.bin2hex(random_bytes(12)).'.mp4');
            try {
                // Uppercase V excludes attached pictures. Always write a clean, streamable MP4.
                $args=[config('realdarkmeme.ffmpeg'),'-hide_banner','-loglevel','error','-y','-threads','2','-i',$source,
                    '-map','0:V:0','-map','0:a:0?','-map_metadata','-1','-map_chapters','-1','-sn','-dn'];
                if($copy)$args=array_merge($args,['-c','copy']);
                else $args=array_merge($args,$excerpt?['-t','30']:[],['-vf','scale=720:1280:force_original_aspect_ratio=decrease:force_divisible_by=2','-filter_threads','1','-c:v','libx264','-threads','2','-preset','veryfast','-crf','25','-pix_fmt','yuv420p','-r','30','-c:a','aac','-b:a','96k']);
                $p=new Process(array_merge($args,['-movflags','+faststart',$temp]));
                $p->setTimeout(65);$p->run();
                if(!$p->isSuccessful()||!is_file($temp)||filesize($temp)<1024||filesize($temp)>self::LIMIT)
                    throw ValidationException::withMessages(['bot'=>'Video preparation failed. Open the full file in the web panel.']);
                $verified=$this->inspect($temp);
                if($verified['video_count']!==1||$verified['codec']!=='h264'||$verified['pixel_format']!=='yuv420p')
                    throw ValidationException::withMessages(['bot'=>'The prepared video is not compatible with Telegram.']);
                if(!rename($temp,$path))throw new \RuntimeException('Preview could not be saved.');
            } finally {if(is_file($temp))unlink($temp);}
        }
        $out=$this->inspect($path);
        if($out['video_count']!==1||$out['codec']!=='h264'||$disk->size($target)>self::LIMIT)
            throw ValidationException::withMessages(['bot'=>'The prepared video is invalid.']);
        return ['path'=>$path,'excerpt'=>$excerpt,'duration'=>$out['duration'],'width'=>$out['width'],'height'=>$out['height']];
    }
}
