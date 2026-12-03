<?php
namespace App\Http\Middleware;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Inertia\Inertia;
use Closure;
class HandleInertiaRequests extends Middleware
{
    protected $rootView='inertia';
    public function handle(Request $request, Closure $next) {
        if(config('frontend.inertia')) Inertia::encryptHistory();
        $response=parent::handle($request,$next);
        // A redirect to a page still rendered by Blade must become a full visit.
        if(config('frontend.inertia') && $request->isMethod('GET') && $request->header('X-Inertia')
            && $response->isSuccessful() && str_contains((string)$response->headers->get('Content-Type'),'text/html')) {
            return Inertia::location($request->fullUrl());
        }
        return $response;
    }
    public function share(Request $request): array {
        return array_merge(parent::share($request),[
            'auth'=>fn()=>['username'=>$request->user()?->username],
            'flash'=>Inertia::always(fn()=>[
                'ok'=>$request->session()->get('ok'),
                'notice_id'=>$request->session()->has('ok')||$request->session()->has('errors')
                    ? (string) \Illuminate\Support\Str::uuid() : null,
            ]),
        ]);
    }
}
