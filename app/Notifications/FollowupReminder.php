<?php

namespace App\Notifications;

use App\Models\Client;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Contracts\Queue\ShouldQueue;

class FollowupReminder extends Notification
{
    use Queueable;

    protected Client $client;
    protected string $urgency; // 'tomorrow' or 'today'

    public function __construct(Client $client, string $urgency)
    {
        $this->client = $client;
        $this->urgency = $urgency;
    }

    /**
     * Channels this notification will be sent through.
     * 'database' = bell icon dropdown
     * 'mail'     = email
     *
     * Mail is only attempted when a real mailer is configured. The office runs
     * on MAIL_MAILER=log and does not use staff email accounts, so the mail
     * channel wrote a full HTML message into the log on every reminder and
     * reached nobody. It also sat after the database channel and before the
     * "already sent" flag was saved, so a future SMTP failure would have
     * aborted the run and re-notified the same guest on the next cron tick.
     *
     * Set MAIL_MAILER to a real transport and this switches itself back on.
     */
    public function via($notifiable): array
    {
        return config('mail.default') === 'log'
            ? ['database']
            : ['database', 'mail'];
    }

    /**
     * Data stored in the notifications table (used by bell icon dropdown).
     */
    public function toDatabase($notifiable): array
    {
        return [
            'client_id'   => $this->client->id,
            'client_name' => $this->client->name,
            'followup_date' => $this->client->followup_date->format('Y-m-d'),
            'urgency'     => $this->urgency, // tomorrow | today
            'message'     => $this->urgency === 'today'
                ? "Follow-up with {$this->client->name} is due today"
                : "Follow-up with {$this->client->name} is due tomorrow",
            'url'         => route('clients.show', $this->client->id),
        ];
    }

    /**
     * Email version of the notification.
     */
    public function toMail($notifiable): MailMessage
    {
        $label = $this->urgency === 'today' ? 'Today' : 'Tomorrow';

        return (new MailMessage)
            ->subject("Follow-up Reminder: {$this->client->name} — {$label}")
            ->view('emails.followup-reminder', [
                'client'  => $this->client,
                'urgency' => $this->urgency,
                'notifiable' => $notifiable,
            ]);
    }

    /**
     * Array representation (used internally / for queues).
     */
    public function toArray($notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
