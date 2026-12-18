<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The welcome email, once per user right after sign-up (SendWelcomeEmail).
 * Transactional: it doesn't depend on a notification preference.
 */
class WelcomeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string|null  $trialPlan  the plan of the card-free trial that just started
     */
    public function __construct(public ?string $trialPlan = null, public int $trialDays = 0)
    {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = (string) config('app.name');
        $name = str((string) ($notifiable->name ?? ''))->before(' ')->limit(40);

        $mail = (new MailMessage)
            ->subject(__('Welcome to :app', ['app' => $app]))
            ->greeting(__('Hi :name,', ['name' => $name]))
            ->line(__(':app helps you plan, write, approve and publish your social media posts from one calendar.', ['app' => $app]));

        if ($this->trialPlan !== null && $this->trialDays > 0) {
            $mail->line(__('Your workspace is on the :plan plan for :days days, free and without a card.', [
                'plan' => ucfirst($this->trialPlan),
                'days' => $this->trialDays,
            ]));
        }

        return $mail
            ->line(__('Your dashboard has a short checklist to get you going: name your workspace, connect a channel, add your brand voice, write your first post with the AI assistant and invite a teammate.'))
            ->action(__('Open the getting-started checklist'), route('dashboard'))
            ->line(__('Compare plans any time: :url', ['url' => route('pricing')]))
            ->salutation(__('— The :app team', ['app' => $app]));
    }
}
