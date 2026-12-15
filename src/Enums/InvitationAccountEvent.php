<?php

namespace Datalogix\GuardianInvitations\Enums;

use Datalogix\Guardian\Contracts\AccountEventType;
use Datalogix\Guardian\Enums\Concerns\HasAccountEventDefaults;

enum InvitationAccountEvent: string implements AccountEventType
{
    use HasAccountEventDefaults;

    case InvitationSent = 'invitation_sent';

    case InvitationAccepted = 'invitation_accepted';

    public function describe(array $details = []): string
    {
        return match ($this) {
            self::InvitationSent => ($details['again'] ?? false) ? __('A new invitation link was sent') : __('Invited'),
            self::InvitationAccepted => __('Joined by invitation'),
        };
    }
}
