<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CrmChatFile;
use App\Models\CrmChatMessage;
use App\Models\CrmChatRoom;
use App\Services\Crm\ChatRouter;
use App\Support\InternationalPhone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class VisitorChatController extends Controller
{
    private const SESSION_KEY = 'visitor_chat_room';

    public function show(Request $request): JsonResponse
    {
        $filters = $request->validate(['cursor' => ['nullable', 'string', 'max:500']]);
        $room = $this->currentRoom($request);
        if (! $room) {
            return $this->respond(['room' => null, 'messages' => [], 'older_cursor' => null]);
        }

        $page = $room->messages()->with(['sender:id,name', 'files:id,message_id,name'])
            ->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate(50, ['*'], 'cursor', $filters['cursor'] ?? null);

        return $this->respond([
            'room' => $this->roomData($room),
            'messages' => $page->getCollection()->reverse()->values()->map(fn (CrmChatMessage $message) => $this->messageData($message)),
            'older_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    public function start(Request $request, ChatRouter $router): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^\+?[0-9 ().-]+$/D'],
            'phone_country' => ['nullable', 'string', Rule::in(array_keys(InternationalPhone::countries()))],
            'body' => ['required', 'string', 'max:4000'],
        ]);
        $phone = InternationalPhone::normalize($data['phone'], $data['phone_country'] ?? null);
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'Choose your country code and enter a valid phone number.']);
        }
        $room = $this->currentRoom($request);
        if ($room && $room->status !== 'closed') {
            return $this->respond(['room' => $this->roomData($room)]);
        }

        $room = DB::transaction(function () use ($data, $phone): CrmChatRoom {
            $room = CrmChatRoom::create([
                'name' => $data['name'],
                'kind' => 'customer',
                'is_private' => true,
                'status' => 'open',
                'guest_phone' => $phone,
            ]);
            $room->messages()->create(['body' => $data['body']]);

            return $room;
        });
        $request->session()->put(self::SESSION_KEY, $room->id);

        return $this->respond(['room' => $this->roomData($router->assign($room))], 201);
    }

    public function send(Request $request, CrmChatRoom $room): JsonResponse
    {
        $this->authorizeRoom($request, $room);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
            'client_id' => ['required', 'uuid'],
        ]);

        $message = DB::transaction(function () use ($room, $data): CrmChatMessage {
            $locked = CrmChatRoom::whereKey($room->id)->lockForUpdate()->firstOrFail();
            $existing = $locked->messages()->whereNull('sender_user_id')->where('client_id', $data['client_id'])->first();
            if ($existing) {
                return $existing;
            }
            abort_if($locked->status === 'closed', 409, 'This conversation is closed.');
            $message = $locked->messages()->create($data);
            $locked->touch();

            return $message;
        }, 3);

        return $this->respond(['message' => $this->messageData($message)], 201);
    }

    public function close(Request $request, CrmChatRoom $room, ChatRouter $router): JsonResponse
    {
        $this->authorizeRoom($request, $room);
        $room->update(['status' => 'closed']);
        $router->routeWaiting();

        return $this->respond(['room' => $this->roomData($room)]);
    }

    public function download(Request $request, CrmChatFile $file): StreamedResponse
    {
        $this->authorizeRoom($request, $file->message->room);

        return Storage::disk('local')->download($file->path, $file->name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function currentRoom(Request $request): ?CrmChatRoom
    {
        $id = $request->session()->get(self::SESSION_KEY);

        return $id ? CrmChatRoom::whereNotNull('guest_phone')->find($id) : null;
    }

    private function authorizeRoom(Request $request, CrmChatRoom $room): void
    {
        abort_unless($room->id === $request->session()->get(self::SESSION_KEY) && $room->getRawOriginal('guest_phone') !== null, 404);
    }

    private function roomData(CrmChatRoom $room): array
    {
        return [
            'id' => $room->id,
            'status' => $room->status === 'closed' ? 'closed' : ($room->assigned_user_id ? 'connected' : 'waiting'),
            'send_url' => route('visitor-chat.send', $room, absolute: false),
            'close_url' => route('visitor-chat.close', $room, absolute: false),
        ];
    }

    private function messageData(CrmChatMessage $message): array
    {
        return [
            'id' => $message->id,
            'body' => $message->body,
            'from_visitor' => $message->sender_user_id === null,
            'sender' => $message->sender ? Str::of($message->sender->name)->before(' ')->toString() : null,
            'sent_at' => $message->created_at->toIso8601String(),
            'files' => $message->files->map(fn (CrmChatFile $file) => [
                'name' => $file->name,
                'url' => route('visitor-chat.files', $file, absolute: false),
            ]),
        ];
    }

    private function respond(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'no-store']);
    }
}
