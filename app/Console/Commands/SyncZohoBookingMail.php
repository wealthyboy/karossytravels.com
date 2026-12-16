<?php

namespace App\Console\Commands;

use App\Models\CrmMailbox;
use App\Services\Zoho\BookingMailImporter;
use App\Services\Zoho\ZohoClient;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use RuntimeException;

final class SyncZohoBookingMail extends Command
{
    protected $signature = 'crm:sync-zoho-mail';

    protected $description = 'Pull connected Zoho mailboxes into the CRM inbox';

    public function handle(BookingMailImporter $importer, ZohoClient $zoho): int
    {
        $failed = false;
        $mailboxes = CrmMailbox::orderBy('id')->get();
        foreach ($mailboxes->filter(fn (CrmMailbox $mailbox) => $mailbox->enabled && $mailbox->connected()) as $mailbox) {
            try {
                $count = $importer->sync($mailbox->only('address', 'account_id', 'folder_id'), $mailbox->refresh_token);
                $mailbox->update(['last_synced_at' => now(), 'sync_error' => null]);
                $this->info($mailbox->address.': '.$count.' new messages');
            } catch (RuntimeException $error) {
                $message = $error instanceof QueryException ? 'Could not save imported messages.' : $error->getMessage();
                $mailbox->update(['sync_error' => mb_substr($message, 0, 255)]);
                $this->error($mailbox->address.': '.$message);
                $failed = true;
            }
        }
        if ($zoho->configured('mail')) {
            foreach (config('zoho.mail.accounts', []) as $account) {
                if ($mailboxes->contains(fn (CrmMailbox $mailbox) => $mailbox->address === strtolower($account['address'] ?? '')
                    || ($mailbox->account_id && $mailbox->account_id === (string) ($account['account_id'] ?? '')))) {
                    continue;
                }
                try {
                    $this->info($account['address'].': '.$importer->sync($account).' new messages');
                } catch (RuntimeException) {
                    $this->error('A server-configured Zoho mailbox could not sync.');
                    $failed = true;
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
