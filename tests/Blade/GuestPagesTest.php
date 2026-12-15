<?php

namespace Datalogix\GuardianInvitations\Tests\Blade;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Notifications\InvitationNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->plugin(InvitationsPlugin::make())->emailVerification(isRequired: false)->default()]);
});

function invitationLink(): string
{
    Notification::fake();
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $link = null;
    Notification::assertSentTo($user, InvitationNotification::class, function ($notification) use (&$link): true {
        $link = $notification->url;

        return true;
    });

    return $link;
}

test('the accept invitation page', function () {
    $link = invitationLink();

    $this->assertRendersInBothLanguages(fn () => $this->get($link), [
        'Welcome',
        ['Choose a password for :email to start using your account.', ['email' => 'jane@example.com']],
        'Choose my password',
    ]);
});

test('an expired invitation', function () {
    $link = invitationLink();
    $this->travel(73)->hours();

    $this->assertRendersInBothLanguages(fn () => $this->get($link), [
        'This invitation has expired',
        ['We can send a new link to :email.', ['email' => 'jane@example.com']],
        'Send me a new link',
    ]);
});

test('an accepted invitation', function () {
    $link = invitationLink();
    User::query()->where('email', 'jane@example.com')->first()->forceFill(['password' => Hash::make('a-new-password'), 'invited_at' => null])->save();

    $this->assertRendersInBothLanguages(fn () => $this->get($link), [
        'This invitation was already accepted',
        'Log in with the password you chose.',
        'Log in',
    ]);
});

test('an invalid invitation', function () {
    $link = invitationLink().'x';

    $this->assertRendersInBothLanguages(fn () => $this->get($link), [
        'This invitation link is not valid',
        'Ask for another invitation.',
    ]);
});

test('the slots are placed like those of the inertia page', function () {
    $link = invitationLink();
    Guardian::getCurrentOrDefaultFortress()
        ->slot('accept-invitation.before', 'before', livewire: fn () => '<p>slot: before</p>')
        ->slot('accept-invitation.after', 'after', livewire: fn () => '<p>slot: after</p>');

    $this->get($link)->assertOk()->assertSeeInOrder([
        'Welcome',
        'slot: before',
        'name="password"',
        'slot: after',
    ], false);
});
