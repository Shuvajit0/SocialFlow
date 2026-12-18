<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\E2eGuard;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;
use RuntimeException;

/**
 * Prints the email verification link for a user, so the Playwright sign-up
 * spec can verify without reading mail. E2eGuard keeps it to APP_ENV=e2e.
 */
#[Signature('e2e:verification-url {email}')]
#[Description('Print the email verification URL of a user (APP_ENV=e2e only)')]
class E2eVerificationUrl extends Command
{
    public function handle(): int
    {
        try {
            E2eGuard::assertSafe();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $user = User::query()->where('email', (string) $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No such user.');

            return self::FAILURE;
        }

        $this->line(URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ]));

        return self::SUCCESS;
    }
}
