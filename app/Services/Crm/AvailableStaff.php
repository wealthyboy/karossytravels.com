<?php

namespace App\Services\Crm;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class AvailableStaff
{
    public function messagingQuery(): Builder
    {
        return User::query()->where('account_type', 'admin')->where('status', 'active')
            ->whereHas('staffSessions', fn ($q) => $q->whereNull('ended_at')->where('last_seen_at', '>=', now()->subSeconds(90))->where('last_active_at', '>=', now()->subMinutes(5)))
            ->whereHas('roles', fn ($q) => $q->where('name', 'super-admin')->orWhere(fn ($q) => $q
                ->whereIn('name', ['customer-agent', 'operations'])
                ->whereHas('permissions', fn ($permissions) => $permissions->where('name', 'dashboard.view'))))
            ->where(fn ($q) => $q->whereDoesntHave('callExtension')->orWhereHas('callExtension', fn ($q) => $q->where('status', 'available')));
    }

    public function query(array $roles = ['customer-agent', 'operations']): Builder
    {
        return User::query()->where('account_type', 'admin')->where('status', 'active')
            ->whereHas('staffSessions', fn ($q) => $q->whereNull('ended_at')->where('last_seen_at', '>=', now()->subSeconds(90)))
            ->whereHas('roles', fn ($q) => $q->whereIn('name', $roles))
            ->whereHas('callExtension', fn ($q) => $q->where('status', 'available')->where('can_receive_calls', true));
    }
}
