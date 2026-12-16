@extends('layouts.crm')
@section('title', 'Tasks')
@section('content')
<header class="mb-4"><h1>Tasks</h1><p>Assigned work and progress.</p></header>
@if(auth()->user()->hasPermission('customers.manage'))
<section class="crm-card p-4 mb-4"><h2>Create task</h2>
<form method="post" action="{{ route('crm.tasks.store') }}" class="row g-3">@csrf
<label class="col-md-6">Task<input class="form-control" name="title" required maxlength="191"></label>
<label class="col-md-6">Assign to<select class="form-select" name="assigned_user_id"><option value="">Automatically assign to available staff</option>@foreach($agents as $agent)<option value="{{ $agent->id }}">{{ $agent->name }}</option>@endforeach</select></label>
<label class="col-md-6">Priority<select class="form-select" name="priority">@foreach(['normal','low','high','urgent'] as $priority)<option>{{ $priority }}</option>@endforeach</select></label>
<label class="col-md-6">Due<input class="form-control" name="due_at" type="datetime-local"></label>
<label class="col-12">Details<textarea name="description" class="form-control" maxlength="5000"></textarea></label>
<div><button class="crm-button">Save task</button></div></form></section>
@endif
<section class="crm-card p-4"><h2>{{ auth()->user()->hasPermission('team.manage') ? 'Team tasks' : 'My tasks' }}</h2>
@forelse($tasks as $task)<article class="border-bottom py-3"><h3 class="h5">{{ $task->title }}</h3><p>{{ $task->description }}</p>
<p>Handler: {{ $task->assignee?->name ?? 'Unassigned' }} · Created by {{ $task->creator?->name ?? 'System' }} · {{ $task->priority }}</p>
<form method="post" action="{{ route('crm.tasks.update', $task) }}" class="d-flex gap-2">@csrf @method('PUT')<select name="status" class="form-select">@foreach(['open','in_progress','completed'] as $status)<option value="{{ $status }}" @selected($task->status === $status)>{{ ucfirst(str_replace('_',' ',$status)) }}</option>@endforeach</select><button class="crm-button">Update</button></form>
</article>@empty<p>No tasks assigned.</p>@endforelse
{{ $tasks->links() }}</section>
@endsection
