<?php

namespace App\Services\Zoho;

use App\Models\CrmConversation;
use App\Models\CrmMessage;
use App\Models\Customer;
use App\Services\Crm\InboxRouter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BookingMailImporter
{
    public function __construct(private ZohoClient $client, private InboxRouter $router) {}

    public function content(string $accountId, string $folderId, string $messageId, ?string $refreshToken = null): string
    {
        $account = rawurlencode($accountId);
        $folder = rawurlencode($folderId);
        $message = rawurlencode($messageId);
        $response = $this->client->request('mail', 'GET', "/api/accounts/$account/folders/$folder/messages/$message/content", refreshToken: $refreshToken);
        $html = data_get($response, 'data.content');
        if (! is_string($html)) {
            throw new RuntimeException('Zoho Mail did not return the message body.');
        }

        return $html;
    }

    public function sync(array $account, ?string $refreshToken = null): int
    {
        foreach (['account_id', 'folder_id', 'address'] as $key) {
            if (empty($account[$key])) {
                throw new RuntimeException('Configure the Zoho mailbox account, folder and address.');
            }
        }
        $count = 0;
        $accountId = rawurlencode($account['account_id']);
        for ($page = 0; $page < 100; $page++) {
            $rows = $this->client->request('mail', 'GET', "/api/accounts/$accountId/messages/view", [
                'folderId' => $account['folder_id'],
                'start' => 1 + $page * 100,
                'limit' => 100,
                'status' => 'all',
                'includeto' => 'true',
            ], $refreshToken)['data'] ?? [];
            $prefix = 'zoho:'.$account['account_id'].':';
            $existing = CrmMessage::whereIn('provider_message_id', array_map(
                fn ($row) => $prefix.($row['messageId'] ?? ''),
                $rows,
            ))->pluck('provider_message_id')->flip();
            foreach ($rows as $row) {
                $id = (string) ($row['messageId'] ?? '');
                $providerId = $prefix.$id;
                if (! ctype_digit($id) || $existing->has($providerId)) {
                    continue;
                }
                $html = $this->content((string) $account['account_id'], (string) $account['folder_id'], $id, $refreshToken);
                $conversation = DB::transaction(function () use ($row, $account, $providerId, $html, $prefix) {
                    $from = trim(html_entity_decode((string) ($row['fromAddress'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    if (preg_match('/<([^>]+)>/', $from, $match)) {
                        $from = $match[1];
                    }
                    $customer = Customer::where('email', $from)->first();
                    $thread = $prefix.(! empty($row['threadId']) ? $row['threadId'] : $row['messageId']);
                    $conversation = CrmConversation::firstOrCreate(['provider_conversation_id' => $thread], ['channel' => 'email', 'provider' => 'zoho_mail', 'subject' => mb_substr($row['subject'] ?? '(No subject)', 0, 255), 'customer_id' => $customer?->id, 'status' => 'open', 'metadata' => ['mailbox' => $account['address']]]);
                    $conversation = CrmConversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
                    if (CrmMessage::where('provider_message_id', $providerId)->exists()) {
                        return null;
                    }
                    $timestamp = $row['receivedTime'] ?? $row['sentDateInGMT'] ?? null;
                    $at = is_numeric($timestamp) ? Carbon::createFromTimestampMs($timestamp) : now();
                    $conversation->messages()->create([
                        'channel' => 'email',
                        'direction' => 'inbound',
                        'status' => 'received',
                        'provider' => 'zoho_mail',
                        'provider_message_id' => $providerId,
                        'customer_id' => $customer?->id,
                        'from_address' => mb_substr($from, 0, 255),
                        'to_address' => $account['address'],
                        'subject' => mb_substr($row['subject'] ?? '(No subject)', 0, 255),
                        'body' => $this->plainText($html),
                        'sent_at' => $at,
                        'metadata' => ['zoho_message_id' => (string) $row['messageId'], 'mailbox' => $account['address'], 'body_html' => $html],
                    ]);
                    if (! $conversation->last_message_at || $at->greaterThanOrEqualTo($conversation->last_message_at)) {
                        $conversation->last_message_at = $at;
                        $conversation->status = 'open';
                        $conversation->closed_at = null;
                        $conversation->save();
                    }

                    return $conversation;
                }, 3);
                if ($conversation) {
                    $count++;
                    $this->router->assign($conversation);
                }
            }
            if (count($rows) < 100) {
                return $count;
            }
        }
        throw new RuntimeException('This Inbox has more messages than the sync can scan in one run. Recent imports were saved.');
    }

    private function plainText(string $html): string
    {
        $html = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', '', $html) ?? $html;
        $html = preg_replace('~<br\b[^>]*>|</(?:p|div|li|tr)>~i', "\n", $html) ?? $html;

        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
