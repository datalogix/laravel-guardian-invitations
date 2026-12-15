<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Commands;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make())]);
});

beforeEach(function () {
    Notification::fake();
});

test('the command lists the pending invitations', function () {
    InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $this->createUser(['email' => 'john@example.com']);

    $this->artisan('guardian:invitations')
        ->expectsOutputToContain('jane@example.com')
        ->doesntExpectOutputToContain('john@example.com')
        ->assertSuccessful();

    $this->travel(73)->hours();

    $this->artisan('guardian:invitations')->expectsOutputToContain('expired')->assertSuccessful();
});

test('the command revokes invitations', function () {
    InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $this->createUser(['email' => 'john@example.com']);

    $this->artisan('guardian:invitations', ['--revoke' => ['Jane@example.com']])
        ->expectsOutput('Revoked the invitation of jane@example.com.')
        ->assertSuccessful();

    expect(User::firstWhere('email', 'jane@example.com'))->toBeNull();

    $this->artisan('guardian:invitations', ['--revoke' => ['john@example.com', 'nobody@example.com']])
        ->expectsOutput('john@example.com has no pending invitation.')
        ->expectsOutput('Users not found: nobody@example.com')
        ->assertFailed();

    $this->artisan('guardian:invitations')->expectsOutput('No pending invitations.')->assertSuccessful();
});
