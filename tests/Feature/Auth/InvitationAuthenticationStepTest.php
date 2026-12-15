<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlow;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\Guardian\Testing\Fixtures\Steps\AcceptTermsStep;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);

    $this->withFortresses(fn (): array => [
        Fortress::make()->admin()->guard('admin')->default()->plugin(InvitationsPlugin::make())->authenticationStep('terms', AcceptTermsStep::class),
        Fortress::make()->basic()->id('shop')->path('shop'),
    ]);
});

beforeEach(function () {
    Notification::fake();
});

test('logging in another way accepts the invitation only once the steps are passed', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Needs Terms', 'email' => 'jane@example.com']);
    $flow = app(PostAuthenticationFlow::class);

    expect($flow->handle(new LoginAttempt($user, method: 'passkey')))->toEqual(PostAuthenticationFlowResult::pending('terms'));
    expect($user->fresh()->invited_at)->not->toBeNull();

    $flow->complete('terms', $user->fresh(), ['terms' => 'accepted']);

    expect($user->fresh()->invited_at)->toBeNull();
});

test('logging in to a fortress without invitations accepts it too', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    Guardian::setCurrentFortress(Guardian::getFortress('shop'));

    app(PostAuthenticationFlow::class)->handle(new LoginAttempt($user->fresh()));

    expect($user->fresh()->invited_at)->toBeNull();
});
