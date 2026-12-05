<?php
namespace Tests\Feature;

use App\Models\{User, Role, Permission, CallCenterExtension, CrmTask};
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
        CallCenterExtension::create(['user_id' => $user->id, 'extension' => $extension, 'status' => $status, 'can_receive_calls' => true, 'sip_password' => str_repeat('a', 48)]);
        return $user;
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

    public function test_phone_credentials_are_encrypted_and_queue_excludes_away_staff(): void
    {
        $one = $this->agent('1002');
        $this->agent('1003', 'away');
        $this->assertNotSame(str_repeat('a', 48), $one->callExtension->getRawOriginal('sip_password'));
        $this->artisan('telephony:queue-config')->expectsOutputToContain('PJSIP/1002')->doesntExpectOutputToContain('PJSIP/1003')->assertSuccessful();
    }
}
