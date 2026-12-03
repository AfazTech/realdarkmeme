<?php
namespace Tests\Feature;

use App\Services\BotVideoPreview;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class BotVideoPreviewTest extends TestCase
{
    private function runMedia(array $args): string {
        $p=new Process($args);$p->setTimeout(20);$p->mustRun();return $p->getOutput();
    }
    public function test_preview_removes_attached_cover_and_preserves_playable_video(): void {
        Storage::fake('private');
        $disk=Storage::disk('private');
        $source=$disk->path('original.mp4');
        $cover=$disk->path('cover.png');
        $this->runMedia(['ffmpeg','-v','error','-y','-f','lavfi','-i','color=c=red:s=64x96','-frames:v','1','-threads','1',$cover]);
        $this->runMedia(['ffmpeg','-v','error','-y','-f','lavfi','-i','testsrc2=size=64x96:rate=25','-i',$cover,'-t','2',
            '-map','0:v','-map','1:v','-c:v:0','libx264','-threads','1','-pix_fmt','yuv420p','-c:v:1','png','-disposition:v:1','attached_pic',$source]);
        $originalHash=hash_file('sha256',$source);
        $service=app(BotVideoPreview::class);
        $result=$service->prepare('original.mp4');
        $this->assertSame(2,$result['duration']);
        $this->assertSame(64,$result['width']);
        $this->assertSame(96,$result['height']);
        $this->assertFalse($result['excerpt']);
        $this->assertNotSame($source,$result['path']);
        $streams=json_decode($this->runMedia(['ffprobe','-v','error','-show_streams','-of','json',$result['path']]),true)['streams'];
        $this->assertCount(1,$streams);
        $this->assertSame('h264',$streams[0]['codec_name']);
        $this->assertSame(0,$streams[0]['disposition']['attached_pic']);
        $this->assertSame($originalHash,hash_file('sha256',$source));
        $this->assertSame($result,$service->prepare('original.mp4'));
        $this->runMedia(['ffmpeg','-v','error','-i',$result['path'],'-f','null','-']);
    }
}
