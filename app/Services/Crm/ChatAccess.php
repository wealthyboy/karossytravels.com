<?php

namespace App\Services\Crm;

use App\Models\CrmChatRoom;
use App\Models\User;

final class ChatAccess
{
    public function staff(User $user): bool
    {
        return $user->status === 'active' && $user->account_type === 'admin' && $user->hasPermission('dashboard.view');
    }

    public function canRead(User $user, CrmChatRoom $room): bool
    {
        if ($user->status !== 'active') {
            return false;
        }
        if ($room->kind === 'customer') {
            return $room->customer_user_id === $user->id || ($this->staff($user) &&
                ($room->assigned_user_id === $user->id || $user->hasPermission('team.manage')));
        }

        return $this->staff($user) && (! $room->is_private || $room->members()->whereKey($user->id)->exists());
    }
}
