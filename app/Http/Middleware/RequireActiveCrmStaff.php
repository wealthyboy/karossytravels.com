<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

final class RequireActiveCrmStaff
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->account_type === 'admin' && $request->user()?->status === 'active', 403);

        return $next($request);
    }
}
