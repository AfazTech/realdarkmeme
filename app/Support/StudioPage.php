<?php
namespace App\Support;

final class StudioPage
{
    public static function render(string $component,string $view,array $props=[],?array $reactProps=null)
    {
        return config('frontend.inertia') ? \Inertia\Inertia::render($component,$reactProps??$props) : view($view,$props);
    }

    public static function videoCard(\App\Models\Video $v): array
    {
        return ['id'=>$v->id,'title'=>$v->title ?: ($v->ocr_text ? mb_strimwidth($v->ocr_text,0,68,'…') : 'Untitled video'),
            'status'=>$v->status,'date'=>$v->created_at?->format('m/d'),'channel'=>$v->channel?->label,'version'=>$v->currentRender?->version,
            'published'=>(bool)$v->published,'can_ignore'=>$v->canIgnore(),'render_id'=>(int)($v->current_render_id??0),
            'poster'=>$v->currentRender?->poster_path ? route('videos.file',[$v,'poster'],false) : null];
    }

    public static function page($p,callable $map): ?array
    {
        if(!$p)return null;
        return ['data'=>$p->getCollection()->map($map)->values(),'total'=>$p->total(),
            'prev_page_url'=>$p->previousPageUrl(),'next_page_url'=>$p->nextPageUrl(),
            'current_page'=>$p->currentPage(),'last_page'=>$p->lastPage()];
    }

    public static function publication(\App\Models\Publication $p): array
    {
        return ['id'=>$p->id,'video_id'=>$p->video_id,'version'=>$p->relationLoaded('render')?$p->render?->version:null,
            'sender'=>$p->sender?->name,'sender_enabled'=>$p->sender?->enabled??false,'destination'=>$p->destination,
            'status'=>$p->status,'attempts'=>$p->attempts,'message_id'=>$p->telegram_message_id,
            'error'=>self::safeError($p->display_error??$p->error),
            'date'=>($p->sent_at??$p->started_at??$p->created_at)?->toDateTimeString()];
    }

    public static function safeError(?string $message): string
    {
        $message=explode("\n",$message??'')[0];
        $message=preg_replace('/\b\d{5,20}:[A-Za-z0-9_-]{20,}\b/u','[REDACTED]',$message)??'';
        $message=preg_replace('/\b[A-Fa-f0-9]{32,64}\b/','[REDACTED]',$message)??'';
        $message=preg_replace('/\b(?:api[_ -]?hash|password|token|secret|authorization)\s*(?:=>|[:=])\s*(?:"[^"]*"|\x27[^\x27]*\x27|\S+)/iu','[REDACTED]',$message)??'';
        return mb_substr($message,0,350);
    }
}
