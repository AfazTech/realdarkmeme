@extends('layouts.app')
@section('title','Source Channels')
@section('content')
<div class="page-intro"><div><span class="eyebrow">TELEGRAM / SOURCES</span><h1>Source Channels <span class="soft-dot">.</span></h1><p>Only new videos from enabled channels enter the queue.</p></div><span class="small-counter">{{ $channels->count() }} channels</span></div>
@if($operation['busy']??false)
<div class="helper-note" data-channel-pending role="status"><b>Checking Telegram channel...</b><p>This page will refresh automatically when verification is complete.</p></div>
@elseif(isset($operation['message']))
<div class="{{ ($operation['ok']??false) ? 'helper-note' : 'inline-error' }}" role="status">{{ $operation['message'] }}</div>
@endif
<div class="two-col"><section class="surface"><div class="box-heading"><div><span class="eyebrow">ACTIVE SOURCES</span><h3>Configured sources</h3></div></div>
@forelse($channels as $channel)
<div class="channel-row" style="flex-wrap:wrap">
<div class="channel-icon">TG</div>
<form action="{{ route('channels.update',$channel) }}" method="post" class="channel-form">@csrf @method('PATCH')
<div class="channel-text"><input class="inline-edit" name="label" value="{{ $channel->label }}" maxlength="120" aria-label="Channel title"><small dir="ltr">{{ $channel->peer_id }} · {{ $channel->videos_count }} videos</small>
<span class="status {{ $channel->access_status==='accessible'?'success':($channel->access_status==='no_access'?'warn':'muted') }}"><i></i>{{ match($channel->access_status){'accessible'=>'Access verified','no_access'=>'No access','unknown'=>'Check inconclusive',default=>'Not checked'} }}</span>
@if($channel->access_checked_at)<small>Checked {{ $channel->access_checked_at->diffForHumans() }}</small>@endif
</div><label class="toggle-label"><input type="checkbox" value="1" name="enabled" aria-label="Channel enabled" @checked($channel->enabled)><span></span></label><button class="btn btn-xs btn-subtle" type="submit">Save</button></form>
<form method="post" action="{{ route('channels.check',$channel) }}">@csrf<button class="btn btn-xs btn-outline" type="submit" @disabled($operation['busy']??false)>Check access</button></form>
<button class="btn btn-xs btn-outline source-remove" type="button" data-open-source-remove="source-remove-{{ $channel->id }}" @disabled($operation['busy']??false)>Remove</button>
<dialog class="studio-confirm-dialog" id="source-remove-{{ $channel->id }}" aria-labelledby="source-remove-title-{{ $channel->id }}"><h2 id="source-remove-title-{{ $channel->id }}">Remove source channel?</h2><div class="studio-confirm-content"><p><strong>{{ $channel->label }}</strong></p><p>New videos will no longer be collected. All existing videos and publication history will be preserved.</p></div><form method="post" action="{{ route('channels.destroy',$channel) }}">@csrf @method('DELETE')<div class="studio-confirm-actions"><button type="button" class="btn btn-subtle" data-close-source-remove autofocus>Cancel</button><button type="submit" class="btn btn-accent">Remove channel</button></div></form></dialog>
</div>
@empty<div class="empty-inline">No channels added yet.</div>@endforelse
</section><section class="surface"><span class="eyebrow">NEW SOURCE</span><h3>Add a source channel</h3><p class="subparagraph">Use a public username or the numeric peer ID for private channels. Usernames are resolved by the connected account.</p>
<form method="post" action="{{ route('channels.store') }}">@csrf
<label class="field-label">Display name</label><input class="field" name="label" value="{{ old('label') }}" required maxlength="120" placeholder="e.g. Daily Memes">
<label class="field-label">Channel username or peer ID</label><input class="field" name="peer_id" value="{{ old('peer_id') }}" dir="ltr" required maxlength="80" placeholder="@channel or -1001234567890">
<button class="btn btn-dark wide" type="submit" @disabled($operation['busy']??false)>Add channel <svg class="ico"><use href="#i-arrow"/></svg></button></form>
<div class="helper-note"><b>Channel access</b><p>The account must be a member with read access to receive new channel posts. Use Check access to verify a configured source. The studio never joins channels automatically.</p></div>
</section></div>
@endsection
