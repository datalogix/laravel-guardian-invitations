<?php

namespace Datalogix\GuardianInvitations\Tests\Tallkit;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Notifications\InvitationNotification;
use Datalogix\GuardianPluginKit\Testing\Fixtures\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Group;

#[Group('tallkit')]
class GuestPagesTest extends TallkitTestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->product()->plugin(InvitationsPlugin::make())->emailVerification(isRequired: false)->default()];
    }

    public function test_accept_invitation(): void
    {
        $link = $this->invitationLink();

        $this->assertRendersInBothLanguages(fn () => $this->get($link), [
            'Welcome',
            ['Choose a password for :email to start using your account.', ['email' => 'jane@example.com']],
            'Choose my password',
        ]);
    }

    public function test_an_expired_invitation(): void
    {
        $link = $this->invitationLink();
        $this->travel(73)->hours();

        $this->assertRendersInBothLanguages(fn () => $this->get($link), [
            'This invitation has expired',
            ['We can send a new link to :email.', ['email' => 'jane@example.com']],
            'Send me a new link',
        ]);
    }

    public function test_an_accepted_invitation(): void
    {
        $link = $this->invitationLink();
        User::query()->where('email', 'jane@example.com')->first()->forceFill(['password' => Hash::make('a-new-password'), 'invited_at' => null])->save();

        $this->assertRendersInBothLanguages(fn () => $this->get($link), [
            'This invitation was already accepted',
            'Sign in with the password you chose.',
            'Sign in',
        ]);
    }

    public function test_an_invalid_invitation(): void
    {
        $link = $this->invitationLink().'x';

        $this->assertRendersInBothLanguages(fn () => $this->get($link), [
            'This invitation link is not valid',
            'Ask for another invitation.',
        ]);
    }

    protected function invitationLink(): string
    {
        Notification::fake();
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $link = null;
        Notification::assertSentTo($user, InvitationNotification::class, function ($notification) use (&$link) {
            $link = $notification->url;

            return true;
        });

        return $link;
    }
}
