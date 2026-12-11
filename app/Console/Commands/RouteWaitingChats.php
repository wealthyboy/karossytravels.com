<?php

namespace App\Console\Commands;

use App\Services\Crm\ChatRouter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

final class RouteWaitingChats extends Command
{
    protected $signature = 'crm:route-chats';

    protected $description = 'Assign waiting customer chats to available staff';

    public function handle(ChatRouter $router): int
    {
        if (! Schema::hasTable('crm_chat_rooms')) {
            return self::SUCCESS;
        }

        $router->routeWaiting();

        \App\Models\CrmConversation::where('provider', 'zoho_mail')->whereIn('status', ['open', 'pending'])->whereNull('assigned_user_id')->each(fn ($conversation) => app(\App\Services\Crm\InboxRouter::class)->assign($conversation));

        return self::SUCCESS;
    }
}
