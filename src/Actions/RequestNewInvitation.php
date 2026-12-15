<?php

namespace Datalogix\GuardianInvitations\Actions;

use Datalogix\Guardian\Actions\Concerns\HasRateLimiter;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;

/**
 * From an expired link: its token still proves it was sent to the account, which gets a new one.
 */
class RequestNewInvitation
{
    use HasRateLimiter;

    public const DECAY_SECONDS = 3600;

    public function __invoke(string|int $userId, string $token): void
    {
        $user = app(AcceptInvitation::class)->invitedUser($userId, $token, evenExpired: true) ?? throw InvitationException::invalid();

        $this->reserveAttempt(
            $this->throttleKey((string) $user->getAuthIdentifier(), includeIp: false),
            InvitationsPlugin::get()->getAcceptInvitationResendMaxAttempts(),
            fn (int $seconds): never => throw InvitationException::rateLimited($seconds),
            static::DECAY_SECONDS,
        );

        app(Invitations::class)->invite(Guardian::getCurrentOrDefaultFortress(), $user);
    }
}
