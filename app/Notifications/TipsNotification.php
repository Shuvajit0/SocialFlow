<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Http\Controllers\EmailUnsubscribeController;
use App\Services\Onboarding\Onboarding;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/**
 * The one-time tips email on day 3 of the trial (onboarding:send-tips): tips
 * for the checklist steps that aren't done yet. Optional mail: the "Tips"
 * preference turns it off, and it carries an unsubscribe link (also as a
 * one-click List-Unsubscribe header).
 */
class TipsNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<int, string>  $remaining  onboarding steps not done yet (Onboarding::STEPS)
     * @param  string|null  $trialEndsAt  ISO 8601
     */
    public function __construct(
        public string $workspaceName,
        public array $remaining,
        public ?string $trialEndsAt = null,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * @return array<string, string>
     */
    public static function stepTips(): array
    {
        return [
            Onboarding::WORKSPACE => __('Name your workspace and set your timezone, so scheduled times match your day.'),
            Onboarding::CHANNEL => __('Connect your first channel on the Channels page.'),
            Onboarding::BRAND => __('Add a brand profile (voice, audience, do and don\'t): the AI assistant then writes in your style.'),
            Onboarding::POST => __('Write your first post: give the AI assistant a one-line brief and edit its draft.'),
            Onboarding::INVITE => __('Invite a teammate, or a client who approves posts before they go out.'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = (string) config('app.name');
        $userId = (int) $notifiable->getKey();
        $unsubscribe = EmailUnsubscribeController::url($userId, NotificationType::Tips);
        $oneClick = EmailUnsubscribeController::oneClickUrl($userId, NotificationType::Tips);
        $stepTips = self::stepTips();

        $mail = (new MailMessage)
            ->subject(__('3 tips to get more out of :app', ['app' => $app]))
            ->greeting(__('Hi :name,', ['name' => str((string) ($notifiable->name ?? ''))->before(' ')->limit(40)]));

        $todo = array_values(array_filter(array_map(fn (string $step) => $stepTips[$step] ?? null, $this->remaining)));

        if ($todo !== []) {
            $mail->line(__('A few steps are still open in :workspace:', ['workspace' => $this->workspaceName]));

            foreach ($todo as $tip) {
                $mail->line('- '.$tip);
            }
        }

        $mail->line(__('Turn on approvals in the workspace settings, so posts from editors wait for a review before they are scheduled.'))
            ->line(__('Drag posts on the calendar to move them, or set weekly time slots and add posts to the queue.'))
            ->line(__('Check the dashboard once posts are out: it shows reach, engagement and the best time to post, and exports a PDF report.'));

        if ($this->trialEndsAt !== null) {
            $mail->line(__('Your trial runs until :date.', ['date' => date('M j, Y', (int) strtotime($this->trialEndsAt))]));
        }

        return $mail
            ->action(__('Open your dashboard'), route('dashboard'))
            ->line(__('This is the only tips email we send. [Manage email notifications](:settings) · [Unsubscribe](:unsubscribe)', [
                'settings' => route('notifications.settings.edit'),
                'unsubscribe' => $unsubscribe,
            ]))
            ->salutation(__('— The :app team', ['app' => $app]))
            ->withSymfonyMessage(function (Email $message) use ($unsubscribe, $oneClick): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$oneClick}>, <{$unsubscribe}>");
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }
}
