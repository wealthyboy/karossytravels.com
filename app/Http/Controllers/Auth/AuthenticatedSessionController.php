<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class AuthenticatedSessionController extends Controller
{
    public function create(Request $request): View
    {
        if ($this->isCrmRequest($request)) {
            return view('crm.auth.login');
        }

        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email:rfc'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt(['email' => strtolower($credentials['email']), 'password' => $credentials['password']], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'The provided email or password is incorrect.']);
        }

        $request->session()->regenerate();
        $user = $request->user();
        if ($user?->status !== 'active') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw ValidationException::withMessages(['email' => 'This account is not active. Please contact Karossy support.']);
        }

        if ($user?->isAdmin()) {
            \App\Models\StaffSession::firstOrCreate(['session_hash'=>hash('sha256',$request->session()->getId())], ['user_id'=>$user->id,'started_at'=>now(),'last_seen_at'=>now(),'last_active_at'=>now()]);
            \App\Models\CrmActivity::create(['actor_user_id'=>$user->id,'type'=>'note','subject'=>'Staff signed in','occurred_at'=>now()]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'You are signed in.',
                'user' => ['name' => $user->name, 'email' => $user->email],
                'csrf_token' => csrf_token(),
            ]);
        }

        return $this->isCrmRequest($request)
            ? redirect()->route('crm.dashboard')
            : redirect()->intended(route('home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        if ($request->user()?->isAdmin()) {
            \App\Models\StaffSession::where('session_hash', hash('sha256', $request->session()->getId()))->where('user_id', $request->user()->id)->update(['ended_at'=>now()]);
            $request->user()->callExtension()->update(['status'=>'offline']);
            \App\Models\CrmActivity::create(['actor_user_id'=>$request->user()->id,'type'=>'note','subject'=>'Staff signed out','occurred_at'=>now()]);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    private function isCrmRequest(Request $request): bool
    {
        return filled(config('crm.domain')) && $request->getHost() === config('crm.domain');
    }
}
