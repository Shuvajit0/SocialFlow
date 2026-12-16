<?php

namespace App\Notifications;

use App\Enums\NotificationType;

/**
 * To the person who asked for a PDF report: it's ready, with a signed
 * download link (valid reports.link_days).
 */
class ReportReadyNotification extends WorkspaceNotification
{
    public function __construct(
        int $workspaceId,
        string $workspaceName,
        public int $reportId,
        public string $periodLabel,
        public string $downloadPath,
    ) {
        parent::__construct($workspaceId, $workspaceName);
    }

    public function type(): NotificationType
    {
        return NotificationType::ReportReady;
    }

    public function title(): string
    {
        return 'Your analytics report is ready';
    }

    public function body(): string
    {
        $days = (int) config('reports.link_days', 7);

        return "The PDF report for {$this->periodLabel} is ready. The download link works for {$days} days.";
    }

    public function url(): string
    {
        return $this->downloadPath;
    }

    public function actionText(): string
    {
        return 'Download PDF';
    }
}
