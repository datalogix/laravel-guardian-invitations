<?php

namespace Datalogix\GuardianInvitations\Support\Prunables;

use Datalogix\Guardian\Contracts\Prunable;
use Datalogix\Guardian\Fortress;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;

/**
 * Each fortress deletes those of its own users, after its own days.
 */
class InvitationsPrunable implements Prunable
{
    public function prune(array $fortresses, ?int $days = null): int
    {
        return array_sum(array_map(fn (Fortress $fortress) => app(Invitations::class)->prune($fortress, $days), $fortresses));
    }

    public function describeCount(int $count): string
    {
        return "{$count} invitation(s) not accepted";
    }
}
