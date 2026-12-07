<?php

namespace App\Console\Commands;

use App\Services\Crm\AvailableStaff;
use Illuminate\Console\Command;

final class RenderCallQueue extends Command
{
    protected $signature = 'telephony:queue-config';
    protected $description = 'Render the inbound queue from available CRM staff; contains no credentials';

    public function handle(AvailableStaff $staff): int
    {
        $lines = ['; Generated from CRM availability', '[karossy-staff]', 'strategy=rrmemory', 'timeout=20', 'retry=2',
            'wrapuptime=5', 'ringinuse=no', 'autofill=yes', 'joinempty=paused,invalid,unavailable', 'leavewhenempty=paused,invalid,unavailable',
            'musicclass=default', 'announce-position=no', 'announce-holdtime=no',
            'periodic-announce=custom/karossy-holding', 'periodic-announce-frequency=60'];
        foreach ($staff->query(['customer-agent', 'operations', 'super-admin'])->with('callExtension')->orderBy('id')->get() as $user) {
            $extension = $user->callExtension;
            $phone = $extension->settings ?? [];
            if (!($phone['phone_connected'] ?? false) || !isset($phone['phone_seen_at']) || \Carbon\Carbon::parse($phone['phone_seen_at'])->lt(now()->subSeconds(90))) continue;
            $hasCredentials = $extension->sip_password || ($user->isOwner() && (string) $extension->extension === (string) config('telephony.owner_username') && config('telephony.owner_password'));
            if ($hasCredentials && preg_match('/^[0-9]{4,6}$/D', $extension->extension)) {
                $lines[] = 'member => PJSIP/'.$extension->extension.',0,Agent '.$user->id.',PJSIP/'.$extension->extension;
            }
        }
        $this->output->write(implode("\n", $lines)."\n");
        return self::SUCCESS;
    }
}
