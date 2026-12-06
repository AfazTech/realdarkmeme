<?php
namespace App\Http\Controllers;
use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\ValidationException;
use App\Models\{Video,Render,ActivityLog};
use App\Jobs\ProcessVideo;
use App\Support\RenderSettings;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
class VideoController extends Controller
{
 public function index(Request $r){
    $filter=$r->query('status','unpublished');
    if(!in_array($filter,['all','unpublished','published','ready','queued','processing','downloading','failed','ignored'],true))$filter='unpublished';
    $q=Video::query()->with(['channel','currentRender.publications.sender'])
      ->withExists(['publications as has_publications','publications as published'=>fn($p)=>$p->where('status','sent')])->latest()->orderByDesc('id');
    if($filter==='unpublished'){
      $q->where('status','ready')->whereDoesntHave('publications',fn($p)=>$p->where('status','sent'));
    }elseif($filter==='published'){
      $q->whereHas('publications',fn($p)=>$p->where('status','sent'));
    }elseif($filter!=='all'){
      $q->where('status',$filter);
    }
    if($r->filled('channel_id'))$q->where('channel_id',(int)$r->query('channel_id'));
    $videos=$q->paginate(18)->withQueryString();
    return \App\Support\StudioPage::render('Videos','videos.index',['videos'=>$videos,'filter'=>$filter,'channel_id'=>$r->query('channel_id')],[
      'videos'=>\App\Support\StudioPage::page($videos,\App\Support\StudioPage::videoCard(...)),'filter'=>$filter,'channel_id'=>$r->query('channel_id')
    ]);
 }
 public function show(Video $video){
    $video->load(['channel','renders.publications.sender','currentRender.publications']);
    if(config('frontend.inertia')){
      $current=$video->currentRender;
      return \Inertia\Inertia::render('VideoDetail',[
        'video'=>['id'=>$video->id,'title'=>$video->title,'channel'=>$video->channel?->label,'message_id'=>$video->telegram_message_id,
          'date'=>$video->created_at?->toDateTimeString(),'status'=>$video->status,'can_ignore'=>$video->canIgnore(),'progress'=>$video->progress,
          'error'=>\App\Support\StudioPage::safeError($video->error),'ocr'=>$video->ocr_text,'caption_body'=>$video->caption_body??'','caption'=>$video->caption,
          'preview'=>$current?->status==='ready'?route('videos.file',[$video,'output','version'=>$current->version],false):($video->source_path?route('videos.file',[$video,'source'],false):null),
          'poster'=>$current?->status==='ready'&&$current->poster_path?route('videos.file',[$video,'poster','version'=>$current->version],false):null,
          'current'=>$current?['id'=>$current->id,'version'=>$current->version,'status'=>$current->status,'caption'=>$current->caption,'publications'=>$current->publications->map(\App\Support\StudioPage::publication(...))]:null,
          'renders'=>$video->renders->map(fn($r)=>['version'=>$r->version,'status'=>$r->status,'date'=>$r->created_at?->toDateTimeString()])],
        'schema'=>RenderSettings::schema(),'initial'=>array_replace(RenderSettings::current(),$video->overrides??[])
      ]);
    }
    return view('videos.show',['video'=>$video,'schema'=>RenderSettings::schema(),'global'=>RenderSettings::current(),'initial'=>array_replace(RenderSettings::current(),$video->overrides??[])]);
 }
 /**
  * Editing a caption does not change the video overlay or start a render.
  * Approved versions are immutable: sender deliveries must retain their snapshot.
  */
 public function ignore(Request $request,Video $video,\App\Actions\VideoActions $actions){
    $v=$request->validate(['render_id'=>'required|integer|min:0']);
    $actions->ignore($video,auth()->id(),(int)$v['render_id']);
    return back()->with('ok','Video ignored. You can restore it from the Ignored filter.');
 }
 public function restore(Request $request,Video $video,\App\Actions\VideoActions $actions){
    $v=$request->validate(['render_id'=>'required|integer|min:0']);
    $actions->restore($video,auth()->id(),(int)$v['render_id']);
    return back()->with('ok','Video restored to its previous status.');
 }
 public function caption(Request $request,Video $video,\App\Actions\VideoActions $actions){
    $actions->caption($video,$request->all(),auth()->id());
    return back()->with('ok','Caption saved. The video was not re-rendered.');
 }
 public function remake(Request $request,Video $video,\App\Actions\VideoActions $actions){
    $actions->remake($video,$request->all(),auth()->id());
    return back()->with('ok','New version queued. The final caption includes the new title and your saved caption text. Publication requires approval.');
 }
 public function retry(Video $video,\App\Actions\VideoActions $actions){
    $actions->retry($video,auth()->id());
    return back()->with('ok','Rendering queued again.');
 }
 private function resolve(Video $video,string $kind,Request $r): array
 {
    $disk=Storage::disk('private');
    if($kind==='source')$path=$video->source_path;
    else {
        $render=$r->filled('version')?$video->renders()->where('version',(int)$r->query('version'))->first():$video->currentRender;
        abort_unless($render&&$render->status==='ready',404);
        $path=$kind==='poster'?$render->poster_path:$render->output_path;
    }
    abort_unless($path && $disk->exists($path),404);
    return [$disk->path($path),$kind==='poster'?'image/jpeg':($kind==='source'?(mime_content_type($disk->path($path))?:'application/octet-stream'):'video/mp4')];
 }
 public function file(Request $r,Video $video,string $kind){
    [$path,$type]=$this->resolve($video,$kind,$r);
    return response()->file($path,['Content-Type'=>$type,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
 }
 public function download(Request $r,Video $video){
    [$path]=$this->resolve($video,'output',$r);
    return response()->download($path,'realdarkmeme-'.$video->id.'-'.($r->query('version')?:'latest').'.mp4',['Cache-Control'=>'private, no-store']);
 }
}
