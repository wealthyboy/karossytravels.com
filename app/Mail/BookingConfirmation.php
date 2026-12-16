<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class BookingConfirmation extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly Booking $booking,
    ) {
        $mailbox = config('zoho.mail.booking_copy_to');
        $customerEmail = data_get($order->customer, 'email', '');
        if ($booking->source === 'website' && filter_var($mailbox, FILTER_VALIDATE_EMAIL)
            && strcasecmp($mailbox, (string) $customerEmail) !== 0) {
            $this->bcc($mailbox);
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->booking->status === 'confirmed' ? 'Booking confirmed' : 'Booking received')." — {$this->order->reference}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.booking-confirmation',
        );
    }
}
