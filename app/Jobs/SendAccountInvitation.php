<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\AccountInvitation;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Password;
use RuntimeException;

class SendAccountInvitation implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 40;
    public int $uniqueFor = 1800;

    public function __construct(public int $accountId, public string $baseUrl, public string $branch = 'amman') {}

    public function uniqueId(): string
    {
        return (string) $this->accountId;
    }

    public function backoff(): array
    {
        return [75, 180];
    }

    public function handle(): void
    {
        $account = User::where('status', 'invited')->whereNull('invitation_sent_at')->find($this->accountId);
        if (! $account) {
            return;
        }

        $result = Password::sendResetLink(
            ['email' => $account->email, fn ($query) => $query->where('status', 'invited')->whereNull('invitation_sent_at')],
            function (User $user, string $token) {
                $link = $this->baseUrl.'/account/reset/'.rawurlencode($token).'?'.http_build_query([
                    'email' => $user->email, 'academy' => $this->branch,
                ]);
                $user->notify(new AccountInvitation($link));
                $user->forceFill(['invitation_sent_at' => now()])->save();
            },
        );

        if ($result === Password::RESET_THROTTLED) {
            throw new RuntimeException('A recent activation link exists. Retry the invitation later.');
        }
    }
}

