<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Commands;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->admin()->default()->identifierType('username')->plugin(InvitationsPlugin::make())]);
});

beforeEach(function () {
    Notification::fake();
});

test('the command needs the login when it is not the email', function () {
    $this->artisan('guardian:invite', ['email' => 'jane@example.com'])->assertFailed();

    $this->artisan('guardian:invite', ['email' => 'jane@example.com', '--identifier' => 'jane1', '--set' => ['can_access=1']])->assertSuccessful();

    expect(User::firstWhere('email', 'jane@example.com')->username)->toBe('jane1');
});
