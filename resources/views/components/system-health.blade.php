<section class="surface health-panel">
<div class="box-heading"><div><span class="eyebrow">LIVE OPERATIONS</span><h3>System Health</h3></div><div class="health-actions"><span class="status {{ $health['ready']?'success':'warn' }}"><i></i>{{ $health['ready']?'Ready':'Needs attention' }}</span><a class="btn btn-xs btn-subtle" href="{{ route('dashboard') }}">Refresh</a></div></div>
<div class="health-grid">
<a class="health-item" href="{{ route('telegram.index') }}"><span>Telegram account</span><strong class="status {{ $health['connected']?'success':'warn' }}"><i></i>{{ $health['connected']?'Connected':($health['auth_busy']?'Checking':'Not connected') }}</strong><small>Last recorded authorization</small></a>
<a class="health-item" href="{{ route('channels.index') }}"><span>Source channels</span><strong class="status {{ $health['sources']>0&&$health['verified']===$health['sources']?'success':'warn' }}"><i></i>{{ $health['verified'] }} / {{ $health['sources'] }} verified</strong><small>Enabled sources, checked within 24h</small></a>
<div class="health-item"><span>Telegram listener</span><strong class="status {{ $health['listening']?'success':'warn' }}"><i></i>{{ $health['listening']?'Listening':($health['listener']==='active'?'Waiting for heartbeat':ucfirst($health['listener'])) }}</strong><small>{{ $health['heartbeat']?'Heartbeat '.\Illuminate\Support\Carbon::createFromTimestamp($health['heartbeat'])->diffForHumans():'No heartbeat received' }}</small></div>
@foreach($health['workers'] as $name=>$state)
<a class="health-item" href="{{ route('queues.index') }}"><span>{{ $name }} worker</span><strong class="status {{ $state==='active'?'success':'warn' }}"><i></i>{{ $state==='active'?'Running':ucfirst($state) }}</strong><small>Systemd service status</small></a>
@endforeach
<a class="health-item" href="{{ route('senders.index') }}"><span>Publishing destinations</span><strong class="status {{ $health['senders']>0?'success':'warn' }}"><i></i>{{ $health['senders'] }} configured</strong><small>Enabled senders with credentials</small></a>
<a class="health-item" href="{{ route('queues.index') }}"><span>Queue health</span><strong class="status {{ $health['failed']===0?'success':'warn' }}"><i></i>{{ $health['failed'] }} failed</strong><small>{{ $health['pending'] }} pending jobs</small></a>
</div>
<p class="subparagraph">Service status and listener heartbeat are live; Telegram authorization, channel access and sender configuration are last known checks. This is not a full end-to-end publishing test.</p>
</section>
