<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CallCenterExtension;
use App\Models\CrmCampaign;
use App\Models\CrmChatFile;
use App\Models\CrmChatRoom;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StaffSession;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Zoho\BookingMailImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CrmFunctionsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(bool $owner = false, bool $available = false): User
    {
        $u = User::factory()->create(['account_type' => 'admin', 'status' => 'active']);
        $r = Role::firstOrCreate(['name' => $owner ? 'super-admin' : 'customer-agent'], ['label' => 'Staff']);
        $r->permissions()->syncWithoutDetaching(Permission::firstOrCreate(['name' => 'dashboard.view'], ['label' => 'Dashboard'])->id);
        $u->roles()->attach($r);
        if ($available) {
            CallCenterExtension::create(['user_id' => $u->id, 'extension' => '10'.$u->id, 'status' => 'available', 'can_receive_calls' => true]);
            StaffSession::create(['user_id' => $u->id, 'session_hash' => hash('sha256', (string) $u->id), 'started_at' => now(), 'last_seen_at' => now(), 'last_active_at' => now()]);
        }

        return $u;
    }

    public function test_private_channels_threads_uploads_and_idempotent_message_retries(): void
    {
        Storage::fake('local');
        $owner = $this->staff(true);
        $member = $this->staff();
        $outsider = $this->staff();
        $room = $this->actingAs($owner)->postJson('/crm/functions/chat/rooms', ['name' => 'Ticketing', 'is_private' => true, 'members' => [$member->id]])->assertCreated()->json('id');
        $this->actingAs($outsider)->getJson("/crm/functions/chat/rooms/$room/messages")->assertForbidden();
        $message = $this->actingAs($member)->postJson("/crm/functions/chat/rooms/$room/messages", ['body' => 'Please check this booking', 'client_id' => $id = (string) Str::uuid(), 'files' => [UploadedFile::fake()->create('quote.pdf', 10, 'application/pdf')]])->assertCreated()->json();
        $this->postJson("/crm/functions/chat/rooms/$room/messages", ['body' => 'retry', 'client_id' => $id])->assertCreated()->assertJsonPath('id', $message['id']);
        $this->assertDatabaseCount('crm_chat_messages', 1);
        $file = CrmChatFile::first();
        $this->assertArrayNotHasKey('path', $message['files'][0]);
        $this->actingAs($outsider)->get("/crm/functions/chat/files/$file->id")->assertForbidden();
        $this->actingAs($member)->get("/crm/functions/chat/files/$file->id")->assertOk();
        $this->postJson("/crm/functions/chat/rooms/$room/messages", ['body' => 'Confirmed', 'client_id' => (string) Str::uuid(), 'parent_id' => $message['id']])->assertCreated();
        $other = CrmChatRoom::create(['name' => 'Other', 'kind' => 'staff', 'created_by' => $member->id]);
        $this->postJson("/crm/functions/chat/rooms/$other->id/messages", ['body' => 'Wrong thread', 'client_id' => (string) Str::uuid(), 'parent_id' => $message['id']])->assertUnprocessable();
        $this->postJson("/crm/functions/chat/rooms/$room/read")->assertNoContent();
        $this->assertNotNull(CrmChatRoom::find($room)->members()->find($member->id)->pivot->last_read_at);
    }

    public function test_customers_are_isolated_and_chats_route_to_available_staff_with_least_work(): void
    {
        $busy = $this->staff(false, true);
        $free = $this->staff(false, true);
        $customer = User::factory()->create(['status' => 'active']);
        $other = User::factory()->create(['status' => 'active']);
        CrmChatRoom::create(['name' => 'Busy', 'kind' => 'customer', 'created_by' => $other->id, 'customer_user_id' => $other->id, 'assigned_user_id' => $busy->id]);
        $room = $this->actingAs($customer)->postJson('/support/chat/rooms', ['name' => 'Flight help'])->assertCreated()->assertJsonPath('assigned_user_id', $free->id)->json('id');
        $this->actingAs($other)->getJson("/support/chat/rooms/$room")->assertForbidden();
        $this->actingAs($busy)->getJson("/crm/functions/chat/rooms/$room")->assertForbidden();
        $this->actingAs($free)->getJson("/crm/functions/chat/rooms/$room")->assertOk();
        $this->actingAs($customer)->postJson('/crm/functions/chat/rooms', ['name' => 'Staff only'])->assertForbidden();
        $free->update(['status' => 'inactive']);
        $this->actingAs($free)->getJson("/crm/functions/chat/rooms/$room")->assertForbidden();
    }

    public function test_waiting_chats_are_assigned_when_an_agent_comes_online(): void
    {
        $customer = User::factory()->create(['status' => 'active']);
        $id = $this->actingAs($customer)->postJson('/support/chat/rooms', ['name' => 'Help'])->assertCreated()->assertJsonPath('assigned_user_id', null)->json('id');
        $agent = $this->staff(false, true);
        $this->artisan('crm:route-chats')->assertSuccessful();
        $this->assertSame($agent->id, CrmChatRoom::find($id)->assigned_user_id);
    }

    public function test_zoho_mail_import_is_repeat_safe_and_threads_messages_without_creating_bookings(): void
    {
        config(['zoho.client_id' => 'client', 'zoho.client_secret' => 'secret', 'zoho.mail.refresh_token' => 'refresh', 'zoho.region' => 'eu']);
        Http::preventStrayRequests();
        Http::fake([
            'https://accounts.zoho.eu/*' => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
            'https://mail.zoho.eu/api/accounts/123/messages/view*' => Http::response(['data' => [['messageId' => '10', 'threadId' => '99', 'subject' => 'Booking enquiry', 'fromAddress' => 'Traveller <guest@example.test>']]]),
            'https://mail.zoho.eu/api/accounts/123/folders/456/messages/10/content' => Http::response(['data' => ['content' => '<p>Flight help please</p>']]),
        ]);
        $account = ['account_id' => '123', 'folder_id' => '456', 'address' => 'bookings@karossytravels.com'];
        $this->assertSame(1, app(BookingMailImporter::class)->sync($account));
        $this->assertSame(0, app(BookingMailImporter::class)->sync($account));
        $this->assertDatabaseCount('crm_messages', 1);
        $this->assertDatabaseCount('crm_conversations', 1);
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseHas('crm_messages', ['from_address' => 'guest@example.test', 'body' => 'Flight help please', 'provider_message_id' => 'zoho:123:10']);
    }

    public function test_crm_pricing_updates_the_existing_settings_and_rejects_invalid_markdowns(): void
    {
        $owner = $this->staff(true);
        $agent = $this->staff();
        $this->actingAs($agent)->putJson('/crm/functions/pricing/airline', ['adjustment_type' => 'markup', 'markup_value' => 5])->assertForbidden();
        $this->actingAs($owner)->putJson('/crm/functions/pricing/airline', ['adjustment_type' => 'markdown', 'markup_value' => 3, 'enabled' => true])->assertOk();
        $this->assertDatabaseHas('pricing_settings', ['product_type' => 'airline', 'adjustment_type' => 'markdown', 'markup_value' => 3]);
        $this->putJson('/crm/functions/pricing/hotel', ['adjustment_type' => 'markdown', 'markup_value' => 100, 'enabled' => true])->assertUnprocessable();
    }

    public function test_ticket_record_crud_leaves_supplier_tickets_and_bookings_unchanged(): void
    {
        $owner = $this->staff(true);
        $order = Order::create(['reference' => 'KAR-CRUD', 'channel' => 'consumer', 'status' => 'confirmed', 'currency' => 'NGN', 'total_minor' => 100]);
        foreach (['flight', 'hotel'] as $type) {
            $booking = Booking::create(['order_id' => $order->id, 'product_type' => $type, 'provider' => 'test', 'status' => 'confirmed']);
            $supplier = Ticket::create(['booking_id' => $booking->id, 'ticket_number' => 'SUP-'.$type, 'status' => 'issued']);
            $data = ['booking_id' => $booking->id, 'reference' => 'MANUAL-'.$type, 'status' => 'recorded'];
            $id = $this->actingAs($owner)->postJson('/crm/functions/ticket-records', $data)->assertCreated()->assertJsonPath('product_type', $type)->json('id');
            $this->getJson('/crm/functions/ticket-records/'.$id)->assertOk();
            $this->putJson('/crm/functions/ticket-records/'.$id, [...$data, 'status' => 'verified'])->assertOk();
            $this->deleteJson('/crm/functions/ticket-records/'.$id)->assertNoContent();
            $this->assertSoftDeleted('crm_ticket_records', ['id' => $id]);
            $this->assertSame('issued', $supplier->fresh()->status);
            $this->assertSame('confirmed', $booking->fresh()->status);
        }
    }

    public function test_campaigns_remain_drafts_and_sms_whatsapp_do_not_claim_a_provider_connection(): void
    {
        Http::fake();
        $owner = $this->staff(true);
        $agent = $this->staff();
        $this->actingAs($agent)->getJson('/crm/functions/campaigns')->assertForbidden();
        foreach (['email', 'sms', 'whatsapp'] as $channel) {
            $id = $this->actingAs($owner)->postJson('/crm/functions/campaigns', ['name' => 'December news', 'channel' => $channel, 'subject' => 'Travel news', 'body' => 'Seasonal fares'])->assertCreated()->assertJsonPath('status', 'draft')->json('id');
            if ($channel !== 'email') {
                $this->postJson("/crm/functions/campaigns/$id/sync", [])->assertUnprocessable();
            }
            $this->deleteJson("/crm/functions/campaigns/$id")->assertNoContent();
        }
        Http::assertNothingSent();
    }

    public function test_zoho_campaign_sync_creates_only_one_provider_draft_and_never_sends(): void
    {
        config(['zoho.client_id' => 'client', 'zoho.client_secret' => 'secret', 'zoho.campaigns.refresh_token' => 'refresh', 'zoho.region' => 'eu']);
        Http::preventStrayRequests();
        Http::fake([
            'https://accounts.zoho.eu/*' => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
            'https://campaigns.zoho.eu/api/v1.1/createCampaign' => Http::response(['code' => '200', 'campaignKey' => 'draft-123']),
        ]);
        $owner = $this->staff(true);
        $id = $this->actingAs($owner)->postJson('/crm/functions/campaigns', ['name' => 'Newsletter', 'channel' => 'email', 'subject' => 'Travel news', 'body' => 'Reviewed content'])->assertCreated()->json('id');
        $data = ['from_email' => 'bookings@karossytravels.com', 'topic_id' => 'topic', 'list_keys' => ['list-1'], 'content_url' => 'https://karossytravels.com/approved-newsletter.html'];
        $this->postJson("/crm/functions/campaigns/$id/sync", $data)->assertOk()->assertJsonPath('status', 'provider_draft');
        $this->postJson("/crm/functions/campaigns/$id/sync", $data)->assertConflict();
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'sendcampaign'));
    }

    public function test_missing_campaign_connection_does_not_lock_a_local_draft(): void
    {
        Http::fake();
        $owner = $this->staff(true);
        $id = $this->actingAs($owner)->postJson('/crm/functions/campaigns', ['name' => 'Newsletter', 'channel' => 'email', 'subject' => 'News', 'body' => 'Content'])->assertCreated()->json('id');
        $this->postJson("/crm/functions/campaigns/$id/sync", [])->assertStatus(503);
        $this->assertSame('draft', CrmCampaign::find($id)->status);
        Http::assertNothingSent();
    }

    public function test_messaging_routing_does_not_require_a_sip_extension_and_respects_away(): void
    {
        $agent = $this->staff();
        StaffSession::create(['user_id' => $agent->id, 'session_hash' => hash('sha256', 'messaging-only'), 'started_at' => now(), 'last_seen_at' => now(), 'last_active_at' => now()]);
        $customer = User::factory()->create(['status' => 'active']);
        $this->actingAs($customer)->postJson('/support/chat/rooms', ['name' => 'No phone needed'])->assertCreated()->assertJsonPath('assigned_user_id', $agent->id);
        CallCenterExtension::create(['user_id' => $agent->id, 'extension' => '1999', 'status' => 'away', 'can_receive_calls' => true]);
        $this->postJson('/support/chat/rooms',['name' => 'Wait for an agent'])->assertCreated()->assertJsonPath('assigned_user_id',null);
    }
    public function test_staff_can_open_chat_workspace_but_customers_cannot(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff)->get('/crm/chat')->assertOk()->assertSee('Team chat')->assertSee('karossy-chat.js', false);
        $customer = User::factory()->create(['status' => 'active']);
        $this->actingAs($customer)->get('/crm/chat')->assertForbidden();
    }

}
