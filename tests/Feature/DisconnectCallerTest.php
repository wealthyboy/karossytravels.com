<?php

namespace Tests\Feature;

use App\Services\Telephony\DisconnectCaller;
use RuntimeException;
use Tests\TestCase;

class DisconnectCallerTest extends TestCase
{
    public function test_decline_uses_call_status_and_hangs_up_only_the_linked_caller(): void
    {
        [$service, $manager] = $this->manager(
            $this->statusEvent('PJSIP/trunk-00000abc', '12345.10', '12345.10', 'Up')
            .$this->statusEvent('PJSIP/1002-00000def', '12345.1', '12345.10', 'Ringing')
            .$this->statusEvent('PJSIP/trunk-00000ddd', '12345.2', '12345.2', 'Up'),
            "Response: Success\r\nMessage: Channel Hungup\r\n\r\n"
        );

        $service->disconnect('1002', '12345.10');

        $commands = stream_get_contents($manager);
        fclose($manager);
        $this->assertStringContainsString("Action: Status\r\n", $commands);
        $this->assertStringContainsString("Action: Hangup\r\nChannel: PJSIP/trunk-00000abc\r\nCause: 21", $commands);
        $this->assertSame(1, substr_count($commands, "Action: Hangup\r\n"));
    }

    public function test_decline_cannot_hang_up_a_call_ringing_on_another_extension(): void
    {
        [$service, $manager] = $this->manager(
            $this->statusEvent('PJSIP/trunk-00000abc', '12345.10', '12345.10', 'Up')
            .$this->statusEvent('PJSIP/1003-00000def', '12345.1', '12345.10', 'Ringing')
            .$this->statusEvent('PJSIP/1002-00000aaa', '12345.3', '12345.2', 'Ringing')
        );

        try {
            $service->disconnect('1002', '12345.10');
            $this->fail('Expected the unassigned call to be rejected.');
        } catch (RuntimeException $error) {
            $this->assertSame('This call is no longer ringing on your phone.', $error->getMessage());
            $this->assertStringNotContainsString("Action: Hangup\r\n", stream_get_contents($manager));
        } finally {
            fclose($manager);
        }
    }

    private function statusEvent(string $channel, string $uniqueId, string $linkedId, string $state): string
    {
        return "Event: Status\r\nActionID: decline-list\r\nChannel: {$channel}\r\nUniqueid: {$uniqueId}\r\nLinkedid: {$linkedId}\r\nChannelStateDesc: {$state}\r\n\r\n";
    }

    private function manager(string $statuses, string $hangupResponse = ''): array
    {
        [$client, $manager] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        fwrite($manager, "Asterisk Call Manager/10.0.0\r\nResponse: Success\r\n\r\n"
            ."Response: Success\r\nActionID: decline-list\r\nEventList: start\r\n\r\n"
            .$statuses."Event: StatusComplete\r\nActionID: decline-list\r\n\r\n".$hangupResponse);
        $service = new class($client) extends DisconnectCaller {
            public function __construct(private $socket) {}
            protected function connect() { return $this->socket; }
        };

        return [$service, $manager];
    }
}
