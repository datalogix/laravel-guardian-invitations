<?php

namespace Datalogix\GuardianInvitations\Commands;

use Datalogix\Guardian\Enums\Identifier;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'guardian:invite')]
class InviteCommand extends Command
{
    protected $description = 'Make an account and e-mail its user a link to choose the password';

    protected $signature = 'guardian:invite
        {email : The e-mail of the user, where the link goes}
        {--name= : The name of the user}
        {--identifier= : The identifier of the user, when the fortress logs in by username, CPF or CNPJ}
        {--set=* : Other attributes of the account, as key=value}
        {--fortress= : The fortress whose users it makes (defaults to the default fortress)}';

    public function handle(): int
    {
        $fortress = Guardian::getFortress($this->option('fortress'));

        if (! InvitationsPlugin::enabledFor($fortress)) {
            $this->error("The [{$fortress->getId()}] fortress has no invitations: call ->plugin(InvitationsPlugin::make()) on it.");

            return static::FAILURE;
        }

        $email = Identifier::Email->normalize((string) $this->argument('email'));
        // With a model shared by fortresses, an account another one invited is not this one's to send again.
        $pending = InvitationsPlugin::for($fortress)->pendingInvitations()->where('email', $email)->get()->first(fn ($user): bool => $fortress->canAccess($user));

        if ($pending !== null) {
            $this->warnIgnored();

            try {
                InvitationsPlugin::for($fortress)->invite($pending);
            } catch (InvitationException $exception) {
                return $this->failWith($exception);
            }

            $this->info("Sent a new invitation to {$email}.");

            return static::SUCCESS;
        }

        $identifier = $fortress->getIdentifierType();

        if ($identifier !== Identifier::Email && blank($this->option('identifier'))) {
            $this->error("The [{$fortress->getId()}] fortress logs in by {$identifier->value}: pass it with --identifier.");

            return static::FAILURE;
        }

        $hasName = $this->hasNameColumn($fortress->getUserModelClass());

        if (! $hasName && $this->option('name') !== null) {
            $this->error('The users table has no `name` column: leave --name out.');

            return static::FAILURE;
        }

        $attributes = [
            ...$this->extraAttributes(),
            'email' => $this->argument('email'),
            ...($hasName ? ['name' => $this->option('name') ?? $this->argument('email')] : []),
            ...($identifier !== Identifier::Email ? [$identifier->value => $this->option('identifier')] : []),
        ];

        try {
            $user = InvitationsPlugin::for($fortress)->invite($attributes);
        } catch (InvitationException $exception) {
            return $this->failWith($exception);
        }

        $this->info("Invited {$this->argument('email')}.");

        return static::SUCCESS;
    }

    /**
     * The account is already made: what describes it is not changed by inviting it again.
     */
    protected function warnIgnored(): void
    {
        $ignored = array_keys(array_filter([
            '--name' => $this->option('name') !== null,
            '--identifier' => $this->option('identifier') !== null,
            '--set' => $this->option('set') !== [],
        ]));

        if ($ignored !== []) {
            $this->warn('The account was already invited: ignored '.implode(', ', $ignored).'.');
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function hasNameColumn(string $modelClass): bool
    {
        $model = new $modelClass;

        return Schema::connection($model->getConnectionName())->hasColumn($model->getTable(), 'name');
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
            ->filter(fn (string $pair): bool => str_contains($pair, '='))
            ->mapWithKeys(fn (string $pair): array => [trim(strstr($pair, '=', true)) => substr(strstr($pair, '='), 1)])
            ->all();
    }
}
