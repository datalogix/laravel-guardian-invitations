<?php

namespace Datalogix\GuardianInvitations\Events;

use Datalogix\Guardian\Fortress;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The account made for the invitation was deleted: by `revokeInvitation()`, or by `guardian:prune` (`pruned`).
 */
class InvitationRevoked
{
    use Dispatchable;

    public function __construct(
        public readonly Fortress $fortress,
        public readonly Model $user,
        public readonly bool $pruned = false,
    ) {}
}
