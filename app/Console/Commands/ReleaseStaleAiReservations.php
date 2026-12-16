<?php

namespace App\Console\Commands;

use App\Services\Ai\AiCredits;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ai:release-stale-reservations')]
#[Description('Refund AI credit reservations whose request died mid-call')]
class ReleaseStaleAiReservations extends Command
{
    public function handle(AiCredits $credits): int
    {
        $released = $credits->releaseStale();

        $this->info("Released {$released} stale AI credit reservation(s).");

        return self::SUCCESS;
    }
}
