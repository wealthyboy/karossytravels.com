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
        $socket = $this->connect();
        stream_set_timeout($socket, 3);
        try {
            $this->hangUpVerifiedCaller($socket, $extension, $linkedId);
        } finally {
            fclose($socket);
        }
    }

    protected function connect()
    {
        $socket = @stream_socket_client('tcp://'.config('services.asterisk.host', '127.0.0.1').':'.config('services.asterisk.port', 5038), $errno, $error, 3);
        if (!$socket) throw new RuntimeException('Call server unavailable.');
        return $socket;
    }

    private function hangUpVerifiedCaller($socket, string $extension, string $linkedId): void
    {
        fwrite($socket, "Action: Login\r\nUsername: ".config('services.asterisk.username')."\r\nSecret: ".config('services.asterisk.password')."\r\nEvents: off\r\n\r\n");
        if (($this->read($socket)['Response'] ?? '') !== 'Success') {
            throw new RuntimeException('Call server authentication failed.');
        }

        // Status is available to our AMI account's existing call permission.
        fwrite($socket, "Action: Status\r\nActionID: decline-list\r\n\r\n");
        $channels = [];
        while (true) {
            $event = $this->read($socket);
            if (($event['ActionID'] ?? '') !== 'decline-list') {
                continue;
            }
            if (($event['Response'] ?? '') === 'Error') {
                throw new RuntimeException('Call server cannot inspect calls.');
            }
            if (($event['Event'] ?? '') === 'StatusComplete') {
                break;
            }
            if (($event['Event'] ?? '') === 'Status' && ($event['Linkedid'] ?? '') === $linkedId) {
                $channels[] = $event;
            }
        }

        if (!$channels) {
            return; // Caller already disconnected.
        }
        $channels = collect($channels);
        $ownOffer = $channels->contains(fn ($channel) =>
            str_starts_with($channel['Channel'] ?? '', 'PJSIP/'.$extension.'-')
            && in_array($channel['ChannelStateDesc'] ?? '', ['Ring', 'Ringing'], true)
        );
        if (!$ownOffer) {
            throw new RuntimeException('This call is no longer ringing on your phone.');
        }

        // Match the actual caller leg, never a user-supplied channel name.
        $root = $channels->first(fn ($channel) => ($channel['Uniqueid'] ?? '') === $linkedId);
        $name = $root['Channel'] ?? '';
        if (!preg_match('/^(?:PJSIP|Local)\/[^\r\n]+$/D', $name)) {
            throw new RuntimeException('Caller channel could not be verified.');
        }

        fwrite($socket, "Action: Hangup\r\nChannel: {$name}\r\nCause: 21\r\n\r\n");
        if (($this->read($socket)['Response'] ?? '') !== 'Success') {
            throw new RuntimeException('Call server could not disconnect the caller.');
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
