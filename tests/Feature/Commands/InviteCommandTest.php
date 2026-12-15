<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Commands;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Notifications\InvitationNotification;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make())]);
});

beforeEach(function () {
    Notification::fake();
});

test('the command invites a pending account again', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

    $this->artisan('guardian:invite', ['email' => 'Jane@example.com'])
        ->expectsOutput('Sent a new invitation to jane@example.com.')
        ->assertSuccessful();

    Notification::assertSentToTimes($user, InvitationNotification::class, 2);
});

test('inviting again tells the options it ignored', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

    $this->artisan('guardian:invite', ['email' => 'jane@example.com', '--name' => 'Janet', '--set' => ['can_access=0']])
        ->expectsOutput('The account was already invited: ignored --name, --set.')
        ->expectsOutput('Sent a new invitation to jane@example.com.')
        ->assertSuccessful();

    expect($user->fresh()->name)->toBe('Jane');
});

test('the command does not invite again the account of another fortress', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $user->forceFill(['can_access' => false])->save();

    $this->artisan('guardian:invite', ['email' => 'jane@example.com'])->assertFailed();

    Notification::assertSentToTimes($user, InvitationNotification::class, 1);
});

test('the command refuses a taken email', function () {
    $this->createUser(['email' => 'jane@example.com']);

    $this->artisan('guardian:invite', ['email' => 'jane@example.com'])->assertFailed();
});

test('the command tells why an email is refused', function () {
    $this->artisan('guardian:invite', ['email' => 'not-an-email'])
        ->expectsOutput('The Email field must be a valid email address.')
        ->assertFailed();
});

test('the command invites', function () {
    $this->artisan('guardian:invite', ['email' => 'jane@example.com', '--name' => 'Jane'])
        ->expectsOutput('Invited jane@example.com.')
        ->assertSuccessful();

    Notification::assertSentTo(User::firstWhere('email', 'jane@example.com'), InvitationNotification::class);
});

test('the command tells why a pending account is not invited again', function () {
    InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $this->app->instance(Invitations::class, new class extends Invitations
    {
        public function invite(Fortress $fortress, array|Model $user): Model
        {
            throw InvitationException::noEmail();
        }
    });

    $this->artisan('guardian:invite', ['email' => 'jane@example.com'])
        ->expectsOutput(collect(InvitationException::noEmail()->errors())->flatten()->first())
        ->assertFailed();
});
