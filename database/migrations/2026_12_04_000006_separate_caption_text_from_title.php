<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use App\Support\RenderSettings;

return new class extends Migration {
    public function up(): void {
        DB::transaction(function(){
            DB::table('videos')->orderBy('id')->chunkById(100,function($videos){
                foreach($videos as $video){
                    // Old automatic caption bodies repeated the title or the OCR text.
                    // Preserve all other text, and never modify an approved render snapshot.
                    $body=trim((string)$video->caption_body);
                    if($body===trim((string)$video->title)||$body===trim((string)$video->ocr_text))$body='';
                    $changes=['caption_body'=>$body];
                    $render=$video->current_render_id?DB::table('renders')->where('id',$video->current_render_id)->first():null;
                    $approved=$render&&DB::table('publications')->where('render_id',$render->id)->exists();
                    if(!$approved&&in_array($video->status,['ready','failed'],true)){
                        $caption=RenderSettings::caption((string)($video->title??$render?->title??''),$body);
                        $changes['caption']=$caption;
                        if($render&&$render->status==='ready')DB::table('renders')->where('id',$render->id)->update(['caption'=>$caption]);
                    }
                    DB::table('videos')->where('id',$video->id)->update($changes);
                }
            });
        });
    }
    public function down(): void {
        // Original automatic and administrator captions cannot be distinguished on rollback.
    }
};
