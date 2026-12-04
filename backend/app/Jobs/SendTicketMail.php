<?php

namespace App\Jobs;

use App\Mail\TicketUpdate;
use App\Models\User;
use App\Services\Notifications\TicketInbox;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

final class SendTicketMail implements ShouldQueue
{
    public int $tries = 4;

    public int $timeout = 20;

    public array $backoff = [5, 30, 120];

    public function __construct(public int $userId, public string $notificationId) {}

    public function handle(TicketInbox $inbox): void
    {
        if (! config('ticket_delivery.mail')) {
            return;
        }
        $user = User::where('is_active', true)->find($this->userId);
        $notice = $user ? $inbox->visible($user)->find($this->notificationId) : null;
        if ($notice && empty($notice->data['mail_sent_at'])) {
            // Development is pinned to the loopback sink, independent of the global SMTP configuration.
            $mailer = match (app()->environment()) {
                'testing' => 'array',
                'production' => config('mail.default'),
                default => 'ticket-mailpit',
            };
            if (app()->isProduction() && config("mail.mailers.{$mailer}.transport") !== 'smtp') {
                throw new \RuntimeException('Ticket delivery requires an SMTP mailer in production.');
            }
            try {
                $sent = Mail::mailer($mailer)->to($user->email)->send(new TicketUpdate($notice->data['public_id'], $notice->id));
            } catch (\Exception) {
                // SMTP diagnostics can include the envelope address or remote server replies.
                throw new \RuntimeException('Ticket mail delivery failed. Check the configured SMTP service.');
            }
            if ($sent === null) {
                throw new \RuntimeException('Ticket mail dispatch was cancelled.');
            }
            $notice->forceFill(['data' => $notice->data + ['mail_sent_at' => now()->toIso8601String()]])->saveOrFail();
        }
    }
}
