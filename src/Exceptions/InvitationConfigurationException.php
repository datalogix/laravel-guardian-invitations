<?php

namespace Datalogix\GuardianInvitations\Exceptions;

use Datalogix\Guardian\Exceptions\ConfigurationException;

class InvitationConfigurationException extends ConfigurationException
{
    public static function disabled(string $fortressId): self
    {
        return new self("The [{$fortressId}] fortress has no invitations: call ->plugin(InvitationsPlugin::make()) on it before inviting.");
    }
}
