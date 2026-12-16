<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Reports\ReportFormat;
use App\Support\ReportSchedule;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email;

/**
 * The weekly / monthly report email: a KPI summary and a signed download
 * link (reports.link_days). Mail only. Every mail carries the usual
 * "Manage email notifications" footer and a one-click "Stop receiving this
 * report" link (also as List-Unsubscribe).
 */
class ScheduledReportNotification extends WorkspaceNotification
{
    /**
     * @param  array{posts: int, reach: int, impressions: int, engagement_rate: float|null}  $kpis
     */
    public function __construct(
        int $workspaceId,
        string $workspaceName,
        public int $reportId,
        public string $frequency,
        public string $periodLabel,
        public array $kpis,
        public string $downloadPath,
    ) {
        parent::__construct($workspaceId, $workspaceName);
    }

    public function type(): NotificationType
    {
        return NotificationType::ScheduledReport;
    }

    public function title(): string
    {
        return ucfirst($this->frequency).' analytics report';
    }

    public function body(): string
    {
        return "Your {$this->frequency} report for {$this->periodLabel} is ready.";
    }

    public function url(): string
    {
        return $this->downloadPath;
    }

    public function actionText(): string
    {
        return 'Download PDF report';
    }

    protected function inApp(): bool
    {
        return false;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Still a member and still a recipient (they may have unsubscribed since).
     */
    protected function canReceive(User $user, WorkspaceRole $role): bool
    {
        $workspace = Workspace::find($this->workspaceId);

        return $workspace !== null && in_array($user->id, ReportSchedule::fromWorkspace($workspace)->recipientIds, true);
    }

    public static function unsubscribeUrl(int $workspaceId, int $userId): string
    {
        return URL::signedRoute('reports.unsubscribe', ['workspace' => $workspaceId, 'user' => $userId]);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $days = (int) config('reports.link_days', 7);
        $unsubscribe = self::unsubscribeUrl($this->workspaceId, (int) $notifiable->getKey());
        $oneClick = URL::signedRoute('reports.unsubscribe.confirm', ['workspace' => $this->workspaceId, 'user' => $notifiable->getKey()]);

        return $this->baseMail()
            ->line($this->body())
            ->line('**Published posts:** '.ReportFormat::number($this->kpis['posts']))
            ->line('**Reach:** '.ReportFormat::number($this->kpis['reach']))
            ->line('**Impressions:** '.ReportFormat::number($this->kpis['impressions']))
            ->line('**Engagement rate:** '.ReportFormat::rate($this->kpis['engagement_rate']))
            ->action($this->actionText(), url($this->downloadPath))
            ->line("The download link works for {$days} days; you need to be signed in as a member of {$this->workspaceName}.")
            ->line("[Stop receiving this report]({$unsubscribe})")
            ->withSymfonyMessage(function (Email $message) use ($unsubscribe, $oneClick): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$oneClick}>, <{$unsubscribe}>");
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }
}
