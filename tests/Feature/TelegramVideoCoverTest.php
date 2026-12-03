<?php
namespace Tests\Feature;

use App\Services\Senders\{TelegramVideoCover,PreparationFailed};
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class TelegramVideoCoverTest extends TestCase
{
    private function media(array $args): string {
        $p=new Process($args);$p->setTimeout(20);$p->mustRun();return $p->getOutput();
    }

    public function test_embedded_artwork_is_used_instead_of_black_video_frame(): void {
        Storage::fake('private');
        $disk=Storage::disk('private');
        $source=$disk->path('video.mp4');
        $art=$disk->path('art.png');
        $this->media(['ffmpeg','-v','error','-y','-f','lavfi','-i','color=red:s=360x640','-frames:v','1','-threads','1',$art]);
        $this->media(['ffmpeg','-v','error','-y','-f','lavfi','-i','color=black:s=360x640:r=25','-i',$art,'-t','1','-map','0:v','-map','1:v','-c:v:0','libx264','-threads','1','-c:v:1','png','-disposition:v:1','attached_pic',$source]);
        $hash=hash_file('sha256',$source);
        $out=app(TelegramVideoCover::class)->prepare($source);
        foreach($out as $key=>$path){
            $size=getimagesize($path);
            $this->assertSame(IMAGETYPE_JPEG,$size[2]);
            if($key==='thumbnail'){
                $this->assertLessThanOrEqual(320,max($size[0],$size[1]));
                $this->assertLessThan(200000,filesize($path));
            }
            $pixel=$this->media(['ffmpeg','-v','error','-i',$path,'-vf','scale=1:1','-pix_fmt','rgb24','-f','rawvideo','-threads','1','-']);
            $this->assertGreaterThan(180,ord($pixel[0]));
            $this->assertLessThan(60,ord($pixel[1]));
            unlink($path);
        }
        $this->assertSame($hash,hash_file('sha256',$source));
    }

    public function test_invalid_media_cleans_temporary_files(): void {
        Storage::fake('private');
        $disk=Storage::disk('private');
        $disk->put('bad.mp4','invalid');
        try {
            app(TelegramVideoCover::class)->prepare($disk->path('bad.mp4'));
            $this->fail('Invalid media accepted');
        } catch(PreparationFailed) {
            $this->assertSame([],$disk->files('publish-temp'));
        }
    }
}
