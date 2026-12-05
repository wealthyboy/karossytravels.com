<?php

namespace App\Services\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class AvailableStaff
{
    public function query(): Builder
    {
        return User::query()->where('account_type', 'admin')->where('status', 'active')
            ->whereHas('staffSessions', fn ($q) => $q->whereNull('ended_at')->where('last_seen_at', '>=', now()->subSeconds(90)))
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['customer-agent', 'operations']))
            ->whereHas('callExtension', fn ($q) => $q->where('status', 'available')->where('can_receive_calls', true));
    }
}
