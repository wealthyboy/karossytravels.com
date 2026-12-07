<?php

namespace App\Services\Telephony;

use RuntimeException;

class DisconnectCaller
{
    public function disconnect(string $extension, string $linkedId): void
    {
        if (!preg_match('/^[0-9]{4,6}$/D', $extension) || !preg_match('/^[0-9]+\.[0-9]+$/D', $linkedId)) {
            throw new RuntimeException('Invalid call identity.');
        }
        $socket = @stream_socket_client('tcp://'.config('services.asterisk.host', '127.0.0.1').':'.config('services.asterisk.port', 5038), $errno, $error, 3);
        if (!$socket) throw new RuntimeException('Call server unavailable.');
        stream_set_timeout($socket, 3);
        try {
            fwrite($socket, "Action: Login\r\nUsername: ".config('services.asterisk.username')."\r\nSecret: ".config('services.asterisk.password')."\r\nEvents: off\r\n\r\n");
            if (($this->read($socket)['Response'] ?? '') !== 'Success') throw new RuntimeException('Call server authentication failed.');
            fwrite($socket, "Action: CoreShowChannels\r\nActionID: decline-list\r\n\r\n");
            $channels = [];
            do {
                $event = $this->read($socket);
                if (($event['Response'] ?? '') === 'Error') throw new RuntimeException('Call server cannot inspect calls.');
                if (($event['Event'] ?? '') === 'CoreShowChannel' && ($event['Linkedid'] ?? '') === $linkedId) $channels[] = $event;
            } while (($event['Event'] ?? '') !== 'CoreShowChannelsComplete');
            if (!$channels) return; // Caller already disconnected.
            $ownOffer = collect($channels)->contains(fn ($channel) => str_starts_with($channel['Channel'] ?? '', 'PJSIP/'.$extension.'-') && in_array($channel['ChannelStateDesc'] ?? '', ['Ring', 'Ringing'], true));
            if (!$ownOffer) throw new RuntimeException('This call is no longer ringing on your phone.');
            // Match the actual caller leg, never a user-supplied channel name.
            $root = collect($channels)->first(fn ($channel) => ($channel['Uniqueid'] ?? '') === $linkedId);
            if (!$root) throw new RuntimeException('Caller channel could not be verified.');
            $name = $root['Channel'] ?? '';
            if (!$name || preg_match('/[\r\n]/', $name)) throw new RuntimeException('Invalid caller channel.');
            fwrite($socket, "Action: Hangup\r\nChannel: {$name}\r\nCause: 21\r\n\r\n");
            if (($this->read($socket)['Response'] ?? '') !== 'Success') throw new RuntimeException('Call server could not disconnect the caller.');
        } finally {
            fclose($socket);
        }
    }

    private function read($socket): array
    {
        $data = [];
        while (($line = fgets($socket)) !== false) {
            $line = trim($line);
            if ($line === '') { if ($data) return $data; else continue; }
            if (str_contains($line, ':')) { [$key, $value] = explode(':', $line, 2); $data[$key] = trim($value); }
        }
        throw new RuntimeException('Call server response timed out.');
    }
}
