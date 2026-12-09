<?php

namespace App\Notifications;

use App\Models\Alert;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/** A push notification on the installed app (phone or computer) for a new critical or warning alert. */
class AlertPushed extends Notification
{
    public function __construct(public Alert $alert) {}

    /** @return list<class-string> */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $critical = $this->alert->severity === 'critical';

        return (new WebPushMessage)
            ->title(($critical ? '🔴 ' : '🟠 ').'MailBosun: '.($critical ? 'critical alert' : 'warning'))
            ->body($this->alert->title.($this->alert->action_taken ? ' — '.$this->alert->action_taken : ''))
            ->icon('/icons/icon-192.png')
            ->badge('/icons/badge-96.png')
            ->tag('alert-'.$this->alert->id)
            ->requireInteraction($critical)
            ->data(['url' => url('/alerts')]);
    }
}
