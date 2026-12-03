<?php
namespace App\Http\Controllers;
use Illuminate\Routing\Controller;
use App\Models\{Video,Channel,Publication,ActivityLog};
class DashboardController extends Controller
{
 public function index(){
   $data=[
      'health'=>app(\App\Services\StudioHealthStatus::class)->snapshot(),
      'total'=>Video::count(),'ready'=>Video::where('status','ready')->count(),
      'processing'=>Video::whereIn('status',['downloading','queued','processing'])->count(),
      'published'=>Publication::where('status','sent')->count(),
      'channels'=>Channel::where('enabled',true)->count(),
      'videos'=>Video::with(['channel','currentRender.publications.sender'])->latest()->limit(8)->get(),
      'activities'=>ActivityLog::latest()->limit(6)->get(),
   ];
   if(config('frontend.inertia')) {
       $data['videos']=$data['videos']->map(fn($v)=>[
           'id'=>$v->id,'title'=>$v->title ?: ($v->ocr_text ? mb_strimwidth($v->ocr_text,0,68,'…') : 'Untitled video'),
           'status'=>$v->status,'date'=>$v->created_at?->format('m/d'),'channel'=>$v->channel?->label,
           'version'=>$v->currentRender?->version,'poster'=>$v->currentRender?->poster_path ? route('videos.file',[$v,'poster'],false) : null,
       ]);
       $data['activities']=$data['activities']->map(fn($a)=>['id'=>$a->id,'event'=>$a->event,'detail'=>$a->detail,'date'=>$a->created_at?->format('m/d H:i')]);
       return \Inertia\Inertia::render('Dashboard',$data);
   }
   return view('dashboard',$data);
 }
}
