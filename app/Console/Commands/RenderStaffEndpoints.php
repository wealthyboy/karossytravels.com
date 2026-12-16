<?php

namespace App\Console\Commands;

use App\Models\CallCenterExtension;
use Illuminate\Console\Command;

final class RenderStaffEndpoints extends Command
{
    protected $signature = 'telephony:staff-endpoints';
    protected $description = 'Render private PJSIP staff endpoint configuration; redirect to a protected file';
    public function handle(): int
    {
        $output = '; Private file generated from CRM staff extensions'."\n";
        foreach (CallCenterExtension::with('user')->whereNotNull('sip_password')->get() as $extension) {
            $id = $extension->extension;
            if (! preg_match('/^[0-9]{4,6}$/D', $id) || $extension->user?->status !== 'active' || ! $extension->user?->isAdmin()) continue;
            $password = $extension->sip_password;
            if (! preg_match('/^[a-f0-9]{48}$/D', $password)) continue;
            $output .= "\n[{$id}]\ntype=endpoint\ntransport=transport-karossy-wss\ncontext=karossy-from-agent\ndisallow=all\nallow=opus,ulaw,alaw\naors={$id}\nauth=staff-{$id}-auth\nwebrtc=yes\ndevice_state_busy_at=1\ndirect_media=no\nforce_rport=yes\nrtp_symmetric=yes\nrewrite_contact=yes\nmedia_address=139.59.168.63\nbind_rtp_to_media_address=yes\n\n[{$id}]\ntype=aor\nmax_contacts=1\nremove_existing=yes\nqualify_frequency=30\n\n[staff-{$id}-auth]\ntype=auth\nauth_type=userpass\nusername={$id}\npassword={$password}\n";
        }
        $this->output->write($output);
        return self::SUCCESS;
    }
}
