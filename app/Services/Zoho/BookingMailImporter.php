<?php

namespace App\Services\Zoho;

use App\Models\CrmConversation;
use App\Models\CrmMessage;
use App\Models\Customer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BookingMailImporter
{
    public function __construct(private ZohoClient $client) {}

    public function sync(array $account): int
    {
        foreach (['account_id', 'folder_id', 'address'] as $key) {
            if (empty($account[$key])) {
                throw new RuntimeException('Configure the Zoho bookings mailbox account, folder and address.');
            }
        }
        $count = 0;
        $accountId = rawurlencode($account['account_id']);
        $folder = rawurlencode($account['folder_id']);
        for ($page = 0; $page < 100; $page++) {
            $rows = $this->client->request('mail', 'GET', "/api/accounts/$accountId/messages/view", ['folderId' => $account['folder_id'], 'start' => 1 + $page * 100, 'limit' => 100, 'status' => 'all', 'includeto' => 'true'])['data'] ?? [];
            foreach ($rows as $row) {
                $id = (string) ($row['messageId'] ?? '');
                if ($id === '') {
                    continue;
                }
                $providerId = 'zoho:'.$account['account_id'].':'.$id;
                if (CrmMessage::where('provider_message_id', $providerId)->exists()) {
                    continue;
                }
                $body = $this->client->request('mail', 'GET', "/api/accounts/$accountId/folders/$folder/messages/".rawurlencode($id).'/content');
                DB::transaction(function () use ($row, $account, $providerId, $body, &$count) {
                    if (CrmMessage::where('provider_message_id', $providerId)->exists()) {
                        return;
                    }
                    $from = trim((string) ($row['fromAddress'] ?? ''));
                    if (preg_match('/<([^>]+)>/', $from, $match)) {
                        $from = $match[1];
                    }
                    $customer = Customer::where('email', $from)->first();
                    $thread = 'zoho:'.$account['account_id'].':'.($row['threadId'] ?? $row['messageId']);
                    $conversation = CrmConversation::firstOrCreate(['provider_conversation_id' => $thread], ['channel' => 'email', 'provider' => 'zoho_mail', 'subject' => mb_substr($row['subject'] ?? '(No subject)', 0, 255), 'customer_id' => $customer?->id, 'status' => 'open', 'metadata' => ['mailbox' => $account['address']]]);
                    $conversation = app(\App\Services\Crm\InboxRouter::class)->assign($conversation);
                    $at = isset($row['receivedTime']) && is_numeric($row['receivedTime']) ? Carbon::createFromTimestampMs($row['receivedTime']) : now();
                    $conversation->messages()->create(['channel' => 'email', 'direction' => 'inbound', 'status' => 'received', 'provider' => 'zoho_mail', 'provider_message_id' => $providerId, 'customer_id' => $customer?->id, 'from_address' => mb_substr($from, 0, 255), 'to_address' => $account['address'], 'subject' => mb_substr($row['subject'] ?? '(No subject)', 0, 255), 'body' => html_entity_decode(strip_tags(data_get($body, 'data.content', ''))), 'sent_at' => $at, 'metadata' => ['zoho_message_id' => (string) $row['messageId'], 'mailbox' => $account['address']]]);
                    if (! $conversation->last_message_at || $at->greaterThan($conversation->last_message_at)) {
                        $conversation->last_message_at = $at;
                    }
                    $conversation->status = 'open';
                    $conversation->closed_at = null;
                    $conversation->save();
                    $count++;
                });
            }
            if (count($rows) < 100) {
                return $count;
            }
        }
        throw new RuntimeException('Mailbox exceeds the import page limit. Imported messages are saved; narrow the booking folder before retrying.');
    }
}
