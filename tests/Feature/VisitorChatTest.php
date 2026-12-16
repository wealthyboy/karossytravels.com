<?php

namespace Tests\Feature;

use App\Models\CrmChatRoom;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Crm\ChatRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class VisitorChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_resume_a_private_chat_send_messages_and_receive_a_crm_reply(): void
    {
        $agent = $this->availableAgent();
        $room = $this->postJson(route('visitor-chat.start'), $this->intake())
            ->assertCreated()->assertJsonPath('room.status', 'connected')->assertJsonMissingPath('room.guest_phone')->json('room');
        $record = CrmChatRoom::findOrFail($room['id']);
        $this->assertSame($agent->id, $record->assigned_user_id);
        $this->assertSame('+2347061382134', $record->guest_phone);
        $this->assertNotSame($record->guest_phone, $record->getRawOriginal('guest_phone'));

        $payload = ['body' => 'Can I also book a hotel?', 'client_id' => (string) Str::uuid()];
        $message = $this->postJson($room['send_url'], $payload)->assertCreated()->assertJsonPath('message.from_visitor', true)->json('message.id');
        $this->postJson($room['send_url'], $payload)->assertCreated()->assertJsonPath('message.id', $message);

        $this->actingAs($agent)->getJson(route('crm.functions.chat.show', $record))
            ->assertOk()->assertJsonPath('guest_phone', '+2347061382134');
        $this->postJson(route('crm.functions.chat.send', $record), [
            'body' => 'Yes, I can help.', 'client_id' => (string) Str::uuid(),
        ])->assertCreated();
        $this->app['auth']->forgetGuards();

        $this->getJson(route('visitor-chat.show'))->assertOk()
            ->assertJsonCount(3, 'messages')->assertJsonPath('messages.2.body', 'Yes, I can help.');
        session()->forget('visitor_chat_room');
        $this->getJson(route('visitor-chat.show'))->assertOk()->assertJsonPath('room', null);
        $this->postJson($room['send_url'], $payload)->assertNotFound();
        $this->postJson($room['close_url'], [])->assertNotFound();
    }

    public function test_chat_waits_for_capacity_and_the_oldest_waiting_visitor_is_routed_next(): void
    {
        $first = $this->postJson(route('visitor-chat.start'), $this->intake())
            ->assertCreated()->assertJsonPath('room.status', 'waiting')->json('room');
        $this->postJson(route('visitor-chat.start'), $this->intake())
            ->assertOk()->assertJsonPath('room.id', $first['id']);

        $this->travel(1)->seconds();
        session()->forget('visitor_chat_room');
        $second = $this->postJson(route('visitor-chat.start'), $this->intake())
            ->assertCreated()->assertJsonPath('room.status', 'waiting')->json('room');

        $agent = $this->availableAgent();
        app(ChatRouter::class)->routeWaiting();
        $this->assertSame($agent->id, CrmChatRoom::findOrFail($first['id'])->assigned_user_id);
        $this->assertNull(CrmChatRoom::findOrFail($second['id'])->assigned_user_id);

        $this->withSession(['visitor_chat_room' => $first['id']])->postJson($first['close_url'], [])
            ->assertOk()->assertJsonPath('room.status', 'closed');
        $this->assertSame($agent->id, CrmChatRoom::findOrFail($second['id'])->assigned_user_id);
    }

    public function test_room_polling_does_not_use_up_the_start_chat_rate_limit(): void
    {
        for ($poll = 0; $poll < 10; $poll++) {
            $this->getJson(route('visitor-chat.show'))->assertOk();
        }

        $this->postJson(route('visitor-chat.start'), $this->intake())->assertCreated();
    }

    public function test_chat_normalizes_national_and_pasted_international_numbers(): void
    {
        $examples = [
            ['0706 138 2134', 'NG', '+2347061382134'],
            ['020 7946 0958', 'GB', '+442079460958'],
            ['+1 (202) 555-0123', 'NG', '+12025550123'],
            ['0039 02 3661 8300', 'NG', '+390236618300'],
        ];

        foreach ($examples as [$number, $country, $expected]) {
            session()->forget('visitor_chat_room');
            $id = $this->postJson(route('visitor-chat.start'), [
                ...$this->intake(), 'phone' => $number, 'phone_country' => $country,
            ])->assertCreated()->json('room.id');
            $this->assertSame($expected, CrmChatRoom::findOrFail($id)->guest_phone);
        }

        $this->postJson(route('visitor-chat.start'), [
            ...$this->intake(), 'phone' => '0123', 'phone_country' => 'NG',
        ])->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_an_open_visitor_chat_is_reassigned_when_its_agent_goes_offline(): void
    {
        $first = $this->availableAgent();
        $second = $this->availableAgent();
        $room = $this->postJson(route('visitor-chat.start'), $this->intake())->assertCreated()->json('room');
        $this->assertSame($first->id, CrmChatRoom::findOrFail($room['id'])->assigned_user_id);

        $first->staffSessions()->update(['ended_at' => now()]);
        app(ChatRouter::class)->routeWaiting();

        $this->assertSame($second->id, CrmChatRoom::findOrFail($room['id'])->assigned_user_id);
    }

    public function test_visitor_inbox_only_notifies_the_assigned_staff_and_tracks_new_messages(): void
    {
        $agent = $this->availableAgent();
        $owner = $this->availableAgent('super-admin');
        $room = $this->postJson(route('visitor-chat.start'), $this->intake())->assertCreated()->json('room');
        $inbox = route('crm.functions.chat.visitor-inbox');
        $record = CrmChatRoom::findOrFail($room['id']);
        $read = route('crm.functions.chat.read', $record);

        $this->actingAs($owner)->getJson($inbox)->assertOk()->assertJsonCount(0, 'rooms');
        $this->actingAs($agent)->getJson($inbox)->assertOk()
            ->assertJsonPath('rooms.0.id', $record->id)->assertJsonPath('rooms.0.unread', 1);

        $this->postJson($room['send_url'], ['body' => 'Another question', 'client_id' => (string) Str::uuid()])->assertCreated();
        $this->postJson($read, ['visitor_messages' => 1])->assertNoContent();
        $this->getJson($inbox)->assertOk()->assertJsonPath('rooms.0.unread', 1);

        $this->getJson(route('crm.functions.chat.messages', [$record, 'latest' => 1]))
            ->assertOk()->assertJsonPath('data.0.body', 'Another question');
        $this->postJson($read, ['visitor_messages' => 2])->assertNoContent();
        $this->postJson($read, ['visitor_messages' => 1])->assertNoContent();
        $this->getJson($inbox)->assertOk()->assertJsonPath('rooms.0.unread', 0);

        $this->patchJson(route('crm.functions.chat.update', $record), ['status' => 'closed'])->assertOk();
        $this->getJson($inbox)->assertOk()->assertJsonCount(0, 'rooms');
    }

    public function test_active_crm_heartbeat_routes_a_waiting_visitor_to_an_available_owner(): void
    {
        $room = $this->postJson(route('visitor-chat.start'), $this->intake())
            ->assertCreated()->assertJsonPath('room.status', 'waiting')->json('room');
        $owner = $this->availableAgent('super-admin');
        $owner->staffSessions()->update(['ended_at' => now()]);

        $this->actingAs($owner)->postJson(route('crm.presence'), ['active' => true])
            ->assertNoContent()->assertHeader('X-CRM-Open-Chats', '1');
        $this->getJson(route('crm.functions.chat.visitor-inbox'))->assertOk()
            ->assertJsonPath('rooms.0.id', $room['id'])->assertJsonPath('rooms.0.unread', 1);
    }

    private function availableAgent(string $roleName = 'customer-agent'): User
    {
        $agent = User::factory()->create(['account_type' => 'admin', 'status' => 'active']);
        $role = Role::firstOrCreate(['name' => $roleName], ['label' => $roleName]);
        $permission = Permission::firstOrCreate(['name' => 'dashboard.view'], ['label' => 'View dashboard']);
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $agent->roles()->attach($role);
        $agent->staffSessions()->create([
            'session_hash' => hash('sha256', Str::random(40)),
            'started_at' => now(), 'last_seen_at' => now(), 'last_active_at' => now(),
        ]);

        return $agent;
    }

    private function intake(): array
    {
        return ['name' => 'Jane Reader', 'phone' => '+234 706 138 2134', 'body' => 'I need help with a flight.'];
    }
}
