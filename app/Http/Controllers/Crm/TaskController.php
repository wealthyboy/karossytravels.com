<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmTask;
use App\Models\CrmActivity;
use App\Services\Crm\AvailableStaff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class TaskController extends Controller
{
    public function index(Request $request, AvailableStaff $staff)
    {
        return view('crm.tasks.index', [
            'tasks' => CrmTask::with(['assignee', 'creator'])->when(! $request->user()->hasPermission('team.manage'), fn ($q) => $q->where('assigned_user_id', $request->user()->id))->latest()->paginate(25),
            'agents' => $staff->query()->orderBy('name')->get(),
        ]);
    }
    public function store(Request $request, AvailableStaff $staff)
    {
        $ids = $staff->query()->pluck('id')->all();
        $data = $request->validate(['title' => ['required', 'string', 'max:191'], 'description' => ['nullable', 'string', 'max:5000'],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])], 'due_at' => ['nullable', 'date'],
            'assigned_user_id' => ['nullable', 'integer', Rule::in($ids)]]);
        $assignee = $data['assigned_user_id'] ?? $staff->query()->withCount(['assignedCrmTasks as workload' => fn ($q) => $q->whereNotIn('status', ['completed', 'cancelled'])])->orderBy('workload')->orderBy('id')->first()?->id;
        DB::transaction(function () use ($data, $assignee, $request) {
            $task = CrmTask::create([...$data, 'assigned_user_id' => $assignee, 'created_by_user_id' => $request->user()->id, 'status' => 'open']);
            CrmActivity::create(['actor_user_id' => $request->user()->id, 'assigned_user_id' => $assignee, 'type' => 'note',
                'subject' => 'Task assigned', 'body' => $task->title, 'metadata' => ['task_id' => $task->id], 'occurred_at' => now()]);
        });
        return back()->with('success', $assignee ? 'Task assigned.' : 'Task saved unassigned. No staff are available.');
    }
    public function update(Request $request, CrmTask $task)
    {
        abort_unless($request->user()->hasPermission('team.manage') || $task->assigned_user_id === $request->user()->id, 403);
        $data = $request->validate(['status' => ['required', Rule::in(['open', 'in_progress', 'completed'])]]);
        DB::transaction(function () use ($request, $task, $data) {
            $task->update([...$data, 'completed_at' => $data['status'] === 'completed' ? now() : null]);
            CrmActivity::create(['actor_user_id' => $request->user()->id, 'assigned_user_id' => $task->assigned_user_id,
                'type' => 'note', 'subject' => 'Task '.$data['status'], 'body' => $task->title, 'metadata' => ['task_id' => $task->id], 'occurred_at' => now()]);
        });
        return back()->with('success', 'Task updated.');
    }
}
