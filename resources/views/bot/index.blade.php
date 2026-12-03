@extends('layouts.app')
@section('title','Management Bot')
@section('content')
<h1>Management Bot</h1>
<section class="surface">
<form method="post" action="/bot/config">@csrf
<label>Bot token <input class="field" name="token" type="password" autocomplete="new-password" placeholder="{{ $bot['configured']?'Saved — leave blank to keep':'BotFather token' }}"></label>
<input type="hidden" name="enabled" value="0"><label><input type="checkbox" name="enabled" value="1" @checked($bot['enabled'])> Enabled</label>
<button class="btn btn-dark">Save bot</button></form>
<p>{{ $bot['username']??'Not configured' }} · {{ $service }}</p>
</section>
<section class="surface"><h3>My Telegram administrator</h3>
@if($admin)<p>Linked Telegram ID: {{ $admin->telegram_user_id }}</p>
<form method="post" action="/bot/unlink">@csrf<button class="btn btn-outline">Unlink</button></form>
@else<p>Not linked</p>@endif
<form method="post" action="/bot/link">@csrf<button class="btn btn-dark" @disabled(!$bot['enabled'])>Generate link</button></form>
@if($pairLink)<p>One-time link expires in five minutes. Do not share it.</p><a class="btn btn-dark" href="{{ $pairLink }}" rel="noreferrer" target="_blank">Open Telegram and Start</a>@endif
</section>
@endsection
