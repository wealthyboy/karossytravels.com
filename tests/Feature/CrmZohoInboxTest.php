<?php

namespace Tests\Feature;

use App\Models\CrmConversation;
use App\Models\CrmMailbox;
use App\Models\CrmMessage;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CrmZohoInboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['zoho.client_id' => 'test-client', 'zoho.client_secret' => 'test-secret', 'zoho.region' => 'eu']);
        Http::preventStrayRequests();
    }

    public function test_mailboxes_can_be_added_and_paused_by_a_manager_and_have_no_delete_route(): void
    {
        $operator = $this->staff();
        $manager = $this->staff(owner: true);
        $index = route('crm.mailboxes.index');
        $input = ['address' => 'Sales@avenuemontaigne.com', 'label' => 'Sales'];
        $this->actingAs($operator)->get($index)->assertForbidden();
        $this->post(route('crm.mailboxes.store'), $input)->assertForbidden();

        $this->actingAs($manager)->get($index)->assertOk()
            ->assertSee('bookings@achusystems.com')->assertSee('support@avenuemontaigne.com');
        $this->post(route('crm.mailboxes.store'), $input)->assertRedirect($index);
        $mailbox = CrmMailbox::where('address', 'sales@avenuemontaigne.com')->firstOrFail();
        $update = route('crm.mailboxes.update', $mailbox);
        $this->patch($update, ['label' => 'Group sales', 'enabled' => '0'])->assertRedirect($index);
        $this->assertFalse($mailbox->refresh()->enabled);
        $this->assertSame('Group sales', $mailbox->label);
        $this->delete($update)->assertMethodNotAllowed();
        $this->assertModelExists($mailbox);
    }

    public function test_zoho_oauth_links_the_matching_inbox_and_encrypts_the_refresh_token(): void
    {
        $this->actingAs($this->staff(owner: true));
        $mailbox = CrmMailbox::where('label', 'Bookings')->firstOrFail();
        $callback = route('crm.mailboxes.callback');
        $start = $this->post(route('crm.mailboxes.connect', $mailbox))->assertRedirect();
        parse_str(parse_url($start->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame($callback, $query['redirect_uri']);
        $this->assertSame('offline', $query['access_type']);
        $this->assertStringContainsString('ZohoMail.messages.CREATE', $query['scope']);
        $this->assertStringNotContainsString('DELETE', $query['scope']);

        $this->get($callback.'?state=wrong&code=code123')->assertSessionHasErrors('connection');
        Http::assertNothingSent();
        Http::fake([
            'https://accounts.zoho.eu/oauth/v2/token' => Http::response(['access_token' => 'access', 'refresh_token' => 'bookings-refresh']),
            'https://mail.zoho.eu/api/accounts' => Http::response(['data' => [
                ['accountId' => '100', 'primaryEmailAddress' => 'other@example.test'],
                ['accountId' => '200', 'primaryEmailAddress' => 'bookings@achusystems.com'],
            ]]),
            'https://mail.zoho.eu/api/accounts/200/folders' => Http::response(['data' => [
                ['folderId' => '333', 'folderType' => 'Inbox'],
                ['folderId' => '444', 'folderType' => 'Sent'],
            ]]),
        ]);
        $this->get($callback.'?'.http_build_query(['code' => 'code123', 'state' => $query['state']]))
            ->assertRedirect(route('crm.mailboxes.index'))->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/oauth/v2/token')
            && $request['redirect_uri'] === $callback && strlen($request['code_verifier']) === 64);
        $mailbox->refresh();
        $this->assertTrue($mailbox->connected());
        $this->assertSame('200', $mailbox->account_id);
        $this->assertSame('333', $mailbox->folder_id);
        $this->assertSame('bookings-refresh', $mailbox->refresh_token);
        $this->assertNotSame('bookings-refresh', $mailbox->getRawOriginal('refresh_token'));
        $this->get(route('crm.mailboxes.index'))->assertDontSee('bookings-refresh');
    }

    public function test_each_mailbox_uses_its_own_token_and_repeat_syncs_keep_threads_separate(): void
    {
        $bookings = $this->connect('Bookings', '100', '10', 'bookings-refresh');
        $support = $this->connect('Support', '200', '20', 'support-refresh');
        Http::fake([
            'https://accounts.zoho.eu/oauth/v2/token' => fn (Request $request) => Http::response(['access_token' => 'access-'.$request['refresh_token']]),
            'https://mail.zoho.eu/api/accounts/*/messages/view*' => Http::response(['data' => [
                ['messageId' => '99', 'threadId' => '90', 'subject' => 'My booking', 'fromAddress' => 'Traveller &lt;guest@example.test&gt;'],
            ]]),
            'https://mail.zoho.eu/api/accounts/*/folders/*/messages/99/content' => Http::response(['data' => [
                'content' => '<p>Booking details</p><p>Second paragraph.</p><script>unsafe()</script>',
            ]]),
        ]);
        $this->artisan('crm:sync-zoho-mail')->assertSuccessful();
        $this->artisan('crm:sync-zoho-mail')->assertSuccessful();
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/100/messages/view')
            && $request->hasHeader('Authorization', 'Zoho-oauthtoken access-bookings-refresh'));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/200/messages/view')
            && $request->hasHeader('Authorization', 'Zoho-oauthtoken access-support-refresh'));
        $this->assertDatabaseCount('crm_conversations', 2);
        $this->assertDatabaseCount('crm_messages', 2);
        $this->assertNotNull($bookings->refresh()->last_synced_at);
        $this->assertNotNull($support->refresh()->last_synced_at);
        $this->assertSame("Booking details\nSecond paragraph.", CrmMessage::where('provider_message_id', 'zoho:100:99')->firstOrFail()->body);

        $this->actingAs($this->staff())->get(route('crm.inbox.index', ['mailbox' => $support->address]))
            ->assertOk()->assertViewHas('conversations', fn ($rows) => $rows->count() === 1 && $rows[0]->metadata['mailbox'] === $support->address);
    }

    public function test_staff_replies_use_the_receiving_account_and_the_same_submission_sends_once(): void
    {
        $staff = $this->staff();
        $mailbox = $this->connect('Support', '200', '20', 'support-refresh');
        [$conversation, $source] = $this->conversation($mailbox);
        $replyUrl = route('crm.inbox.reply', $conversation);
        $data = ['message_id' => $source->id, 'reply_id' => Str::uuid()->toString(), 'body' => 'We can help with your booking.'];
        Http::fake([
            'https://accounts.zoho.eu/oauth/v2/token' => Http::response(['access_token' => 'support-access']),
            'https://mail.zoho.eu/api/accounts/200/messages/99' => Http::response(['status' => ['code' => 200]]),
        ]);
        $this->actingAs($staff)->get(route('crm.inbox.show', $conversation))->assertOk()
            ->assertSee(route('crm.inbox.preview', [$conversation, $source]))->assertSee('Send reply');
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->post($replyUrl, $data)->assertRedirect(route('crm.inbox.show', $conversation))->assertSessionHasNoErrors();
        }
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/accounts/200/messages/99')
            && $request->hasHeader('Authorization', 'Zoho-oauthtoken support-access')
            && $request->hasHeader('Content-Type', 'application/json')
            && $request['action'] === 'reply'
            && $request['fromAddress'] === 'support@avenuemontaigne.com'
            && $request['toAddress'] === 'guest@example.test'
            && $request['content'] === $data['body']);
        $this->assertDatabaseHas('crm_messages', ['id' => $data['reply_id'], 'direction' => 'outbound', 'status' => 'sent', 'sender_user_id' => $staff->id]);
        $this->patch(route('crm.inbox.update', $conversation), ['status' => 'closed'])->assertRedirect();
        $this->assertNotNull($conversation->refresh()->closed_at);

        $mailbox->update(['enabled' => false]);
        $this->post($replyUrl, [...$data, 'reply_id' => Str::uuid()->toString()])->assertSessionHasErrors('body');
        Http::assertSentCount(2);
    }

    public function test_failed_reply_stays_visible_without_automatically_resending(): void
    {
        $mailbox = $this->connect('Bookings', '100', '10', 'bookings-refresh');
        [$conversation, $source] = $this->conversation($mailbox);
        Http::fake([
            'https://accounts.zoho.eu/oauth/v2/token' => Http::response(['access_token' => 'bookings-access']),
            'https://mail.zoho.eu/api/accounts/100/messages/99' => Http::response([], 503),
        ]);
        $data = ['message_id' => $source->id, 'reply_id' => Str::uuid()->toString(), 'body' => 'Your itinerary is ready.'];
        $this->actingAs($this->staff());
        $this->post(route('crm.inbox.reply', $conversation), $data)->assertSessionHasErrors('body');
        $this->post(route('crm.inbox.reply', $conversation), $data)->assertSessionHasErrors('body');
        Http::assertSentCount(2);
        $this->assertDatabaseHas('crm_messages', ['id' => $data['reply_id'], 'status' => 'delivery_unknown', 'sent_at' => null]);
        $this->get(route('crm.inbox.show', $conversation))->assertOk()->assertSee('Delivery unconfirmed');
    }

    public function test_formatted_replies_are_cleaned_before_sending_and_render_in_the_thread(): void
    {
        $mailbox = $this->connect('Bookings', '100', '10', 'bookings-refresh');
        [$conversation, $source] = $this->conversation($mailbox);
        $source->update(['body' => '<b>Plain incoming text</b>']);
        Http::fake([
            'https://accounts.zoho.eu/oauth/v2/token' => Http::response(['access_token' => 'bookings-access']),
            'https://mail.zoho.eu/api/accounts/100/messages/99' => Http::response(['status' => ['code' => 200]]),
        ]);
        $replyId = Str::uuid()->toString();
        $url = route('crm.inbox.reply', $conversation);
        $this->actingAs($this->staff());
        $this->post($url, [
            'message_id' => $source->id,
            'reply_id' => Str::uuid()->toString(),
            'body_html' => '<p><br>&nbsp;</p><script>bad()</script>',
        ])->assertSessionHasErrors('body');
        Http::assertNothingSent();

        $this->post($url, [
            'message_id' => $source->id,
            'reply_id' => $replyId,
            'body_html' => '<p onclick="bad()"><b>À bientôt</b> <em>Traveller</em></p>'
                .'<ul><li><a href="https://example.test/trips">Trips</a></li></ul>'
                .'<a href="jav&#x09;ascript:bad()">Hidden URL</a><img src="x" onerror="bad()">'
                .'<script>bad()</script><svg><script>bad()</script></svg>',
        ])->assertRedirect(route('crm.inbox.show', $conversation))->assertSessionHasNoErrors();

        $saved = CrmMessage::findOrFail($replyId);
        $this->assertSame("À bientôt Traveller\nTrips\nHidden URL", $saved->body);
        $this->assertStringNotContainsString('bad()', $saved->metadata['body_html']);
        $this->assertStringNotContainsString('javascript', $saved->metadata['body_html']);
        $this->assertStringContainsString('<strong>À bientôt</strong>', $saved->metadata['body_html']);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/messages/99')
            && $request['mailFormat'] === 'html'
            && $request['content'] === $saved->metadata['body_html']);
        $this->get(route('crm.inbox.show', $conversation))->assertOk()
            ->assertSee('<strong>À bientôt</strong>', false)
            ->assertSee('href="https://example.test/trips"', false);
        $mailbox->update(['enabled' => false]);
        $this->get(route('crm.inbox.preview', [$conversation, $source]))->assertOk()
            ->assertSee('&lt;b&gt;Plain incoming text&lt;/b&gt;', false);
    }

    public function test_opening_an_email_is_logged_once_per_staff_member_and_shown_in_team_activity(): void
    {
        $mailbox = $this->connect('Bookings', '100', '10', 'bookings-refresh');
        [$conversation, $source] = $this->conversation($mailbox);
        $source->update(['subject' => 'Itinerary request']);
        $outbound = $conversation->messages()->create(['channel' => 'email', 'direction' => 'outbound']);
        $staff = $this->staff();
        $owner = $this->staff(owner: true);
        $url = route('crm.inbox.show', $conversation);

        $this->actingAs($staff)->get(route('crm.inbox.index'))->assertOk();
        $this->head($url)->assertOk();
        $this->get($url, ['Sec-Purpose' => 'prefetch'])->assertOk();
        $this->assertDatabaseMissing('crm_activities', ['email_message_id' => $source->id]);

        $this->get($url)->assertOk()->assertSee('Opened by '.$staff->name);
        $this->get($url)->assertOk();
        $this->actingAs($owner)->get($url)->assertOk()->assertSee('Opened by 2 staff members');
        $this->assertDatabaseCount('crm_activities', 2);
        $this->assertDatabaseHas('crm_activities', [
            'email_message_id' => $source->id, 'actor_user_id' => $staff->id, 'subject' => 'Opened email',
        ]);
        $this->assertDatabaseMissing('crm_activities', ['email_message_id' => $outbound->id]);
        $this->get(route('crm.team.index'))->assertOk()
            ->assertSee('Opened email')->assertSee('Itinerary request')->assertSee($staff->name);
    }

    public function test_incoming_html_keeps_newsletter_layout_and_fetches_older_messages_once(): void
    {
        $mailbox = $this->connect('Bookings', '100', '10', 'bookings-refresh');
        [$conversation, $source] = $this->conversation($mailbox);
        $html = '<html><head><style>.story{color:#202020}</style></head><body>'
            .'<table width="600"><tr><td class="story"><h1>Weekly newsletter</h1>'
            .'<img src="https://example.test/logo.png" alt="Logo" onload="unexpected()">'
            .'<a href="https://example.test/read">Read more</a>'
            .'<a href="javascript:unexpected()">Other text</a>'
            .'<form action="/"><input></form><script>unexpected()</script></td></tr></table></body></html>';
        Http::fake([
            'https://accounts.zoho.eu/oauth/v2/token' => Http::response(['access_token' => 'bookings-access']),
            'https://mail.zoho.eu/api/accounts/100/folders/10/messages/99/content' => Http::response(['data' => ['content' => $html]]),
        ]);
        $url = route('crm.inbox.preview', [$conversation, $source]);
        $customer = User::factory()->create(['account_type' => 'b2c', 'status' => 'active']);
        $this->actingAs($customer)->get($url)->assertForbidden();
        $this->actingAs($this->staff())->get($url)->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('<h1>Weekly newsletter</h1>', false)
            ->assertSee('<table width="600">', false)
            ->assertSee('.story{color:#202020}', false)
            ->assertSee('href="https://example.test/read"', false)
            ->assertDontSee('src="https://example.test/logo.png"', false)
            ->assertDontSee('unexpected()')
            ->assertDontSee('<form', false);
        $preview = $this->get($url.'?images=1')->assertOk()->assertSee('src="https://example.test/logo.png"', false);
        $this->assertStringContainsString("default-src 'none';", $preview->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('sandbox allow-same-origin', $preview->headers->get('Content-Security-Policy'));
        $this->assertSame($html, $source->refresh()->metadata['body_html']);
        Http::assertSentCount(2);
        [$otherConversation] = $this->conversation($this->connect('Support', '200', '20', 'support-refresh'));
        $this->get(route('crm.inbox.preview', [$otherConversation, $source]))->assertNotFound();
    }

    public function test_only_active_crm_staff_get_alerts_for_recently_imported_email(): void
    {
        $mailbox = $this->connect('Bookings', '100', '10', 'bookings-refresh');
        [$conversation, $source] = $this->conversation($mailbox);
        $source->update(['sent_at' => now()->subDay(), 'subject' => 'Booking confirmed']);
        $conversation->messages()->create(['provider' => 'zoho_mail', 'channel' => 'email', 'direction' => 'outbound']);
        $conversation->messages()->create([
            'provider' => 'zoho_mail', 'channel' => 'email', 'direction' => 'inbound', 'created_at' => now()->subMinutes(10),
        ]);
        $alerts = route('crm.inbox.notifications');
        $customer = User::factory()->create(['account_type' => 'b2c', 'status' => 'active']);
        $this->actingAs($customer)->getJson($alerts)->assertForbidden();
        $this->actingAs($this->staff())->getJson($alerts)->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.id', $source->id)
            ->assertJsonPath('messages.0.subject', 'Booking confirmed')
            ->assertJsonPath('messages.0.url', route('crm.inbox.show', $conversation, absolute: false))
            ->assertJsonMissingPath('messages.0.body')
            ->assertJsonMissingPath('messages.0.from_address');
    }

    private function staff(bool $owner = false): User
    {
        $user = User::factory()->create(['account_type' => 'admin', 'status' => 'active']);
        $role = Role::firstOrCreate(['name' => $owner ? 'super-admin' : 'customer-agent'], ['label' => 'CRM staff']);
        $role->permissions()->syncWithoutDetaching(Permission::firstOrCreate(['name' => 'dashboard.view'], ['label' => 'Dashboard'])->id);
        $user->roles()->attach($role);

        return $user;
    }

    private function connect(string $label, string $account, string $folder, string $refresh): CrmMailbox
    {
        $mailbox = CrmMailbox::where('label', $label)->firstOrFail();
        $mailbox->update(['account_id' => $account, 'folder_id' => $folder, 'refresh_token' => $refresh]);

        return $mailbox;
    }

    private function conversation(CrmMailbox $mailbox): array
    {
        $conversation = CrmConversation::create([
            'channel' => 'email',
            'provider' => 'zoho_mail',
            'provider_conversation_id' => 'zoho:'.$mailbox->account_id.':90',
            'metadata' => ['mailbox' => $mailbox->address],
            'subject' => 'Itinerary request',
            'last_message_at' => now(),
        ]);
        $message = $conversation->messages()->create([
            'channel' => 'email',
            'direction' => 'inbound',
            'status' => 'received',
            'provider' => 'zoho_mail',
            'provider_message_id' => 'zoho:'.$mailbox->account_id.':99',
            'from_address' => 'guest@example.test',
            'to_address' => $mailbox->address,
            'body' => 'Please send my itinerary.',
            'metadata' => ['zoho_message_id' => '99'],
            'sent_at' => now(),
        ]);

        return [$conversation, $message];
    }
}
