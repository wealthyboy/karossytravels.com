<?php

namespace App\Services\Crm;

use App\Models\CrmActivity;
use App\Models\CrmChatRoom;
use Illuminate\Support\Facades\DB;

final class ChatRouter
{
    public function assign(CrmChatRoom $room): CrmChatRoom
    {
        $this->routeWaiting();

        return $room->refresh();
    }

    public function routeWaiting(): void
    {
        DB::transaction(function (): void {
            $agents = app(AvailableStaff::class)->messagingQuery()
                ->select('id')->withExists(['roles as owner' => fn ($roles) => $roles->where('name', 'super-admin')])
                ->orderBy('id')->lockForUpdate()->get()->sortBy('owner')->pluck('id');
            $open = CrmChatRoom::query()->where('kind', 'customer')->where('status', 'open');
            (clone $open)->whereNotNull('guest_phone')->whereNotNull('assigned_user_id')
                ->whereDoesntHave('assignee.staffSessions', fn ($sessions) => $sessions
                    ->whereNull('ended_at')->where('last_seen_at', '>=', now()->subSeconds(90)))
                ->update(['assigned_user_id' => null]);

            if ($agents->isEmpty()) {
                return;
            }

            $busy = (clone $open)->whereIn('assigned_user_id', $agents)->lockForUpdate()->pluck('assigned_user_id');
            $free = $agents->diff($busy)->values();
            if ($free->isEmpty()) {
                return;
            }

            $waiting = $open->whereNull('assigned_user_id')
                ->orderBy('created_at')->orderBy('id')->limit($free->count())->lockForUpdate()->get();
            foreach ($waiting as $index => $room) {
                $agentId = $free[$index];
                $room->update(['assigned_user_id' => $agentId]);
                $room->members()->syncWithoutDetaching([$agentId]);
                CrmActivity::create([
                    'assigned_user_id' => $agentId,
                    'type' => 'note',
                    'subject' => 'Customer chat assigned',
                    'occurred_at' => now(),
                    'metadata' => ['room_id' => $room->id],
                ]);
            }
        }, 3);
    }
}
