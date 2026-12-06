<?php

namespace App\Services\Crm;

use App\Models\CrmActivity;
use App\Models\CrmChatRoom;
use Illuminate\Support\Facades\DB;

final class ChatRouter
{
    public function assign(CrmChatRoom $room): CrmChatRoom
    {
        return DB::transaction(function () use ($room) {
            $room = CrmChatRoom::whereKey($room->id)->lockForUpdate()->firstOrFail();
            if ($room->assigned_user_id || $room->status === 'closed' || $room->kind !== 'customer') {
                return $room;
            }
            $agent = app(AvailableStaff::class)->messagingQuery()->orderBy('id')->lockForUpdate()->get()
                ->sortBy(fn ($user) => CrmChatRoom::where('assigned_user_id', $user->id)->where('kind', 'customer')->where('status', 'open')->count())->first();
            if ($agent) {
                $room->update(['assigned_user_id' => $agent->id]);
                $room->members()->syncWithoutDetaching([$agent->id]);
                CrmActivity::create(['assigned_user_id' => $agent->id, 'type' => 'note', 'subject' => 'Customer chat assigned', 'occurred_at' => now(), 'metadata' => ['room_id' => $room->id]]);
            }

            return $room;
        });
    }
}
