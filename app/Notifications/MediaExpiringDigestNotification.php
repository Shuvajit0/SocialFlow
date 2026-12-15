<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * One per uploader per workspace per day: their unused files that will be deleted.
 */
class MediaExpiringDigestNotification extends WorkspaceNotification
{
    public const LISTED = 10;

    /**
     * @param  array<int, string>  $files  original names
     */
    public function __construct(
        int $workspaceId,
        string $workspaceName,
        public array $files,
        public string $deleteOn,
    ) {
        parent::__construct($workspaceId, $workspaceName);
    }

    public function type(): NotificationType
    {
        return NotificationType::MediaExpiring;
    }

    public function title(): string
    {
        $count = count($this->files);

        return $count === 1 ? '1 unused file will be deleted soon' : "{$count} unused files will be deleted soon";
    }

    public function body(): string
    {
        return "Not used by any scheduled or published post, so they will be deleted on {$this->deleteOn}: ".$this->fileList().'. Attach them to a post to keep them.';
    }

    public function url(): string
    {
        return route('media.index', absolute: false);
    }

    public function actionText(): string
    {
        return 'Open media library';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->baseMail()->line("These files are not used by any scheduled or published post and will be deleted on {$this->deleteOn}:");

        foreach (array_slice($this->files, 0, self::LISTED) as $file) {
            $mail->line('- '.$file);
        }

        if (count($this->files) > self::LISTED) {
            $mail->line('- and '.(count($this->files) - self::LISTED).' more');
        }

        return $mail->line('Attach a file to a post to keep it.')->action($this->actionText(), url($this->url()));
    }

    protected function fileList(): string
    {
        $listed = implode(', ', array_slice($this->files, 0, 3));
        $more = count($this->files) - 3;

        return $more > 0 ? "{$listed} and {$more} more" : $listed;
    }
}
