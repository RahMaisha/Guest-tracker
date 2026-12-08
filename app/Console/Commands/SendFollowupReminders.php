<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\User;
use App\Notifications\FollowupReminder;
use App\Services\PushNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Carbon\Carbon;

class SendFollowupReminders extends Command
{
    protected $signature = 'reminders:send-followups';
    protected $description = 'Send reminders for client follow-ups due tomorrow and today';

    public function handle(): void
    {
        $today    = Carbon::today();
        $tomorrow = Carbon::tomorrow();
        $pushService = new PushNotificationService();

        // Staff who should receive reminders — all active users (admin + frontdesk)
        $recipients = User::where('is_active', true)->get();

        if ($recipients->isEmpty()) {
            $this->warn('No active users found to notify.');
            return;
        }

        // ── Follow-ups due TOMORROW (1 day before) ──
        $dueTomorrow = Client::whereDate('followup_date', $tomorrow)
            ->whereNull('followup_completed_at')
            ->where('reminder_day_before_sent', false)
            ->get();

        foreach ($dueTomorrow as $client) {
            $this->notify($client, 'tomorrow', $recipients, $pushService, 'reminder_day_before_sent');
        }

        // ── Follow-ups due TODAY ──
        $dueToday = Client::whereDate('followup_date', $today)
            ->whereNull('followup_completed_at')
            ->where('reminder_due_today_sent', false)
            ->get();

        foreach ($dueToday as $client) {
            $this->notify($client, 'today', $recipients, $pushService, 'reminder_due_today_sent');
        }

        $total = $dueTomorrow->count() + $dueToday->count();
        $this->info("Done. {$total} reminder(s) processed for {$recipients->count()} recipient(s).");
    }

    /**
     * One guest's reminder, isolated.
     *
     * A throw from any single channel used to abort the whole run: the guests
     * after it were skipped, and the one that failed had already written its
     * bell notification without its "sent" flag — so the next cron tick
     * notified it again. Each guest is now independent, and the flag is only
     * set once the send actually came back clean.
     */
    private function notify(
        Client $client,
        string $urgency,
        $recipients,
        PushNotificationService $pushService,
        string $flag
    ): void {
        $label = $urgency === 'today' ? 'Follow-up Due Today' : 'Follow-up Tomorrow';
        $body  = $urgency === 'today'
            ? "{$client->name} — follow-up is due today"
            : "{$client->name} — follow-up due tomorrow";

        try {
            NotificationFacade::send($recipients, new FollowupReminder($client, $urgency));
            $pushService->sendToUsers($recipients, $label, $body, route('clients.show', $client->id));

            $client->update([$flag => true]);
            $this->info("Sent '{$urgency}' reminder for: {$client->name}");
        } catch (\Throwable $e) {
            // Left unflagged on purpose so the next run retries this one.
            $this->error("Reminder failed for {$client->name}: {$e->getMessage()}");
            report($e);
        }
    }
}
