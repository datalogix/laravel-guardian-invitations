<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->admin()->default()->identifierType('username')->plugin(InvitationsPlugin::make())]);
});

beforeEach(function () {
    Notification::fake();
});

test('an invalid email is refused when the login is another column', function () {
    $this->expectException(InvitationException::class);

    InvitationsPlugin::get()->invite(['name' => 'Jane', 'username' => 'jane1', 'email' => 'not-an-email']);
});

test('an account without an e-mail cannot be invited', function () {
    try {
        InvitationsPlugin::get()->invite(['name' => 'Jane', 'username' => 'jane1']);
        $this->fail('An account nobody can open was made.');
    } catch (InvitationException $exception) {
        expect($exception->getMessage())->toBe(InvitationException::noEmail()->getMessage());
    }

    expect(User::firstWhere('username', 'jane1'))->toBeNull();
});
