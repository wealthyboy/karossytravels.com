<?php

namespace App\Console\Commands;

use App\Models\CallCenterCall;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class MonitorAsteriskEvents extends Command
{
    protected $signature = 'telephony:monitor {--once : Connect, verify the bridge, then exit}';

    protected $description = 'Listen for Asterisk events and synchronise them to the CRM call log.';

    public function handle(): int
    {
        do {
            $socket = $this->connect();

            if (! $socket) {
                if ($this->option('once')) {
                    return self::FAILURE;
                }

                sleep(5);
                continue;
            }

            $this->info('Asterisk event bridge connected.');

            while (! feof($socket)) {
                $event = $this->readEvent($socket);

                if ($event !== []) {
                    $this->synchronise($event);
                }

                if ($this->option('once')) {
                    fclose($socket);
                    return self::SUCCESS;
                }
            }

            fclose($socket);
        } while (! $this->option('once'));

        return self::SUCCESS;
    }

    private function connect()
    {
        $host = config('services.asterisk.host', env('ASTERISK_AMI_HOST', '127.0.0.1'));
        $port = (int) config('services.asterisk.port', env('ASTERISK_AMI_PORT', 5038));
        $username = config('services.asterisk.username', env('ASTERISK_AMI_USERNAME'));
        $password = config('services.asterisk.password', env('ASTERISK_AMI_PASSWORD'));
        $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $error, 5);

        if (! $socket) {
            $this->error("Cannot connect to Asterisk: {$error}");
            return null;
        }

        stream_set_timeout($socket, 5);
        fwrite($socket, "Action: Login\r\nUsername: {$username}\r\nSecret: {$password}\r\nEvents: on\r\n\r\n");
        $reply = $this->readEvent($socket);

        if (($reply['Response'] ?? null) !== 'Success') {
            $this->error('Asterisk manager login was rejected.');
            fclose($socket);
            return null;
        }

        return $socket;
    }

    private function readEvent($socket): array
    {
        $event = [];

        while (($line = fgets($socket)) !== false) {
            $line = trim($line);

            if ($line === '') {
                if ($event !== []) {
                    return $event;
                }

                continue;
            }

            [$key, $value] = array_pad(explode(':', $line, 2), 2, null);

            if ($value !== null) {
                $event[$key] = ltrim($value);
            }
        }

        return $event;
    }

    private function synchronise(array $event): void
    {
        $type = $event['Event'] ?? '';
        if (!in_array($type, ['Newchannel', 'BridgeEnter', 'Hangup'], true)) return;
        $uniqueId = $event['Uniqueid'] ?? null;
        $rootId = $event['Linkedid'] ?? $uniqueId;
        if (!$uniqueId || !$rootId) return;
        $call = CallCenterCall::where('provider', 'asterisk')->where('provider_call_id', $rootId)->first();
        if (!$call && $type === 'Newchannel' && $uniqueId === $rootId) {
            $channel = $event['Channel'] ?? '';
            $inbound = str_starts_with($channel, 'PJSIP/karossy-endpoint-');
            $outbound = preg_match('~^PJSIP/[0-9]+-~', $channel);
            if (!$inbound && !$outbound) return;
            $phone = $inbound ? ($event['CallerIDNum'] ?? '') : ($event['Exten'] ?? '');
            $customer = $phone !== '' ? \App\Models\Customer::where('phone', $phone)->first() : null;
            $call = CallCenterCall::create([
                'provider' => 'asterisk', 'provider_call_id' => $rootId,
                'direction' => $inbound ? 'inbound' : 'outbound', 'status' => 'ringing',
                'phone_number' => $phone, 'caller_name' => $event['CallerIDName'] ?? null,
                'customer_id' => $customer?->id, 'started_at' => CarbonImmutable::now(),
                'metadata' => ['channel' => $channel, 'linked_id' => $rootId],
            ]);
        }
        if (!$call || $call->ended_at) return;
        if ($type === 'BridgeEnter' && ($event['BridgeType'] ?? '') !== 'holding') {
            $updates = ['status' => 'answered', 'answered_at' => $call->answered_at ?? CarbonImmutable::now()];
            if (preg_match('~^PJSIP/([0-9]+)-~', $event['Channel'] ?? '', $match)) {
                $extension = \App\Models\CallCenterExtension::where('extension', $match[1])->first();
                if ($extension) $updates['agent_user_id'] = $extension->user_id;
            }
            $call->update($updates);
        }
        if ($type === 'Hangup' && $uniqueId === $rootId) {
            $endedAt = CarbonImmutable::now();
            $call->update([
                'status' => $call->answered_at ? 'completed' : ($call->direction === 'inbound' ? 'missed' : 'no_answer'),
                'outcome' => $call->answered_at ? 'answered' : 'no_answer', 'ended_at' => $endedAt,
                'duration_seconds' => $call->answered_at ? max(0, (int) $call->answered_at->diffInSeconds($endedAt)) : 0,
                'metadata' => array_merge($call->metadata ?? [], ['hangup_cause' => $event['Cause-txt'] ?? null]),
            ]);
        }
    }
}
