<?php
namespace App\Http\Controllers\Crm;
use App\Http\Controllers\Controller;
use App\Models\{User, StaffSession, CrmActivity, CrmChatRoom};
use App\Services\Crm\ChatRouter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class TeamController extends Controller {
    public function index() {
        return view('crm.team.index', [
            'staff'=>User::where('account_type','admin')->with(['roles','callExtension','staffSessions'=>fn($q)=>$q->where('last_seen_at','>=',now()->timezone(config('crm.timezone'))->startOfDay()->utc())->latest('last_seen_at')])->withCount(['assignedCrmTasks'=>fn($q)=>$q->whereNotIn('status',['completed','cancelled'])])->get(),
            'activities'=>CrmActivity::with(['actor','assignee'])->latest('occurred_at')->paginate(30),
        ]);
    }
    public function heartbeat(Request $request) {
        abort_unless($request->user()->isAdmin() && $request->user()->status === 'active',403);
        $data=$request->validate(['active'=>['required','boolean']]);
        DB::transaction(function () use ($request,$data) {
            $hash=hash('sha256',$request->session()->getId());
            $session=StaffSession::where('session_hash',$hash)->lockForUpdate()->first();
            if (!$session) {
                $session=StaffSession::create(['session_hash'=>$hash,'user_id'=>$request->user()->id,'started_at'=>now(),'last_seen_at'=>now()]);
            }
            $gap=max(0,(int)$session->last_seen_at->diffInSeconds(now()));
            if ($session->last_seen_at->copy()->timezone(config('crm.timezone'))->toDateString() !== now()->timezone(config('crm.timezone'))->toDateString()) $session->connected_seconds=0;
            else $session->connected_seconds += $gap <= 90 ? $gap : 0;
            $session->last_seen_at=now(); $session->ended_at=null;
            if ($data['active']) $session->last_active_at=now();
            $session->save();
        });
        if ($data['active'] && CrmChatRoom::where('kind', 'customer')->where('status', 'open')->whereNull('assigned_user_id')->exists()) {
            app(ChatRouter::class)->routeWaiting();
        }
        $openChats = CrmChatRoom::where('assigned_user_id', $request->user()->id)
            ->where('kind', 'customer')->where('status', 'open')->count();

        return response()->noContent(204, ['X-CRM-Open-Chats' => (string) $openChats]);
    }
}
