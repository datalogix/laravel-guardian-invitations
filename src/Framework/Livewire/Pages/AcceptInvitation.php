<?php

namespace Datalogix\GuardianInvitations\Framework\Livewire\Pages;

use Datalogix\Guardian\Framework\Livewire\Pages\Page;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Response\Notifier;
use Datalogix\Guardian\Support\UserAttributes;
use Datalogix\GuardianInvitations\Actions\AcceptInvitation as AcceptInvitationAction;
use Datalogix\GuardianInvitations\Actions\RequestNewInvitation;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Livewire\Attributes\Locked;

class AcceptInvitation extends Page
{
    #[Locked]
    public string $userId = '';

    #[Locked]
    public string $token = '';

    #[Locked]
    public int $expires = 0;

    #[Locked]
    public string $state = 'invalid';

    #[Locked]
    public ?string $email = null;

    public string $password = '';

    public string $password_confirmation = '';

    /**
     * The signed link is checked on opening; each action then checks the token it carried.
     */
    public function mount(): void
    {
        [$this->state, $user] = app(Invitations::class)->linkState(request());

        $this->userId = (string) request()->query('user');
        $this->token = (string) request()->query('token');
        $this->expires = (int) request()->query('expires');
        $this->email = $user === null ? null : UserAttributes::get($user, 'email');
    }

    public function submit()
    {
        $action = app(AcceptInvitationAction::class);

        // The page may have been opened before the link, or the invitation itself, expired.
        if ($this->state !== 'valid' || ($this->expires > 0 && now()->getTimestamp() > $this->expires) || $this->invitationHasExpired($action)) {
            $this->state = 'expired';

            return;
        }

        return $this->forgettingSecrets(function () use ($action) {
            $data = $this->validate($action::rules());

            $result = $action($this->userId, $this->token, $data);

            return Guardian::respondToAuthenticationFlow($result, InvitationsPlugin::get()->getInvitationFeature()->getResponse());
        }, 'password', 'password_confirmation');
    }

    protected function invitationHasExpired(AcceptInvitationAction $action): bool
    {
        $user = $action->invitedUser($this->userId, $this->token, evenExpired: true);

        return $user !== null && app(Invitations::class)->hasExpired($action->fortress(), $user);
    }

    public function resend(): void
    {
        if ($this->state !== 'expired') {
            return;
        }

        try {
            app(RequestNewInvitation::class)($this->userId, $this->token);
        } catch (InvitationException $exception) {
            $this->notifyFailure($exception);

            return;
        }

        Notifier::notify('We sent you a new link. Check your e-mail.', 'success');
    }
}
