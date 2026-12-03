<!doctype html>
<html lang="en" dir="ltr">
<head>
 <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico').'?v=1' }}"><link rel="apple-touch-icon" href="{{ asset('assets/rdm-icon.png') }}"><link rel="stylesheet" href="{{ asset('assets/brand.css').'?v=1' }}">

 <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
 <meta name="theme-color" content="#161c22"><title>RealDarkMeme</title>
 <link rel="stylesheet" href="{{ asset('assets/studio.css').'?v=2.8' }}">
 <link rel="stylesheet" href="{{ asset('assets/theme.css').'?v=2.7' }}">
 <link rel="stylesheet" href="{{ asset('assets/queue-monitor.css').'?v=2.7' }}">
 <script>
 (function () {
   try {
     var preference=localStorage.getItem('rdm.theme')||'system';
     if (!['light','dark','system'].includes(preference)) preference='system';
     var dark=window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
     document.documentElement.setAttribute('data-theme',preference==='system'?(dark?'dark':'light'):preference);
     document.documentElement.style.colorScheme=preference==='dark'||(preference==='system'&&dark)?'dark':'light';
   } catch (_) {
     document.documentElement.setAttribute('data-theme','light');
   }
 })();
 </script>

 @viteReactRefresh
 @vite('resources/js/app.tsx')
 @inertiaHead
</head>
<body class="studio">
<svg class="sprite" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
 <symbol id="i-grid" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></symbol>
 <symbol id="i-play" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="m10 9 5 3-5 3z"/></symbol>
 <symbol id="i-telegram" viewBox="0 0 24 24"><path d="m21 3-3.7 18-5.7-4-3.1 2 .4-4.2L3 12z"/><path d="M8.5 14.8 21 3"/></symbol>
 <symbol id="i-settings" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M10 2h4l.5 2.3 2 .9 2.1-1.1 2.9 2.9-1.2 2.2.8 2.1L23 12v2l-2.3.5-.9 2 1.1 2.1-2.9 2.9-2.2-1.2-2.1.8L12 23h-2l-.5-2.3-2-.9-2.1 1.1-2.9-2.9-2.2 1.2-2.1-.8L1 12v-2l2.3-.5.9-2-1.1-2.1L6 2.5l2.2 1.2 2.1-.8z" transform="translate(0 -1) scale(.96)"/></symbol>
 <symbol id="i-layers" viewBox="0 0 24 24"><path d="m12 2 9 5-9 5-9-5zM3 12l9 5 9-5M3 17l9 5 9-5"/></symbol>
 <symbol id="i-arrow" viewBox="0 0 24 24"><path d="m4 12h16m-7-7 7 7-7 7"/></symbol>
 <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l4 2"/></symbol>
 <symbol id="i-upload" viewBox="0 0 24 24"><path d="M12 17V4m-5 5 5-5 5 5M4 16v4h16v-4"/></symbol>
 <symbol id="i-check" viewBox="0 0 24 24"><path d="m4 12 5 5L20 6"/></symbol>
 <symbol id="i-logout" viewBox="0 0 24 24"><path d="M11 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h6M15 7l5 5-5 5m-8-5h13"/></symbol>
 <symbol id="i-menu" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></symbol>
 <symbol id="i-spark" viewBox="0 0 24 24"><path d="m12 2 2.3 7.7L22 12l-7.7 2.3L12 22l-2.3-7.7L2 12l7.7-2.3z"/></symbol>
</svg>
 @inertia
</body></html>
