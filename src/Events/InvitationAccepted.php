<?php

namespace Datalogix\GuardianInvitations\Events;

use Datalogix\Guardian\Fortress;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

class InvitationAccepted
{
    use Dispatchable;

    public function __construct(
        public readonly Fortress $fortress,
        public readonly Model $user,
    ) {}
}
