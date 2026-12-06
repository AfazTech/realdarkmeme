<article class="video-card">
 <a href="{{ route('videos.show',$video) }}" class="video-cover">
  @if($video->currentRender && $video->currentRender->poster_path)
   <img loading="lazy" src="{{ route('videos.file',[$video,'poster']) }}" alt="Video cover {{ $video->id }}">
  @elseif($video->first_frame_path)
   <span class="cover-empty"><svg class="ico"><use href="#i-play"/></svg></span>
  @else
   <span class="cover-empty"><span>RDM</span></span>
  @endif
  <span class="vid-no">#{{ str_pad($video->id,4,'0',STR_PAD_LEFT) }}</span>
 </a>
 <div class="video-card-body"><div class="video-card-head"><div class="library-status">@include('components.status',['status'=>$video->status])@if($video->published)@include('components.status',['status'=>'sent'])@endif</div><span class="mono dim">{{ $video->created_at?->format('m/d') }}</span></div>
 <a href="{{ route('videos.show',$video) }}" class="video-title">{{ $video->title ?: ($video->ocr_text ? mb_strimwidth($video->ocr_text,0,68,'…') : 'Untitled video') }}</a>
 <div class="video-meta"><span>{{ $video->channel?->label }}</span><span>{{ $video->currentRender ? 'V'.$video->currentRender->version : '—' }}</span></div>
 @if($video->canIgnore() || $video->status==='ignored')
 <form method="post" action="{{ route($video->status==='ignored'?'videos.restore':'videos.ignore',$video) }}">@csrf<input type="hidden" name="render_id" value="{{ $video->current_render_id??0 }}"><button class="btn btn-subtle wide" type="submit">{{ $video->status==='ignored'?'Restore':'Ignore' }}</button></form>
 @endif
 </div>
</article>
