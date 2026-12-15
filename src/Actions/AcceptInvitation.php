<?php

namespace Datalogix\GuardianInvitations\Actions;

use Datalogix\Guardian\Actions\Concerns\MarksEmailVerified;
use Datalogix\Guardian\Actions\Concerns\SavesNewPassword;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlow;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\Guardian\Support\Security\NewPasswordRules;
use Datalogix\GuardianInvitations\Enums\InvitationAccountEvent;
use Datalogix\GuardianInvitations\Events\InvitationAccepted;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

class AcceptInvitation
{
    use MarksEmailVerified;
    use SavesNewPassword;

    public function __construct(
        protected Invitations $invitations,
        protected PostAuthenticationFlow $postAuthenticationFlow,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(string|int $userId, string $token, array $data = []): PostAuthenticationFlowResult
    {
        $user = $this->invitedUser($userId, $token) ?? throw InvitationException::invalid();
        $fortress = $this->fortress();
        $password = (string) $data['password'];
        // Before the transaction and its lock: the rules may take time, like a lookup of leaked passwords.
        $fortresses = $this->validateNewPassword($user, $password, $fortress);

        $user = $fortress->wrapInDatabaseTransaction(function () use ($user, $token, $fortress, $password, $fortresses): Model {
            // Read again under a lock: two requests with the same link both passed the check above, and only the
            // first one may choose the password.
            $locked = $user->newQuery()->lockForUpdate()->whereKey($user->getKey())->first();

            if (! $locked instanceof Model || ! $this->invitations->isValid($fortress, $locked, $token)) {
                throw InvitationException::invalid();
            }

            $this->storePassword($locked, $password, [Invitations::column() => null], 'invitation', $fortresses);

            return $locked;
        });

        // The link came by e-mail: that is what verifying the address means.
        $this->markEmailVerified($user);

        $this->revokeOtherAccess($user);

        $fortress->recordAccountEvent($user, InvitationAccountEvent::InvitationAccepted);
        event(new InvitationAccepted($fortress, $user));

        return $this->postAuthenticationFlow->handle(new LoginAttempt($user, false, 'invitation'));
    }

    /**
     * The pending user the link was sent to, while the link is the latest one and, unless `evenExpired`, has not expired.
     *
     * @return (Model&Authenticatable)|null
     */
    public function invitedUser(string|int $userId, string $token, bool $evenExpired = false): ?Model
    {
        $user = $this->findUser($userId);

        return $user instanceof Model && ! Guardian::cannotAccess($user) && $this->invitations->isValid($this->fortress(), $user, $token, $evenExpired) ? $user : null;
    }

    /**
     * @return (Model&Authenticatable)|null
     */
    public function findUser(string|int $userId): ?Model
    {
        $user = Guardian::findUserProvider()?->retrieveById($userId);

        return $user instanceof Model ? $user : null;
    }

    public function fortress(): Fortress
    {
        return Guardian::getCurrentOrDefaultFortress();
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            ...NewPasswordRules::forForm(),
        ];
    }
}
