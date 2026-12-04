<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

final class TicketUpdate extends Mailable
{
    public function __construct(private string $ticket, private string $notice) {}

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address(config('mail.from.address'), 'Support Desk'), subject: 'Support Desk · Actualización de ticket');
    }

    public function headers(): Headers
    {
        return new Headers(messageId: $this->notice.'@support-desk.invalid');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ticket-update', text: 'mail.ticket-update-text', with: [
            'link' => rtrim(config('ticket_delivery.frontend'), '/').'/tickets/'.$this->ticket,
        ]);
    }
}
