<?php
namespace Tests\Feature;

use App\Services\Senders\{TelegramUploadVideo,PreparationFailed};
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class TelegramUploadVideoTest extends TestCase
{
    private function media(array $args): string {
        $p=new Process($args);$p->setTimeout(45);$p->mustRun();return $p->getOutput();
    }
    public function test_complete_oversized_video_is_compressed_without_altering_original(): void {
        Storage::fake('private');
        $source=Storage::disk('private')->path('source.mp4');
        $this->media(['ffmpeg','-v','error','-y','-f','lavfi','-i','testsrc2=size=320x240:rate=25','-f','lavfi','-i','sine=frequency=440:sample_rate=44100','-t','2','-c:v','libx264','-threads','1','-crf','0','-pix_fmt','yuv420p','-c:a','aac',$source]);
        $hash=hash_file('sha256',$source);
        $limit=180000;
        $this->assertGreaterThan($limit,filesize($source));
        $out=app(TelegramUploadVideo::class)->prepare($source,$limit);
        $this->assertLessThanOrEqual($limit,filesize($out['path']));
        $this->assertSame(2,$out['duration']);
        $this->assertSame(320,$out['width']);
        $this->assertSame(240,$out['height']);
        $this->assertSame($hash,hash_file('sha256',$source));
        $this->media(['ffmpeg','-v','error','-i',$out['path'],'-f','null','-']);
        unlink($out['path']);
    }
    public function test_invalid_video_is_rejected_before_upload(): void {
        Storage::fake('private');
        $disk=Storage::disk('private');
        $disk->put('bad.mp4','invalid');
        try {
            app(TelegramUploadVideo::class)->prepare($disk->path('bad.mp4'));
            $this->fail('Invalid media accepted');
        } catch(PreparationFailed) {
            $this->assertSame([],$disk->files('publish-temp'));
        }
    }
}
