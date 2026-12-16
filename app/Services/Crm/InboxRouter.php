<?php

namespace App\Services\Crm;

use App\Models\CrmActivity;
use App\Models\CrmConversation;
use Illuminate\Support\Facades\DB;

final class InboxRouter
{
    public function assign(CrmConversation $conversation): CrmConversation
    {
        return DB::transaction(function () use ($conversation) {
            $conversation = CrmConversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            if ($conversation->assigned_user_id || $conversation->status === 'closed') {
                return $conversation;
            }
            $agent = app(AvailableStaff::class)->messagingQuery()->orderBy('id')->lockForUpdate()->get()
                ->sortBy(fn ($user) => CrmConversation::where('assigned_user_id', $user->id)->whereIn('status', ['open', 'pending'])->count())->first();
            if ($agent) {
                $conversation->update(['assigned_user_id' => $agent->id]);
                CrmActivity::create(['assigned_user_id' => $agent->id, 'customer_id' => $conversation->customer_id, 'type' => 'email', 'subject' => 'Customer email assigned', 'occurred_at' => now(), 'metadata' => ['conversation_id' => $conversation->id]]);
            }
            return $conversation;
        });
    }
}
