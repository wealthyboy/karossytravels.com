<?php

namespace App\Services\Zoho;

use App\Models\CrmConversation;
use App\Models\CrmMailbox;
use App\Models\CrmMessage;
use App\Models\User;
use App\Support\EmailReplyMarkup;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class InboxReply
{
    public function __construct(private ZohoClient $zoho) {}

    public function connection(CrmConversation $conversation): ?array
    {
        if ($conversation->channel !== 'email' || $conversation->provider !== 'zoho_mail' || ! $this->zoho->oauthConfigured()) {
            return null;
        }
        $address = $conversation->metadata['mailbox'] ?? '';
        $configured = CrmMailbox::where('address', strtolower($address))->first();
        if ($configured) {
            return $configured->enabled && $configured->connected() && $this->belongsToAccount($conversation, $configured->account_id)
                ? $configured->only(['address', 'account_id', 'folder_id', 'refresh_token']) : null;
        }
        if (! $this->zoho->configured('mail')) {
            return null;
        }

        return collect(config('zoho.mail.accounts', []))->first(fn (array $mailbox) =>
            strcasecmp($mailbox['address'] ?? '', $address) === 0 && $this->belongsToAccount($conversation, (string) ($mailbox['account_id'] ?? '')));
    }

    public function send(CrmConversation $conversation, User $staff, array $data): CrmMessage
    {
        $mailbox = $this->connection($conversation);
        if (! $mailbox) {
            throw ValidationException::withMessages(['body' => 'Connect and enable this conversation’s mailbox before replying.']);
        }
        $source = $conversation->messages()->whereKey($data['message_id'])->where('direction', 'inbound')->where('provider', 'zoho_mail')->firstOrFail();
        $sourceId = (string) ($source->metadata['zoho_message_id'] ?? '');
        $accountId = (string) $mailbox['account_id'];
        if (! ctype_digit($sourceId) || $source->provider_message_id !== "zoho:$accountId:$sourceId"
            || ! filter_var($source->from_address, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['body' => 'This email is missing a valid Zoho message ID or sender address.']);
        }
        $html = isset($data['body_html']) ? EmailReplyMarkup::clean($data['body_html']) : null;
        $body = $html !== null ? EmailReplyMarkup::text($html) : trim($data['body'] ?? '');
        if ($body === '' || mb_strlen($body) > 30000) {
            throw ValidationException::withMessages(['body' => 'Write a reply of up to 30,000 characters.']);
        }
        $message = CrmMessage::firstOrCreate(['id' => $data['reply_id']], [
            'conversation_id' => $conversation->id,
            'customer_id' => $conversation->customer_id,
            'booking_id' => $conversation->booking_id,
            'sender_user_id' => $staff->id,
            'channel' => 'email',
            'direction' => 'outbound',
            'status' => 'sending',
            'provider' => 'zoho_mail',
            'from_address' => $mailbox['address'],
            'to_address' => $source->from_address,
            'subject' => $source->subject ?? $conversation->subject,
            'body' => $body,
            'metadata' => ['mailbox' => $mailbox['address'], 'in_reply_to' => $source->id, 'body_html' => $html],
        ]);
        abort_unless($message->conversation_id === $conversation->id && $message->sender_user_id === $staff->id
            && $message->direction === 'outbound' && ($message->metadata['in_reply_to'] ?? null) === $source->id, 409);
        if (! $message->wasRecentlyCreated) {
            return $message;
        }

        try {
            $this->zoho->request('mail', 'POST', "/api/accounts/$accountId/messages/$sourceId", [
                'action' => 'reply',
                'fromAddress' => $message->from_address,
                'toAddress' => $message->to_address,
                'content' => $html ?? $message->body,
                'mailFormat' => $html !== null ? 'html' : 'plaintext',
            ], $mailbox['refresh_token'] ?? null);
        } catch (ZohoRequestException $error) {
            $message->update(['status' => $error->deliveryUnknown ? 'delivery_unknown' : 'failed']);

            return $message;
        } catch (RuntimeException) {
            $message->update(['status' => 'failed']);

            return $message;
        }

        DB::transaction(function () use ($message, $conversation): void {
            $sentAt = now();
            $message->update(['status' => 'sent', 'sent_at' => $sentAt]);
            CrmConversation::whereKey($conversation->id)
                ->where(fn ($query) => $query->whereNull('last_message_at')->orWhere('last_message_at', '<', $sentAt))
                ->update(['last_message_at' => $sentAt]);
        }, 3);

        return $message;
    }

    private function belongsToAccount(CrmConversation $conversation, string $accountId): bool
    {
        return ctype_digit($accountId) && str_starts_with((string) $conversation->provider_conversation_id, "zoho:$accountId:");
    }
}
