<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmMailbox;
use App\Services\Zoho\ZohoClient;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

final class MailboxController extends Controller
{
    public function index(ZohoClient $zoho)
    {
        return view('crm.inbox.mailboxes', [
            'mailboxes' => CrmMailbox::orderBy('label')->get(),
            'oauthConfigured' => $zoho->oauthConfigured(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['address' => Str::lower($request->string('address')->trim()->toString())]);
        $data = $request->validate([
            'address' => ['required', 'email:rfc', 'max:255', Rule::unique('crm_mailboxes')],
            'label' => ['required', 'string', 'max:100'],
        ]);
        CrmMailbox::create($data);

        return to_route('crm.mailboxes.index')->with('success', 'Mailbox added. Connect it to Zoho to start syncing.');
    }

    public function update(Request $request, CrmMailbox $mailbox): RedirectResponse
    {
        $mailbox->update($request->validate([
            'label' => ['required', 'string', 'max:100'],
            'enabled' => ['required', 'boolean'],
        ]));

        return to_route('crm.mailboxes.index')->with('success', 'Mailbox settings saved.');
    }

    public function connect(Request $request, CrmMailbox $mailbox, ZohoClient $zoho): RedirectResponse
    {
        if (! $zoho->oauthConfigured()) {
            return $this->connectionError('Configure the server’s Zoho OAuth client first.');
        }
        $state = Str::random(64);
        $verifier = Str::random(64);
        $callback = route('crm.mailboxes.callback');
        try {
            $url = $zoho->authorizationUrl($callback, $state, $mailbox->address,
                rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
        } catch (RuntimeException $error) {
            return $this->connectionError($error->getMessage());
        }
        $request->session()->put('zoho_mail_oauth', [
            'state' => $state,
            'verifier' => $verifier,
            'mailbox_id' => $mailbox->id,
            'user_id' => $request->user()->id,
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->away($url);
    }

    public function callback(Request $request, ZohoClient $zoho): RedirectResponse
    {
        $flow = $request->session()->get('zoho_mail_oauth');
        if (! $flow || $flow['user_id'] !== $request->user()->id || $flow['expires'] < now()->timestamp
            || ! hash_equals($flow['state'], $request->string('state')->toString())) {
            return $this->connectionError('This Zoho connection request expired or is invalid. Start again from Mailboxes.');
        }
        $request->session()->forget('zoho_mail_oauth');
        $code = $request->query('code');
        if (! is_string($code) || $code === '' || strlen($code) > 1000) {
            return $this->connectionError('Zoho mailbox access was not granted.');
        }
        $mailbox = CrmMailbox::findOrFail($flow['mailbox_id']);

        try {
            $refresh = $zoho->exchangeCode($code, route('crm.mailboxes.callback'), $flow['verifier']);
            $accounts = $zoho->request('mail', 'GET', '/api/accounts', refreshToken: $refresh)['data'] ?? [];
            $account = collect($accounts)->first(fn ($account) => strcasecmp($account['primaryEmailAddress'] ?? $account['mailboxAddress'] ?? '', $mailbox->address) === 0);
            $accountId = (string) ($account['accountId'] ?? '');
            if (! ctype_digit($accountId)) {
                throw new RuntimeException('Sign in to Zoho as '.$mailbox->address.' to authorize its Inbox.');
            }
            $folders = $zoho->request('mail', 'GET', "/api/accounts/$accountId/folders", refreshToken: $refresh)['data'] ?? [];
            $inbox = collect($folders)->first(fn ($folder) => strcasecmp($folder['folderType'] ?? '', 'Inbox') === 0);
            $folderId = (string) ($inbox['folderId'] ?? '');
            if (! ctype_digit($folderId)) {
                throw new RuntimeException('Zoho did not return an Inbox for this mailbox.');
            }
            DB::transaction(function () use ($mailbox, $accountId, $folderId, $refresh): void {
                $locked = CrmMailbox::whereKey($mailbox->id)->lockForUpdate()->firstOrFail();
                if (($locked->account_id && $locked->account_id !== $accountId)
                    || CrmMailbox::where('account_id', $accountId)->whereKeyNot($locked->id)->exists()) {
                    throw new RuntimeException('This Zoho account is different from the one linked to this mailbox. Add a separate mailbox to preserve reply history.');
                }
                $locked->update(['account_id' => $accountId, 'folder_id' => $folderId, 'refresh_token' => $refresh, 'sync_error' => null]);
            });
        } catch (QueryException) {
            return $this->connectionError('Could not save this mailbox connection. Try again.');
        } catch (RuntimeException $error) {
            return $this->connectionError($error->getMessage());
        }

        return to_route('crm.mailboxes.index')->with('success', $mailbox->address.' is connected. Sync runs in the background.');
    }

    private function connectionError(string $message): RedirectResponse
    {
        return to_route('crm.mailboxes.index')->withErrors(['connection' => $message]);
    }
}
