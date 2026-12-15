<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianInvitations\Actions\RequestNewInvitation;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Datalogix\GuardianInvitations\Tests\Concerns\ReadsInvitationLinks;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(ReadsInvitationLinks::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make(acceptInvitationResendMaxAttempts: 1))]);
});

beforeEach(function () {
    Notification::fake();
});

test('how many new links an expired one asks for is up to the fortress', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    [$id, $token] = $this->userAndToken($this->linkSentTo($user));
    app(RequestNewInvitation::class)($id, $token);
    $token = app(Invitations::class)->tokenFor(Guardian::getCurrentOrDefaultFortress(), $user->fresh());

    $this->expectRateLimited(InvitationException::class);

    app(RequestNewInvitation::class)($id, $token);
});
