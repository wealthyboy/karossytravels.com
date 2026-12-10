<?php
namespace Tests\Feature;

use App\Models\{User, Role, Permission, CallCenterExtension, CallCenterQueue, CrmTask};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CrmStaffRoutingTest extends TestCase
{
    use RefreshDatabase;

    private function agent(string $extension, string $status = 'available'): User
    {
        $role = Role::firstOrCreate(['name' => 'customer-agent'], ['label' => 'Customer service']);
        foreach (['dashboard.view', 'customers.manage'] as $name) {
            $role->permissions()->syncWithoutDetaching(Permission::firstOrCreate(['name' => $name], ['label' => $name])->id);
        }
        $user = User::factory()->create(['account_type' => 'admin', 'status' => 'active']);
        $user->roles()->attach($role);
        CallCenterExtension::create(['user_id' => $user->id, 'extension' => $extension, 'status' => $status, 'can_receive_calls' => true, 'sip_password' => str_repeat('a', 48), 'settings'=>['phone_connected'=>true,'phone_seen_at'=>now()->toIso8601String()]]);
        \App\Models\StaffSession::create(['user_id'=>$user->id,'session_hash'=>hash('sha256',$extension),'started_at'=>now(),'last_seen_at'=>now()]);
        return $user;
    }

    public function test_decline_disconnects_only_the_authenticated_agents_verified_call(): void
    {
        $agent = $this->agent('1002');
        $this->mock(\App\Services\Telephony\DisconnectCaller::class, function ($mock) {
            $mock->shouldReceive('disconnect')->once()->with('1002', '12345.67');
        });
        $this->actingAs($agent)->postJson('/crm/calls/decline', ['call_id'=>'12345.67','extension'=>'1003'])->assertNoContent();
        $this->postJson('/crm/calls/decline', ['call_id'=>"bad\r\nAction: Hangup"])->assertUnprocessable();
    }

    public function test_connected_available_owner_joins_call_queue_without_becoming_default_task_handler(): void
    {
        $owner = $this->agent('1001');
        $owner->roles()->sync([Role::firstOrCreate(['name'=>'super-admin'], ['label'=>'Owner'])->id]);
        $this->artisan('telephony:queue-config')->expectsOutputToContain('PJSIP/1001')->assertSuccessful();
        $this->assertFalse(app(\App\Services\Crm\AvailableStaff::class)->query()->whereKey($owner->id)->exists());
        config(['telephony.owner_username'=>'1001', 'telephony.owner_password'=>'test-only-owner-password']);
        $owner->callExtension->update(['sip_password'=>null]);
        $this->artisan('telephony:queue-config')->expectsOutputToContain('PJSIP/1001')->assertSuccessful();
        $owner->callExtension->update(['status'=>'offline']);
        $this->artisan('telephony:queue-config')->doesntExpectOutputToContain('PJSIP/1001')->assertSuccessful();
    }

    public function test_phone_is_available_across_crm_pages_without_exposing_another_agents_credentials(): void
    {
        $agent = $this->agent('1002');
        $agent->roles->first()->permissions()->syncWithoutDetaching(Permission::firstOrCreate(['name' => 'customers.view'], ['label' => 'View customers'])->id);
        $other = $this->agent('1003');
        $other->callExtension->update(['sip_password' => 'other-agents-private-password']);
        foreach (['/crm', '/crm/customers', '/crm/calls'] as $url) {
            $this->actingAs($agent)->get($url)->assertOk()
                ->assertSee('karossy-call-workspace.js', false)
                ->assertSee('data-global-answer', false)
                ->assertSee('data-global-end', false)
                ->assertSee('"username":"1002"', false)
                ->assertDontSee('other-agents-private-password', false);
        }
    }

    public function test_tasks_choose_available_staff_with_least_work_and_record_handler(): void
    {
        $busy = $this->agent('1002');
        $free = $this->agent('1003');
        $away = $this->agent('1004', 'away');
        CrmTask::create(['title' => 'Existing', 'assigned_user_id' => $busy->id, 'status' => 'open']);
        $this->actingAs($busy)->post('/crm/tasks', ['title' => 'Follow up', 'priority' => 'normal'])->assertRedirect();
        $this->assertDatabaseHas('crm_tasks', ['title' => 'Follow up', 'assigned_user_id' => $free->id, 'created_by_user_id' => $busy->id]);
        $this->assertDatabaseHas('crm_activities', ['assigned_user_id' => $free->id, 'actor_user_id' => $busy->id, 'subject' => 'Task assigned']);
        $this->post('/crm/tasks', ['title' => 'Away assignment', 'priority' => 'normal', 'assigned_user_id' => $away->id])->assertSessionHasErrors('assigned_user_id');
    }

    public function test_agents_cannot_manage_staff_or_change_another_agents_task(): void
    {
        $one = $this->agent('1002');
        $two = $this->agent('1003');
        $task = CrmTask::create(['title' => 'Private', 'assigned_user_id' => $two->id, 'status' => 'open']);
        $this->actingAs($one)->get('/crm/users')->assertForbidden();
        $this->put('/crm/tasks/'.$task->id, ['status' => 'completed'])->assertForbidden();
        $this->get('/crm/tasks')->assertOk()->assertDontSee('Private');
        $this->actingAs($two)->put('/crm/tasks/'.$task->id, ['status' => 'completed'])->assertRedirect();
        $this->assertNotNull($task->fresh()->completed_at);
    }

    public function test_super_user_has_all_permissions_and_staff_presence_is_private(): void
    {
        $owner=User::factory()->create(['account_type'=>'admin','status'=>'active']);
        $owner->roles()->attach(Role::create(['name'=>'super-admin','label'=>'Owner']));
        $this->assertTrue($owner->hasPermission('future.permission'));
        $agent=$this->agent('1002');
        $this->actingAs($agent)->postJson('/crm/presence',['active'=>true])->assertNoContent();
        $this->get('/crm/team')->assertForbidden();
        $this->actingAs($owner)->get('/crm/team')->assertOk()->assertSee($agent->email);
        \App\Models\StaffSession::where('user_id',$agent->id)->update(['last_seen_at'=>now()->subMinutes(2)]);
        $this->artisan('telephony:queue-config')->doesntExpectOutputToContain('PJSIP/1002')->assertSuccessful();
    }

    public function test_phone_credentials_are_encrypted_and_queue_excludes_away_staff(): void
    {
        $one = $this->agent('1002');
        $this->agent('1003', 'away');
        $two = $this->agent('1004');
        $this->assertNotSame(str_repeat('a', 48), $one->callExtension->getRawOriginal('sip_password'));
        \Illuminate\Support\Facades\Artisan::call('telephony:queue-config');
        $output=\Illuminate\Support\Facades\Artisan::output();
        foreach (['PJSIP/1002,0,Agent '.$one->id.',PJSIP/1002','ringinuse=no','autofill=yes','leavewhenempty=paused,invalid,unavailable'] as $setting) $this->assertStringContainsString($setting,$output);
        $this->assertStringContainsString('PJSIP/1004,0,Agent '.$two->id.',PJSIP/1004', $output);
        $this->assertStringNotContainsString('PJSIP/1003',$output);
    }
    public function test_phone_heartbeat_rejects_another_login_and_records_current_connection(): void
    {
        $one=$this->agent('1002'); $two=$this->agent('1003');
        $this->actingAs($one)->postJson('/crm/calls/phone-heartbeat',['extension'=>'1003','connected'=>true,'busy'=>false])->assertStatus(409);
        $this->postJson('/crm/calls/phone-heartbeat',['extension'=>'1002','connected'=>true,'busy'=>true])->assertOk();
        $this->assertTrue($one->callExtension->fresh()->settings['phone_busy']);
        $two->callExtension->update(['settings'=>['phone_connected'=>false,'phone_seen_at'=>now()->toIso8601String()]]);
        $this->getJson('/crm/calls/transfer-agents')->assertOk()->assertJsonFragment(['extension'=>'1003','state'=>'offline','available'=>false])->assertDontSee('sip_password');
        $this->artisan('telephony:queue-config')->doesntExpectOutputToContain('PJSIP/1003')->assertSuccessful();
        $two->callExtension->update(['settings'=>['phone_connected'=>true,'phone_busy'=>false,'phone_seen_at'=>now()->toIso8601String()]]);
        $this->getJson('/crm/calls/transfer-agents')->assertJsonFragment(['extension'=>'1003','state'=>'available','available'=>true]);
        $two->callExtension->update(['settings'=>['phone_connected'=>true,'phone_seen_at'=>now()->subMinutes(2)->toIso8601String()]]);
        $this->artisan('telephony:queue-config')->doesntExpectOutputToContain('PJSIP/1003')->assertSuccessful();
    }

    public function test_department_transfer_lists_only_free_signed_in_members_of_that_department(): void
    {
        $caller = $this->agent('1001');
        $free = $this->agent('1002');
        $busy = $this->agent('1003');
        $offline = $this->agent('1004');
        $this->agent('1005');
        $disabled = $this->agent('1006');

        $this->actingAs($caller)->getJson('/crm/calls/transfer-agents?include_departments=1')
            ->assertOk()->assertJsonPath('departments.0.department', 'Operations');
        $department = CallCenterQueue::where('department', 'Operations')->firstOrFail();
        $department->agents()->attach([$caller->id, $free->id, $busy->id, $offline->id]);
        $department->agents()->attach($disabled->id, ['is_active' => false]);
        $busy->callExtension->update(['settings' => [...$busy->callExtension->settings, 'phone_busy' => true]]);
        $offline->staffSessions()->update(['ended_at' => now()]);

        $this->getJson('/crm/calls/transfer-agents?department='.$department->id)->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.extension', '1002');
    }

    public function test_department_membership_can_be_changed_only_by_a_manager(): void
    {
        $manager = $this->agent('1001');
        $agent = $this->agent('1002');
        $this->actingAs($agent)->get('/crm/calls')->assertOk()->assertDontSee('Manage departments');
        $department = CallCenterQueue::where('department', 'Sales')->firstOrFail();
        $url = '/crm/calls/departments/'.$department->id;
        $this->putJson($url, ['staff' => [$agent->id]])->assertForbidden();

        $manager->roles()->attach(Role::firstOrCreate(['name' => 'super-admin'], ['label' => 'Owner']));
        $this->actingAs($manager)->get('/crm/calls')->assertOk()->assertSee('Manage departments');
        $customer = User::factory()->create();
        $this->putJson($url, ['staff' => [$customer->id]])->assertUnprocessable();
        $this->put($url, ['staff' => [$agent->id]])->assertRedirect();
        $this->assertTrue($department->agents()->whereKey($agent->id)->exists());
        $this->get('/crm/calls')->assertOk()->assertSee('Save Sales');
        $this->put($url, [])->assertRedirect();
        $this->assertFalse($department->agents()->exists());
    }
}
