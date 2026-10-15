<?php

namespace Datalogix\GuardianInvitations\Commands;

use Datalogix\Guardian\Enums\IdentifierKey;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'guardian:invite')]
class InviteCommand extends Command
{
    protected $description = 'Make an account and e-mail its user a link to choose the password';

    protected $signature = 'guardian:invite
        {email : The e-mail of the user, where the link goes}
        {--name= : The name of the user}
        {--login= : The login of the user, when the fortress signs in by username, CPF or CNPJ}
        {--set=* : Other attributes of the account, as key=value}
        {--fortress= : The fortress whose users it makes (defaults to the default fortress)}';

    public function handle(): int
    {
        $fortress = Guardian::getFortress($this->option('fortress'));

        if (! InvitationsPlugin::enabledFor($fortress)) {
            $this->error("The [{$fortress->getId()}] fortress has no invitations: call ->plugin(InvitationsPlugin::make()) on it.");

            return static::FAILURE;
        }

        $email = IdentifierKey::Email->normalize((string) $this->argument('email'));
        // With a model shared by fortresses, an account another one invited is not this one's to send again.
        $pending = InvitationsPlugin::for($fortress)->pendingInvitations()->where('email', $email)->get()->first(fn ($user) => $fortress->canAccess($user));

        if ($pending !== null) {
            try {
                InvitationsPlugin::for($fortress)->invite($pending);
            } catch (InvitationException $exception) {
                return $this->failWith($exception);
            }

            $this->info("Sent a new invitation to {$email}.");

            return static::SUCCESS;
        }

        $identifier = $fortress->getIdentifierKey();

        if ($identifier !== IdentifierKey::Email && blank($this->option('login'))) {
            $this->error("The [{$fortress->getId()}] fortress signs in by {$identifier->value}: pass it with --login.");

            return static::FAILURE;
        }

        $attributes = [
            ...$this->extraAttributes(),
            'email' => $this->argument('email'),
            'name' => $this->option('name') ?? $this->argument('email'),
            ...($identifier !== IdentifierKey::Email ? [$identifier->value => $this->option('login')] : []),
        ];

        try {
            $user = InvitationsPlugin::for($fortress)->invite($attributes);
        } catch (InvitationException $exception) {
            return $this->failWith($exception);
        }

        $this->info("Invited {$this->argument('email')}.");

        return static::SUCCESS;
    }

    protected function failWith(InvitationException $exception): int
    {
        $this->error(collect($exception->errors())->flatten()->first());

        return static::FAILURE;
    }

    /**
     * @return array<string, string>
     */
    protected function extraAttributes(): array
    {
        return collect((array) $this->option('set'))
            ->filter(fn (string $pair) => str_contains($pair, '='))
            ->mapWithKeys(fn (string $pair) => [trim(strstr($pair, '=', true)) => substr(strstr($pair, '='), 1)])
            ->all();
    }
}
