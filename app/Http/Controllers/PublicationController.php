<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\PublishVideo;
use App\Models\{ActivityLog,Publication,Sender,Video};
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PublicationController extends Controller
{
    public function approve(Video $video,\App\Actions\VideoActions $actions)
    {
        $count=$actions->approve($video,auth()->id());
        return back()->with('ok','Approved for '.$count.' enabled sender(s).');
    }

    public function retry(Request $request,Publication $publication)
    {
        $request->validate(['confirm_uncertain'=>'sometimes|accepted']);
        DB::transaction(function() use ($request,$publication) {
            $p=Publication::query()->whereKey($publication->id)->lockForUpdate()->firstOrFail();
            if (!in_array($p->status,['failed','uncertain'],true))
                throw ValidationException::withMessages(['publish'=>'This publication cannot be retried.']);
            if (!$p->sender || !$p->sender->enabled)
                throw ValidationException::withMessages(['publish'=>'Enable this Sender before retrying.']);
            if ($p->status==='uncertain'&&!$request->boolean('confirm_uncertain'))
                throw ValidationException::withMessages(['publish'=>'Confirm the duplicate-post risk after checking the destination.']);
            $p->update(['status'=>'queued','error'=>null]);
            PublishVideo::dispatch($p->id)->onQueue('publish')->afterCommit();
        });
        return back()->with('ok','Publication queued for retry.');
    }
}
