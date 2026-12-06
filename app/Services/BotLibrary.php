<?php
namespace App\Services;

use App\Models\{Video,Channel};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BotLibrary
{
    public const FILTERS=['all','ready','published','publishing','partial','publish_failed','processing','failed','ignored'];
    public function preferences(object $admin): array {
        return array_replace(['filter'=>'all','channel'=>0,'sort'=>'new','search'=>''],json_decode($admin->library_preferences??'null',true)??[]);
    }
    public function change(object $admin,array $input): array {
        $p=!empty($input['reset'])?['filter'=>'all','channel'=>0,'sort'=>'new','search'=>'']:$this->preferences($admin);
        if(isset($input['filter'])){
            if(!in_array($input['filter'],self::FILTERS,true))$this->invalid();
            $p['filter']=$input['filter'];
        }
        if(isset($input['channel'])){
            $id=filter_var($input['channel'],FILTER_VALIDATE_INT);
            if($id===false||$id<0||($id&&!Channel::find($id)))$this->invalid();
            $p['channel']=$id;
        }
        if(isset($input['sort'])){
            if(!in_array($input['sort'],['new','old'],true))$this->invalid();
            $p['sort']=$input['sort'];
        }
        if(isset($input['search'])){
            if(!is_string($input['search'])||mb_strlen($input['search'])>100)$this->invalid();
            $p['search']=trim($input['search']);
        }
        DB::table('bot_admins')->where('id',$admin->id)->update(['library_preferences'=>json_encode($p,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
        return $p;
    }
    public function query(array $p): Builder {
        $q=Video::query()->with(['channel','currentRender.publications.sender'])->withExists('publications as has_publications');
        if($p['channel'])$q->where('channel_id',$p['channel']);
        if($p['search']!==''){
            $term=$p['search'];
            $q->where(function($q)use($term){
                if(ctype_digit($term)&&strlen($term)<19)$q->orWhere('id',(int)$term);
                $q->orWhere('title','like','%'.$term.'%')->orWhere('caption','like','%'.$term.'%')->orWhere('ocr_text','like','%'.$term.'%');
            });
        }
        return $this->filter($q,$p['filter']);
    }
    private function filter(Builder $q,string $filter): Builder {
        $sent=fn($p)=>$p->where('status','sent');
        $pending=fn($p)=>$p->whereIn('status',['queued','sending']);
        $failed=fn($p)=>$p->whereIn('status',['failed','uncertain']);
        $notSent=fn($p)=>$p->where('status','!=','sent');
        $rel='currentRender.publications';
        return match($filter){
            'ready'=>$q->where('status','ready')->whereHas('currentRender',fn($r)=>$r->where('status','ready'))->whereDoesntHave($rel),
            'published'=>$q->where('status','ready')->whereHas($rel,$sent)->whereDoesntHave($rel,$notSent),
            'publishing'=>$q->where('status','ready')->whereHas($rel,$pending),
            'partial'=>$q->where('status','ready')->whereHas($rel,$sent)->whereHas($rel,$notSent),
            'publish_failed'=>$q->where('status','ready')->whereHas($rel,$failed),
            'processing'=>$q->whereIn('status',['queued','processing','downloading']),
            'failed'=>$q->where('status','failed'),
            'ignored'=>$q->where('status','ignored'),
            default=>$q
        };
    }
    public function counts(): array {
        $counts=[];
        foreach(self::FILTERS as $filter)$counts[$filter]=$this->filter(Video::query(),$filter)->count();
        return $counts;
    }
    public function channels(int $page): array {
        $items=Channel::query()->whereHas('videos')->orderBy('label')->orderBy('id')->paginate(8,['id','label'],'page',max(1,$page));
        return ['page'=>$items->currentPage(),'last'=>$items->lastPage(),'items'=>$items->items()];
    }
    private function invalid(): never {throw ValidationException::withMessages(['bot'=>'Invalid library filter.']);}
}
