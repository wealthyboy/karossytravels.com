<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CallCenterCall;
use App\Models\CallCenterExtension;
use App\Models\CallCenterQueue;
use App\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class CallCenterController extends Controller
{
    public function index(Request $request): View
    {
        $extension = $this->extensionFor($request);
        $this->ensureQueues();
        $todayCalls = CallCenterCall::query()->whereDate('started_at', today());
        $answered = (clone $todayCalls)->whereIn('status', ['answered', 'completed'])->count();
        $total = (clone $todayCalls)->count();
        $canManageDepartments = $request->user()->hasPermission('team.manage');

        return view('crm.calls.index', [
            'extension' => $extension,
            'queues' => CallCenterQueue::query()
                ->when($canManageDepartments, fn ($query) => $query->with(['agents' => fn ($agents) => $agents->wherePivot('is_active', true)]))
                ->withCount(['calls as waiting_calls_count' => fn ($query) => $query->where('status', 'queued')])->orderBy('name')->get(),
            'departmentStaff' => $canManageDepartments ? $this->staffExtensions()->get()->filter(
                fn (CallCenterExtension $extension) => preg_match('/^[0-9]{4,6}$/D', $extension->extension)
            )->sortBy('user.name') : collect(),
            'canManageDepartments' => $canManageDepartments,
            'todayCallCount' => $total,
            'waitingCount' => CallCenterCall::query()->where('status', 'queued')->count(),
            'answeredRate' => $total ? round(($answered / $total) * 100) : null,
            'averageWait' => (int) CallCenterCall::query()->whereDate('started_at', today())->whereNotNull('answered_at')->avg('duration_seconds'),
            'recentCalls' => CallCenterCall::query()->with(['customer', 'agent', 'queue'])->latest('started_at')->limit(10)->get(),
            'customers' => Customer::query()->orderBy('first_name')->limit(100)->get(['id', 'first_name', 'last_name', 'email', 'phone']),
        ]);
    }

    public function updateStatus(Request $request): RedirectResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:available,away,dnd,offline']]);
        $this->extensionFor($request)->update(['status' => $validated['status']]);

        return back()->with('success', 'Call availability updated.');
    }

    public function phoneHeartbeat(Request $request)
    {
        abort_unless($request->user()->isAdmin() && $request->user()->status === 'active', 403);
        $data = $request->validate(['extension' => ['required', 'string'], 'connected' => ['required', 'boolean'], 'busy' => ['required', 'boolean']]);
        $extension = $this->extensionFor($request);
        if ($extension->extension !== $data['extension']) {
            return response()->json(['message' => 'Your login changed in another tab. Reload this page to reconnect the correct phone.'], 409);
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($extension, $data) {
            $locked = CallCenterExtension::whereKey($extension->id)->lockForUpdate()->firstOrFail();
            $locked->update(['settings' => [...($locked->settings ?? []), 'phone_connected' => $data['connected'], 'phone_busy' => $data['busy'], 'phone_seen_at' => now()->toIso8601String()]]);
        });
        app(TeamController::class)->heartbeat($request->merge(['active' => false]));
        return response()->json(['extension' => $extension->extension, 'status' => $extension->status]);
    }

    public function declineCaller(Request $request, \App\Services\Telephony\DisconnectCaller $calls)
    {
        abort_unless($request->user()->isAdmin() && $request->user()->status === 'active', 403);
        $data = $request->validate(['call_id'=>['required','string','regex:/^[0-9]+\\.[0-9]+$/D']]);
        try {
            $calls->disconnect($this->extensionFor($request)->extension, $data['call_id']);
        } catch (\RuntimeException $error) {
            return response()->json(['message'=>$error->getMessage()], 409);
        }
        return response()->noContent();
    }

    public function transferAgents(Request $request)
    {
        abort_unless($request->user()->isAdmin() && $request->user()->status === 'active', 403);
        $data = $request->validate(['department' => ['sometimes', 'required', 'uuid']]);
        $department = $data['department'] ?? null;
        $agents = $this->staffExtensions()->where('user_id', '!=', $request->user()->id)
            ->when($department, fn ($query) => $query
                ->whereHas('user.callCenterQueues', fn ($queues) => $queues
                    ->where('call_center_queues.id', $department)
                    ->where('call_center_queues.is_active', true)
                    ->where('call_center_queue_user.is_active', true))
                ->whereHas('user.staffSessions', fn ($sessions) => $sessions
                    ->whereNull('ended_at')->where('last_seen_at', '>=', now()->subSeconds(90))))
            ->orderBy('extension')
            ->get()->filter(fn ($extension) => preg_match('/^[0-9]{4,6}$/D', $extension->extension))
            ->map(function ($extension) {
                $settings = $extension->settings ?? [];
                $online = ($settings['phone_connected'] ?? false) && isset($settings['phone_seen_at']) && \Carbon\Carbon::parse($settings['phone_seen_at'])->gte(now()->subSeconds(90));
                return ['name' => $extension->user->name, 'extension' => $extension->extension,
                    'state' => !$online ? 'offline' : (($settings['phone_busy'] ?? false) ? 'busy' : $extension->status),
                    'available' => $online && !($settings['phone_busy'] ?? false) && $extension->status === 'available'];
            });

        if ($department) {
            return response()->json($agents->where('available', true)->values());
        }
        if ($request->boolean('include_departments')) {
            $this->ensureQueues();
            $departments = CallCenterQueue::query()->where('is_active', true)->whereNotNull('department')
                ->orderBy('department')->get(['id', 'department']);

            return response()->json(['agents' => $agents->values(), 'departments' => $departments]);
        }

        return response()->json($agents->values());
    }

    public function updateDepartment(Request $request, CallCenterQueue $queue): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() && $request->user()->status === 'active', 403);
        abort_unless($queue->is_active && $queue->department, 404);
        $staff = $this->staffExtensions()->without('user')->get(['user_id', 'extension'])->filter(
            fn (CallCenterExtension $extension) => preg_match('/^[0-9]{4,6}$/D', $extension->extension)
        )->pluck('user_id');
        $data = $request->validate([
            'staff' => ['sometimes', 'array'],
            'staff.*' => ['required', 'integer', 'distinct', Rule::in($staff)],
        ]);

        DB::transaction(function () use ($queue, $data) {
            $locked = CallCenterQueue::query()->lockForUpdate()->findOrFail($queue->id);
            $locked->agents()->syncWithPivotValues($data['staff'] ?? [], ['is_active' => true]);
        });

        return redirect()->to(route('crm.calls.index').'#call-departments')->with('success', 'Department staff updated.');
    }

    private function staffExtensions(): Builder
    {
        return CallCenterExtension::query()->with('user')->where('can_receive_calls', true)
            ->whereHas('user', fn ($query) => $query->where('status', 'active')->where('account_type', 'admin'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'direction' => ['required', 'in:inbound,outbound'],
            'phone_number' => ['required', 'string', 'max:50'],
            'customer_id' => ['nullable', 'uuid', 'exists:customers,id'],
            'outcome' => ['required', 'in:answered,follow_up,voicemail,no_answer,wrong_number,other'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        CallCenterCall::create([
            ...$validated,
            'agent_user_id' => $request->user()->id,
            'status' => 'completed',
            'started_at' => now(),
            'answered_at' => now(),
            'ended_at' => now(),
            'duration_seconds' => 0,
        ]);

        return back()->with('success', 'Call logged against the CRM record.');
    }

    private function extensionFor(Request $request): CallCenterExtension
    {
        return CallCenterExtension::firstOrCreate(
            ['user_id' => $request->user()->id],
            ['extension' => 'K'.str_pad((string) $request->user()->id, 4, '0', STR_PAD_LEFT), 'status' => 'offline'],
        );
    }

    private function ensureQueues(): void
    {
        foreach ([
            ['name' => 'Sales enquiries', 'slug' => 'sales-enquiries', 'department' => 'Sales'],
            ['name' => 'Booking support', 'slug' => 'booking-support', 'department' => 'Operations'],
            ['name' => 'Customer care', 'slug' => 'customer-care', 'department' => 'Support'],
        ] as $queue) {
            CallCenterQueue::firstOrCreate(['slug' => $queue['slug']], $queue);
        }
    }
}
