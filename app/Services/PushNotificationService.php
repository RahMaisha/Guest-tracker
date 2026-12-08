<?php

namespace App\Services;

use App\Models\User;
use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;
use Illuminate\Support\Facades\Log;

/**
 * Browser push, which is optional infrastructure.
 *
 * Two things have to be in place before a push can be sent: the
 * minishlink/web-push package, and a VAPID key pair. Neither is currently
 * installed or configured, and this class used to build a WebPush instance
 * straight from its constructor — so simply creating the service threw a fatal
 * "class not found".
 *
 * SendFollowupReminders constructs it on its first line, which meant the
 * reminder cron died before writing a single notification. Every follow-up
 * reminder the app believed it was sending reached nobody, through any channel.
 *
 * The service now reports whether it is usable and no-ops when it is not, so
 * the bell notification — the channel that actually works in this office —
 * still goes out.
 *
 * To enable push:
 *   composer require minishlink/web-push
 *   php -r "require 'vendor/autoload.php'; print_r(\Minishlink\WebPush\VAPID::createVapidKeys());"
 *   add VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY to .env
 */
class PushNotificationService
{
    protected ?WebPush $webPush = null;

    private bool $enabled;

    public function __construct()
    {
        $this->enabled = self::isConfigured();

        if ($this->enabled) {
            $this->webPush = new WebPush([
                'VAPID' => [
                    'subject'    => config('app.url'),
                    'publicKey'  => config('services.vapid.public_key'),
                    'privateKey' => config('services.vapid.private_key'),
                ],
            ]);
        }
    }

    /** Whether push can actually be delivered right now. */
    public static function isConfigured(): bool
    {
        return class_exists(WebPush::class)
            && filled(config('services.vapid.public_key'))
            && filled(config('services.vapid.private_key'));
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Send a push notification to a single user across all their subscribed devices.
     */
    public function sendToUser(User $user, string $title, string $body, string $url = '/'): void
    {
        if (! $this->enabled) {
            return;
        }

        foreach ($user->pushSubscriptions as $sub) {
            $subscription = Subscription::create([
                'endpoint'        => $sub->endpoint,
                'publicKey'       => $sub->public_key,
                'authToken'       => $sub->auth_token,
                'contentEncoding' => $sub->content_encoding ?? 'aesgcm',
            ]);

            $payload = json_encode([
                'title' => $title,
                'body'  => $body,
                'url'   => $url,
                'icon'  => '/icon-192.png',
            ]);

            $this->webPush->queueNotification($subscription, $payload);
        }
    }

    /**
     * Send to multiple users at once, then flush the queue.
     */
    public function sendToUsers(iterable $users, string $title, string $body, string $url = '/'): void
    {
        if (! $this->enabled) {
            return;
        }

        foreach ($users as $user) {
            $this->sendToUser($user, $title, $body, $url);
        }

        $this->flush();
    }

    /**
     * Actually dispatch all queued push notifications.
     */
    public function flush(): void
    {
        if (! $this->enabled) {
            return;
        }

        foreach ($this->webPush->flush() as $report) {
            $endpoint = $report->getRequest()->getUri()->__toString();

            if (! $report->isSuccess()) {
                Log::warning('Push notification failed', [
                    'endpoint' => $endpoint,
                    'reason'   => $report->getReason(),
                ]);

                // Clean up expired/invalid subscriptions
                if ($report->isSubscriptionExpired()) {
                    \App\Models\PushSubscription::where('endpoint', $endpoint)->delete();
                }
            }
        }
    }
}
