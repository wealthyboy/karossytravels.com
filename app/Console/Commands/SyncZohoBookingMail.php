<?php

namespace App\Console\Commands;

use App\Services\Zoho\BookingMailImporter;
use Illuminate\Console\Command;

final class SyncZohoBookingMail extends Command
{
    protected $signature = 'crm:sync-zoho-mail';

    protected $description = 'Pull configured Zoho booking folders into the CRM inbox';

    public function handle(BookingMailImporter $importer): int
    {
        $accounts = config('zoho.mail.accounts', []);
        if (! $accounts) {
            $this->warn('No Zoho booking mailboxes configured.');

            return self::SUCCESS;
        }
        foreach ($accounts as $account) {
            $this->info($account['address'].': '.$importer->sync($account).' new messages');
        }

        return self::SUCCESS;
    }
}
