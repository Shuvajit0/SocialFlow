<?php

namespace App\Console\Commands;

use App\Services\Onboarding\TipsEmails;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The getting-started tips email, once per user, on day 3 of the trial.
 */
#[Signature('onboarding:send-tips')]
#[Description('Send the one-time tips email to users on day 3 of their trial')]
class SendTipsEmails extends Command
{
    public function handle(TipsEmails $tips): int
    {
        $count = $tips->sendDue();

        $this->info("{$count} tips email(s) sent.");

        return self::SUCCESS;
    }
}
