<?php

namespace Datalogix\GuardianInvitations\Commands;

use Datalogix\Guardian\Commands\Concerns\FindsUsers;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'guardian:invitations')]
class InvitationsCommand extends Command
{
    use FindsUsers;

    protected $description = 'List the pending invitations, or revoke some of them';

    protected $signature = 'guardian:invitations
        {--revoke=* : The identifiers of the users (e-mail, username...) whose invitation to revoke, or their keys with --id}
        {--fortress= : The fortress whose invitations to list or revoke (defaults to the default fortress)}
        {--id : Find the users to revoke by their key instead of their identifier}';

    public function handle(): int
    {
        $fortress = Guardian::getFortress($this->option('fortress'));

        if (! InvitationsPlugin::enabledFor($fortress)) {
            $this->error("The [{$fortress->getId()}] fortress has no invitations: call ->plugin(InvitationsPlugin::make()) on it.");

            return static::FAILURE;
        }

        $revoke = (array) $this->option('revoke');

        return $revoke === [] ? $this->list($fortress) : $this->revoke($fortress, $revoke);
    }

    protected function list(Fortress $fortress): int
    {
        $identifier = $fortress->getIdentifierKey()->value;
        $column = Invitations::column();

        $rows = InvitationsPlugin::for($fortress)->pendingInvitations()->get()->filter(fn ($user) => $fortress->canAccess($user))->values()->map(function ($user) use ($fortress, $identifier, $column) {
            $invitedAt = Carbon::parse($user->getAttribute($column));
            $expiresAt = $invitedAt->copy()->addHours(InvitationsPlugin::for($fortress)->getInvitationExpireHours());

            return [
                $user->getKey(),
                $user->getAttribute($identifier),
                $invitedAt->toDateTimeString(),
                $expiresAt->isPast() ? 'expired' : 'until '.$expiresAt->toDateTimeString(),
            ];
        });

        if ($rows->isEmpty()) {
            $this->info('No pending invitations.');

            return static::SUCCESS;
        }

        $this->table(['Key', ucfirst($identifier), 'Invited at', 'Link'], $rows->all());

        return static::SUCCESS;
    }

    /**
     * @param  array<int, string>  $values
     */
    protected function revoke(Fortress $fortress, array $values): int
    {
        [$users, $missing] = $this->findUsers($fortress, $values);
        $failed = false;

        foreach ($users as $user) {
            $name = $user->getAttribute($fortress->getIdentifierKey()->value);

            if (! InvitationsPlugin::for($fortress)->isInvitationPending($user)) {
                $this->error("{$name} has no pending invitation.");
                $failed = true;

                continue;
            }

            InvitationsPlugin::for($fortress)->revokeInvitation($user);
            $this->info("Revoked the invitation of {$name}.");
        }

        return $this->warnMissing($missing) === static::FAILURE || $failed ? static::FAILURE : static::SUCCESS;
    }
}
