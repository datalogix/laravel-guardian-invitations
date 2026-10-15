<?php

namespace Datalogix\GuardianInvitations\Enums;

use Datalogix\Guardian\Contracts\AccountEventType;

enum InvitationAccountEvent: string implements AccountEventType
{
    case InvitationSent = 'invitation_sent';

    case InvitationAccepted = 'invitation_accepted';

    public function isKeptByDefault(): bool
    {
        return true;
    }

    public function isFailure(): bool
    {
        return false;
    }

    public function describe(array $details = []): string
    {
        return match ($this) {
            self::InvitationSent => ($details['again'] ?? false) ? __('A new invitation link was sent') : __('Invited'),
            self::InvitationAccepted => __('Joined by invitation'),
        };
    }
}
