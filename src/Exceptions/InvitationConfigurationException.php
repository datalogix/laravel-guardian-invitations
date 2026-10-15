<?php

namespace Datalogix\GuardianInvitations\Exceptions;

use Datalogix\Guardian\Exceptions\GuardianException;

class InvitationConfigurationException extends GuardianException
{
    public static function disabled(string $fortressId): static
    {
        return new static("The [{$fortressId}] fortress has no invitations: call ->plugin(InvitationsPlugin::make()) on it before inviting.");
    }
}
