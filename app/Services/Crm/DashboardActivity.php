<?php

namespace App\Services\Crm;

use App\Models\{Booking, CallCenterCall, CrmMessage, CrmTask, User};
use Illuminate\Support\Collection;

final class DashboardActivity
{
    public function forUser(User $user): array
    {
        $bookings = $user->hasPermission('bookings.view')
            ? Booking::with(['order.customerProfile', 'assignedAgent'])->latest('updated_at')->limit(4)->get()
            : collect();

        return [
            $this->group('Bookings', 'bi-calendar2-check', route('crm.bookings.index'), $bookings->map(fn ($booking) => [
                'title' => $booking->provider_locator ?: $booking->order?->reference ?: 'Booking',
                'detail' => ($booking->order?->customerProfile?->full_name ?: 'Guest booking').' · '.($booking->assignedAgent?->name ?: 'Unassigned'),
                'status' => $booking->status,
                'at' => $booking->updated_at,
                'url' => route('crm.bookings.show', $booking),
            ]), $user->hasPermission('bookings.view')),
            $this->group('Emails', 'bi-envelope', route('crm.inbox.index'), CrmMessage::with(['customer', 'sender', 'conversation.assignee'])->where('channel', 'email')->latest('updated_at')->limit(4)->get()->map(fn ($message) => [
                'title' => $message->subject ?: 'Email conversation',
                'detail' => ($message->direction === 'inbound' ? 'Received from ' : 'Sent to ').($message->direction === 'inbound' ? $message->from_address : $message->to_address),
                'status' => $message->status,
                'at' => $message->updated_at,
                'url' => route('crm.inbox.index', ['channel' => 'email']),
            ])),
            $this->group('Calls', 'bi-telephone', route('crm.calls.index'), CallCenterCall::with(['customer', 'agent'])->latest('updated_at')->limit(4)->get()->map(fn ($call) => [
                'title' => $call->customer?->full_name ?: $call->caller_name ?: $call->phone_number ?: 'Unknown caller',
                'detail' => ucfirst($call->direction).' · '.($call->agent?->name ?: 'Unassigned'),
                'status' => $call->status,
                'at' => $call->updated_at,
                'url' => route('crm.calls.index'),
            ])),
            $this->group('Tasks', 'bi-list-check', route('crm.tasks.index'), CrmTask::with('assignee')
                ->when(! $user->hasPermission('team.manage'), fn ($query) => $query->where('assigned_user_id', $user->id))
                ->latest('updated_at')->limit(4)->get()->map(fn ($task) => [
                    'title' => $task->title,
                    'detail' => $task->assignee?->name ?: 'Unassigned',
                    'status' => $task->status,
                    'at' => $task->updated_at,
                    'url' => route('crm.tasks.index'),
                ])),
        ];
    }

    private function group(string $title, string $icon, string $url, Collection $items, bool $allowed = true): array
    {
        return compact('title', 'icon', 'url', 'items', 'allowed');
    }
}
