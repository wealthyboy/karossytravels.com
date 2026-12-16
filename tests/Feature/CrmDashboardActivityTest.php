<?php

namespace Tests\Feature;

use App\Models\{Booking, CallCenterCall, CrmConversation, CrmMessage, CrmTask, Order, Role, User};
use App\Services\Crm\DashboardActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CrmDashboardActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_replaces_setup_progress_with_all_four_activity_types(): void
    {
        $owner = User::factory()->create(['account_type' => 'admin', 'status' => 'active']);
        $owner->roles()->attach(Role::create(['name' => 'super-admin', 'label' => 'Owner']));
        $order = Order::create(['reference' => 'KAR-RECENT', 'channel' => 'consumer', 'status' => 'confirmed', 'currency' => 'NGN', 'total_minor' => 100]);
        Booking::create(['order_id' => $order->id, 'product_type' => 'flight', 'provider' => 'test', 'status' => 'confirmed']);
        $conversation = CrmConversation::create(['channel' => 'email']);
        CrmMessage::create(['conversation_id' => $conversation->id, 'channel' => 'email', 'direction' => 'inbound', 'status' => 'received', 'subject' => 'Flight enquiry email', 'from_address' => 'traveller@example.test']);
        CallCenterCall::create(['direction' => 'inbound', 'status' => 'completed', 'caller_name' => 'Recent caller']);
        CrmTask::create(['title' => 'Prepare customer quote', 'assigned_user_id' => $owner->id]);

        $this->actingAs($owner)->get('/crm')->assertOk()
            ->assertDontSee('CRM setup progress')->assertDontSee('Connect live booking sources')
            ->assertSee('Recent activity')->assertSee('Bookings')->assertSee('Emails')->assertSee('Calls')->assertSee('Tasks')
            ->assertSee('KAR-RECENT')->assertSee('Flight enquiry email')->assertSee('Recent caller')->assertSee('Prepare customer quote');
    }

    public function test_activity_is_bounded_ordered_and_keeps_other_staff_tasks_private(): void
    {
        $agent = User::factory()->create();
        $other = User::factory()->create();
        CrmTask::create(['title' => 'Private task', 'assigned_user_id' => $other->id]);
        foreach (range(1, 6) as $i) {
            CrmTask::create(['title' => 'Task '.$i, 'assigned_user_id' => $agent->id, 'updated_at' => now()->subMinutes(7 - $i)]);
        }
        $groups = app(DashboardActivity::class)->forUser($agent);
        $this->assertFalse($groups[0]['allowed']);
        $this->assertSame(['Task 6', 'Task 5', 'Task 4', 'Task 3'], $groups[3]['items']->pluck('title')->all());
        $this->assertCount(0, $groups[1]['items']);
    }
    public function test_greeting_and_date_follow_lagos_time(): void
    {
        $owner = User::factory()->create(['account_type' => 'admin', 'status' => 'active']);
        $owner->roles()->attach(Role::create(['name' => 'super-admin', 'label' => 'Owner']));
        foreach (['2026-12-06 08:00:00' => 'Good morning', '2026-12-06 15:45:00' => 'Good afternoon', '2026-12-06 18:00:00' => 'Good evening'] as $utc => $greeting) {
            $this->travelTo(\Illuminate\Support\Carbon::parse($utc, 'UTC'));
            $this->actingAs($owner)->get('/crm')->assertOk()->assertSee($greeting);
        }
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-06 23:30:00', 'UTC'));
        $this->get('/crm')->assertSee('Monday, December 7');
        $this->travelBack();
    }

}
