<?php

namespace Datalogix\GuardianInvitations\Actions;

use Datalogix\Guardian\Actions\Concerns\HasModelColumns;
use Datalogix\Guardian\Actions\Concerns\SavesNewPassword;
use Datalogix\Guardian\Actions\Contracts\HasValidationRules;
use Datalogix\Guardian\Exceptions\UnsupportedAuthGuardException;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\AuthenticationFlowResult;
use Datalogix\Guardian\Support\NewPasswordRules;
use Datalogix\Guardian\Support\PostAuthenticationFlow;
use Datalogix\GuardianInvitations\Enums\InvitationAccountEvent;
use Datalogix\GuardianInvitations\Events\InvitationAccepted;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Datalogix\GuardianPluginKit\Support\KnownDevices;
use Illuminate\Database\Eloquent\Model;

class AcceptInvitation implements HasValidationRules
{
    use HasModelColumns;
    use SavesNewPassword;

    public function __construct(
        protected Invitations $invitations,
        protected PostAuthenticationFlow $postAuthenticationFlow,
    ) {}

    public function __invoke(string|int $userId, string $token, array $data = []): AuthenticationFlowResult
    {
        $user = $this->invitedUser($userId, $token) ?? throw InvitationException::invalid();
        $fortress = $this->fortress();

        $this->storePassword($user, (string) $data['password'], [Invitations::column() => null], 'invitation');

        // The link came by e-mail: that is what verifying the address means.
        $this->markEmailVerified($user);

        $this->endOtherAccess($user);

        $fortress->recordAccountEvent($user, InvitationAccountEvent::InvitationAccepted);
        event(new InvitationAccepted($fortress, $user));

        // Like signing up: the browser that chose the password is not a new device to sign in from.
        app(KnownDevices::class)->registered($fortress, $user);

        return $this->postAuthenticationFlow->handle($user, false, 'invitation');
    }

    /**
     * The pending user the link was sent to, while the link is the latest one and, unless `evenExpired`, has not expired.
     */
    public function invitedUser(string|int $userId, string $token, bool $evenExpired = false): ?Model
    {
        $user = $this->findUser($userId);

        return $user !== null && ! Guardian::cannotAccess($user) && $this->invitations->isValid($this->fortress(), $user, $token, $evenExpired) ? $user : null;
    }

    public function findUser(string|int $userId): ?Model
    {
        try {
            $user = Guardian::authProvider()->retrieveById($userId);
        } catch (UnsupportedAuthGuardException) {
            return null;
        }

        return $user instanceof Model ? $user : null;
    }

    public function fortress(): Fortress
    {
        return Guardian::getCurrentOrDefaultFortress();
    }

    public static function rules(): array
    {
        return [
            ...NewPasswordRules::get(),
        ];
    }
}
