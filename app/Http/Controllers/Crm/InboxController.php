<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmConversation;
use App\Models\CrmMailbox;
use App\Models\CrmMessage;
use App\Services\Zoho\BookingMailImporter;
use App\Services\Zoho\InboxReply;
use App\Support\EmailReplyMarkup;
use App\Support\InboundEmailMarkup;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use RuntimeException;

final class InboxController extends Controller
{
    public function notifications()
    {
        $messages = CrmMessage::query()
            ->where('provider', 'zoho_mail')->where('direction', 'inbound')
            ->where('created_at', '>=', now()->subMinutes(5))
            ->latest('created_at')->latest('id')->limit(50)
            ->get(['id', 'conversation_id', 'subject', 'to_address'])
            ->map(fn (CrmMessage $message) => [
                'id' => $message->id,
                'subject' => $message->subject ?: '(No subject)',
                'mailbox' => $message->to_address,
                'url' => route('crm.inbox.show', $message->conversation_id, absolute: false),
            ]);

        return response()->json(['messages' => $messages], headers: ['Cache-Control' => 'no-store']);
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'channel' => ['nullable', 'in:email,sms,whatsapp,website,in_app'],
            'status' => ['nullable', 'in:open,pending,closed'],
            'mailbox' => ['nullable', 'email:rfc', 'max:255'],
        ]);

        $conversations = CrmConversation::query()
            ->with(['customer', 'booking.order', 'assignee', 'messages' => fn (HasMany $messages) => $messages->reorder()->latest('sent_at')->latest()->limit(1)])
            ->when($filters['channel'] ?? null, fn (Builder $query, string $channel) => $query->where('channel', $channel))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['mailbox'] ?? null, fn (Builder $query, string $mailbox) => $query->where('metadata->mailbox', $mailbox))
            ->orderByDesc('last_message_at')
            ->paginate(20)
            ->withQueryString();

        return view('crm.inbox.index', [
            'conversations' => $conversations,
            'mailboxes' => CrmMailbox::orderBy('label')->pluck('address')
                ->merge(collect(config('zoho.mail.accounts', []))->pluck('address'))->filter()->unique(),
            'summary' => [
                'open' => CrmConversation::query()->where('status', 'open')->count(),
                'pending' => CrmConversation::query()->where('status', 'pending')->count(),
                'unassigned' => CrmConversation::query()->whereNull('assigned_user_id')->whereIn('status', ['open', 'pending'])->count(),
            ],
        ]);
    }

    public function show(Request $request, CrmConversation $conversation, InboxReply $reply): View
    {
        $conversation->load(['customer', 'booking.order', 'assignee']);
        $messages = $conversation->messages()->reorder()->with('sender:id,name')
            ->orderByRaw('COALESCE(sent_at, created_at) DESC')->latest('id')->paginate(30);
        $inbound = $messages->getCollection()->filter(fn (CrmMessage $message) =>
            $message->channel === 'email' && $message->direction === 'inbound');
        $purpose = $request->header('Sec-Purpose', $request->header('Purpose', ''));
        if ($request->isMethod('GET') && ! str_contains($purpose, 'prefetch')) {
            foreach ($inbound as $message) {
                $message->openActivities()->firstOrCreate(['actor_user_id' => $request->user()->id], [
                    'type' => 'email',
                    'subject' => 'Opened email',
                    'body' => $message->subject ?: ($conversation->subject ?: '(No subject)'),
                    'occurred_at' => now(),
                    'customer_id' => $message->customer_id ?? $conversation->customer_id,
                    'booking_id' => $message->booking_id ?? $conversation->booking_id,
                    'assigned_user_id' => $conversation->assigned_user_id,
                    'metadata' => ['conversation_id' => $conversation->id, 'mailbox' => $message->to_address],
                ]);
            }
        }
        $inbound->load('openActivities.actor:id,name');
        $source = $conversation->messages()->reorder()->where('direction', 'inbound')->latest('sent_at')->latest('created_at')->first();
        $draft = $request->old('body_html');
        $draftText = $request->old('body');

        return view('crm.inbox.show', [
            'conversation' => $conversation,
            'messages' => $messages,
            'replyTo' => $source && filter_var($source->from_address, FILTER_VALIDATE_EMAIL) ? $source : null,
            'mailbox' => $reply->connection($conversation)['address'] ?? null,
            'draftHtml' => is_string($draft) ? EmailReplyMarkup::clean($draft) : '',
            'draftText' => is_string($draftText) ? $draftText : '',
        ]);
    }

    public function emailPreview(Request $request, CrmConversation $conversation, BookingMailImporter $importer, InboxReply $reply): Response
    {
        $message = $conversation->messages()->whereKey($request->route('message'))
            ->where('channel', 'email')->where('direction', 'inbound')->where('provider', 'zoho_mail')->firstOrFail();
        $html = $message->metadata['body_html'] ?? null;
        if (! is_string($html)) {
            $mailbox = $reply->connection($conversation);
            $id = (string) ($message->metadata['zoho_message_id'] ?? '');
            if (! empty($mailbox['folder_id']) && ctype_digit($id) && $message->provider_message_id === 'zoho:'.$mailbox['account_id'].':'.$id) {
                try {
                    $html = $importer->content((string) $mailbox['account_id'], (string) $mailbox['folder_id'], $id,
                        $mailbox['refresh_token'] ?? null);
                } catch (RuntimeException) {
                    // Previously imported plain text stays readable when Zoho is unavailable.
                    $html = null;
                }
                if (is_string($html)) {
                    $message->update(['metadata' => [...$message->metadata, 'body_html' => $html]]);
                }
            }
        }

        $showImages = $request->boolean('images');

        return response(InboundEmailMarkup::document(is_string($html) ? $html : '', (string) $message->body, $showImages), 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src ".($showImages ? 'https: data:' : 'data:')
                ."; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; sandbox allow-same-origin allow-popups allow-popups-to-escape-sandbox",
        ]);
    }

    public function reply(Request $request, CrmConversation $conversation, InboxReply $replies): RedirectResponse
    {
        $message = $replies->send($conversation, $request->user(), $request->validate([
            'body' => ['required_without:body_html', 'nullable', 'string', 'max:30000'],
            'body_html' => ['nullable', 'string', 'max:120000'],
            'reply_id' => ['required', 'uuid'],
            'message_id' => ['required', 'uuid'],
        ]));

        $redirect = to_route('crm.inbox.show', $conversation);

        return match ($message->status) {
            'sent' => $redirect->with('success', 'Reply sent from '.$message->from_address.'.'),
            'failed' => $redirect->withInput($request->only('body', 'body_html'))->withErrors(['body' => 'Zoho could not send this reply. Check the mailbox connection, then try again.']),
            'sending' => $redirect->withErrors(['body' => 'This reply was already submitted. Check Zoho Sent if its status does not update.']),
            default => $redirect->withErrors(['body' => 'Zoho could not confirm delivery. Check Zoho Sent before sending again.']),
        };
    }

    public function update(Request $request, CrmConversation $conversation): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:open,pending,closed']]);
        $conversation->update([
            'status' => $data['status'],
            'closed_at' => $data['status'] === 'closed' ? ($conversation->closed_at ?? now()) : null,
        ]);

        return to_route('crm.inbox.show', $conversation)->with('success', 'Conversation updated.');
    }
}
