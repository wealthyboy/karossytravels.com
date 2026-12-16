<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\CrmTicketRecord;
use App\Models\Ticket;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class TicketRecordController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['booking_id' => ['nullable', 'uuid'], 'product_type' => ['nullable', Rule::in(['flight', 'hotel'])]]);

        return CrmTicketRecord::with(['booking.order', 'creator:id,name'])->when($filters['booking_id'] ?? null, fn ($q, $id) => $q->where('booking_id', $id))->when($filters['product_type'] ?? null, fn ($q, $type) => $q->where('product_type', $type))->latest()->paginate(30);
    }

    public function supplierTickets()
    {
        return Ticket::with('booking.order')->latest()->paginate(30);
    }

    public function show(CrmTicketRecord $ticketRecord)
    {
        return $ticketRecord->load(['booking.order', 'creator:id,name']);
    }

    public function store(Request $request, AuditLogger $audit)
    {
        $data = $this->validated($request);
        $booking = Booking::findOrFail($data['booking_id']);
        abort_unless(in_array($booking->product_type, ['flight', 'hotel'], true), 422);
        $record = CrmTicketRecord::create([...$data, 'product_type' => $booking->product_type, 'created_by' => $request->user()->id]);
        $audit->record('ticket_record.created', 'Ticket or hotel voucher recorded in CRM.', $record, after: $record->toArray());

        return response()->json($record, 201);
    }

    public function update(Request $request, CrmTicketRecord $ticketRecord, AuditLogger $audit)
    {
        $data = $this->validated($request, $ticketRecord);
        abort_unless($data['booking_id'] === $ticketRecord->booking_id, 422, 'A ticket record cannot be moved to another booking.');
        $before = $ticketRecord->toArray();
        $ticketRecord->update($data);
        $audit->record('ticket_record.updated', 'CRM ticket record updated.', $ticketRecord, $before, $ticketRecord->fresh()->toArray());

        return $ticketRecord;
    }

    public function destroy(CrmTicketRecord $ticketRecord, AuditLogger $audit)
    {
        $audit->record('ticket_record.archived', 'CRM ticket record archived. Supplier booking unchanged.', $ticketRecord, before: $ticketRecord->toArray());
        $ticketRecord->delete();

        return response()->noContent();
    }

    private function validated(Request $request, ?CrmTicketRecord $record = null): array
    {
        return $request->validate(['booking_id' => ['required', 'uuid', 'exists:bookings,id'], 'reference' => ['required', 'string', 'max:100', Rule::unique('crm_ticket_records')->where('booking_id', $request->input('booking_id'))->ignore($record?->id)], 'traveller_name' => ['nullable', 'string', 'max:191'], 'status' => ['required', Rule::in(['recorded', 'verified', 'cancelled', 'refunded'])], 'internal_notes' => ['nullable', 'string', 'max:12000']]);
    }
}
