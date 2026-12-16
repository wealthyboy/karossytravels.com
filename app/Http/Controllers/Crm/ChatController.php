<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmActivity;
use App\Models\CrmChatFile;
use App\Models\CrmChatRoom;
use App\Models\User;
use App\Services\Crm\AvailableStaff;
use App\Services\Crm\ChatAccess;
use App\Services\Crm\ChatRouter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ChatController extends Controller
{
    public function workspace()
    {
        return view('crm.chat.index');
    }

    public function presence(Request $request, ChatAccess $access)
    {
        abort_unless($access->staff($request->user()), 403);
        $available = app(AvailableStaff::class)->messagingQuery()->pluck('id');

        return User::where('account_type', 'admin')->where('status', 'active')->with(['staffSessions' => fn ($q) => $q->whereNull('ended_at')->where('last_seen_at', '>=', now()->subSeconds(90))->latest('last_seen_at')])->get(['id', 'name'])->map(fn ($user) => ['id' => $user->id, 'name' => $user->name, 'online' => $user->staffSessions->isNotEmpty(), 'available' => $available->contains($user->id)]);
    }

    public function index(Request $request, ChatAccess $access)
    {
        $user = $request->user();
        abort_unless($user->status === 'active', 403);
        $rooms = CrmChatRoom::query()->with('assignee:id,name')->withCount('messages');
        $rooms->where(function ($q) use ($access, $user) {
            $q->where('customer_user_id', $user->id);
            if ($access->staff($user)) {
                $q->orWhere(fn ($q) => $q->where('kind', 'staff')->where(fn ($q) => $q->where('is_private', false)->orWhereHas('members', fn ($q) => $q->where('users.id', $user->id))))
                    ->orWhere(fn ($q) => $q->where('kind', 'customer')->when(! $user->hasPermission('team.manage'), fn ($q) => $q->where('assigned_user_id', $user->id)));
            }
        });

        return $rooms->latest('updated_at')->paginate(30);
    }

    public function visitorInbox(Request $request, ChatAccess $access)
    {
        $user = $request->user();
        abort_unless($access->staff($user), 403);

        $rooms = CrmChatRoom::where('kind', 'customer')->where('status', 'open')
            ->whereNotNull('guest_phone')->where('assigned_user_id', $user->id)
            ->leftJoin('crm_chat_members as membership', function ($join) use ($user) {
                $join->on('membership.room_id', '=', 'crm_chat_rooms.id')->where('membership.user_id', $user->id);
            })
            ->select('crm_chat_rooms.id', 'crm_chat_rooms.name', 'membership.visitor_messages_read')
            ->withCount(['messages', 'messages as visitor_messages' => fn ($messages) => $messages->whereNull('sender_user_id')])
            ->latest('crm_chat_rooms.updated_at')->get()->map(fn (CrmChatRoom $room) => [
                'id' => $room->id,
                'name' => $room->name,
                'messages' => $room->messages_count,
                'visitor_messages' => $room->visitor_messages,
                'unread' => max(0, $room->visitor_messages - (int) $room->visitor_messages_read),
            ]);

        return response()->json(['rooms' => $rooms], 200, ['Cache-Control' => 'no-store']);
    }

    public function store(Request $request, ChatAccess $access, ChatRouter $router)
    {
        $user = $request->user();
        abort_unless($user->status === 'active', 403);
        $support = $request->routeIs('support.chat.*');
        if (! $support) {
            abort_unless($access->staff($user), 403);
        }
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'is_private' => ['sometimes', 'boolean'], 'members' => ['sometimes', 'array', 'max:100'], 'members.*' => ['integer', Rule::exists('users', 'id')->where('account_type', 'admin')->where('status', 'active')]]);
        $room = DB::transaction(function () use ($user, $support, $data) {
            $room = CrmChatRoom::create(['name' => $data['name'], 'kind' => $support ? 'customer' : 'staff', 'is_private' => $support || ($data['is_private'] ?? false), 'created_by' => $user->id, 'customer_user_id' => $support ? $user->id : null]);
            $room->members()->attach(array_unique([$user->id, ...($support ? [] : ($data['members'] ?? []))]));

            return $room;
        });
        if ($support) {
            $room = $router->assign($room);
        }

        return response()->json($room->load('assignee:id,name'), 201);
    }

    public function show(Request $request, CrmChatRoom $room, ChatAccess $access)
    {
        abort_unless($access->canRead($request->user(), $room), 403);

        $room->load(['members:id,name', 'assignee:id,name']);
        if ($access->staff($request->user()) && $room->kind === 'customer') {
            $room->makeVisible('guest_phone');
        }

        return $room;
    }

    public function messages(Request $request, CrmChatRoom $room, ChatAccess $access)
    {
        abort_unless($access->canRead($request->user(), $room), 403);
        $filters = $request->validate(['after' => ['nullable', 'date'], 'parent_id' => ['nullable', 'uuid'], 'q' => ['nullable', 'string', 'max:200'], 'latest' => ['sometimes', 'boolean']]);
        $direction = ($filters['latest'] ?? false) ? 'desc' : 'asc';

        return $room->messages()->with(['sender:id,name', 'files'])
            ->when($filters['after'] ?? null, fn ($q, $after) => $q->where('created_at', '>=', $after))
            ->when($filters['parent_id'] ?? null, fn ($q, $parent) => $q->where('parent_id', $parent))
            ->when($filters['q'] ?? null, fn ($q, $text) => $q->where('body', 'like', '%'.$text.'%'))
            ->orderBy('created_at', $direction)->orderBy('id', $direction)->paginate(50)
            ->withQueryString();
    }

    public function send(Request $request, CrmChatRoom $room, ChatAccess $access)
    {
        abort_unless($access->canRead($request->user(), $room), 403);
        abort_if($room->status === 'closed', 409, 'This conversation is closed.');
        $data = $request->validate(['body' => ['nullable', 'string', 'max:12000', 'required_without:files'], 'client_id' => ['required', 'uuid'], 'parent_id' => ['nullable', 'uuid', Rule::exists('crm_chat_messages', 'id')->where('room_id', $room->id)], 'files' => ['nullable', 'array', 'max:5'], 'files.*' => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,txt,csv,docx,xlsx']]);
        if (trim($data['body'] ?? '') === '' && ! $request->hasFile('files')) {
            throw ValidationException::withMessages(['body' => 'Write a message or attach a file.']);
        }
        $paths = [];
        try {
            $message = DB::transaction(function () use ($request, $room, $access, $data, &$paths) {
                $locked = CrmChatRoom::whereKey($room->id)->lockForUpdate()->firstOrFail();
                abort_unless($access->canRead($request->user(), $locked), 403);
                abort_if($locked->status === 'closed', 409, 'This conversation is closed.');
                $existing = $room->messages()->where('sender_user_id', $request->user()->id)->where('client_id', $data['client_id'])->first();
                if ($existing) {
                    return $existing;
                }
                $message = $room->messages()->create(['sender_user_id' => $request->user()->id, 'body' => $data['body'] ?? null, 'client_id' => $data['client_id'], 'parent_id' => $data['parent_id'] ?? null]);
                foreach ($request->file('files', []) as $file) {
                    $path = $file->store('crm-chat', 'local');
                    $paths[] = $path;
                    $message->files()->create(['path' => $path, 'name' => basename($file->getClientOriginalName()), 'mime' => $file->getMimeType(), 'size' => $file->getSize()]);
                }
                $room->touch();

                return $message;
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($paths);
            throw $error;
        }

        return response()->json($message->load(['sender:id,name', 'files']), 201);
    }

    public function read(Request $request, CrmChatRoom $room, ChatAccess $access)
    {
        $user = $request->user();
        abort_unless($access->canRead($user, $room), 403);
        $data = $request->validate(['visitor_messages' => ['sometimes', 'integer', 'min:0']]);

        DB::transaction(function () use ($room, $data, $user, $access) {
            $locked = CrmChatRoom::whereKey($room->id)->lockForUpdate()->firstOrFail();
            abort_unless($access->canRead($user, $locked), 403);
            $locked->members()->syncWithoutDetaching([$user->id => ['last_read_at' => now()]]);

            if (isset($data['visitor_messages']) && $locked->assigned_user_id === $user->id && $locked->getRawOriginal('guest_phone') !== null) {
                $read = min($data['visitor_messages'], $locked->messages()->whereNull('sender_user_id')->count());
                $locked->members()->wherePivot('visitor_messages_read', '<', $read)
                    ->updateExistingPivot($user->id, ['visitor_messages_read' => $read]);
            }
        }, 3);

        return response()->noContent();
    }

    public function members(Request $request, CrmChatRoom $room, ChatAccess $access)
    {
        abort_unless($access->staff($request->user()) && $access->canRead($request->user(), $room) && ($room->created_by === $request->user()->id || $request->user()->hasPermission('team.manage')), 403);
        abort_unless($room->kind === 'staff', 422);
        $data = $request->validate(['members' => ['required', 'array', 'min:1', 'max:100'], 'members.*' => ['integer', Rule::exists('users', 'id')->where('account_type', 'admin')->where('status', 'active')]]);
        $room->members()->syncWithoutDetaching($data['members']);

        return $room->load('members:id,name');
    }

    public function update(Request $request, CrmChatRoom $room, ChatAccess $access, ChatRouter $router)
    {
        abort_unless($access->staff($request->user()) && $access->canRead($request->user(), $room) && ($room->created_by === $request->user()->id || $room->assigned_user_id === $request->user()->id || $request->user()->hasPermission('team.manage')), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['open', 'closed'])]]);
        $room = DB::transaction(function () use ($room, $data, $request, $access) {
            $locked = CrmChatRoom::whereKey($room->id)->lockForUpdate()->firstOrFail();
            abort_unless($access->canRead($request->user(), $locked), 403);
            if ($locked->kind === 'customer' && $locked->status === 'closed' && $data['status'] === 'open') {
                $data['assigned_user_id'] = null;
            }
            $locked->update($data);

            return $locked;
        }, 3);
        if ($room->kind === 'customer') {
            $room = $router->assign($room);
        }

        return $room;
    }

    public function assign(Request $request, CrmChatRoom $room, ChatAccess $access)
    {
        abort_unless($access->staff($request->user()) && $request->user()->hasPermission('team.manage'), 403);
        abort_unless($room->kind === 'customer' && $room->status === 'open', 422);
        $eligible = app(AvailableStaff::class)->messagingQuery()->pluck('id')->all();
        $data = $request->validate(['assigned_user_id' => ['required', 'integer', Rule::in($eligible)]]);
        DB::transaction(function () use ($room, $data, $request) {
            $room = CrmChatRoom::whereKey($room->id)->lockForUpdate()->firstOrFail();
            $room->update($data);
            $room->members()->syncWithoutDetaching([$data['assigned_user_id']]);
            CrmActivity::create(['actor_user_id' => $request->user()->id, 'assigned_user_id' => $data['assigned_user_id'], 'type' => 'note', 'subject' => 'Customer chat reassigned', 'occurred_at' => now(), 'metadata' => ['room_id' => $room->id]]);
        });

        return $room->fresh()->load('assignee:id,name');
    }

    public function download(Request $request, CrmChatFile $file, ChatAccess $access)
    {
        abort_unless($access->canRead($request->user(), $file->message->room), 403);

        return Storage::disk('local')->download($file->path, $file->name, ['X-Content-Type-Options' => 'nosniff', 'Content-Type' => 'application/octet-stream']);
    }
}
