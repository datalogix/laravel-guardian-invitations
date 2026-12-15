<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Commands;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make()), Fortress::make()->basic()->id('shop')->path('shop')]);
});

beforeEach(function () {
    Notification::fake();
});

test('the command refuses a fortress without invitations', function () {
    $this->artisan('guardian:invite', ['email' => 'jane@example.com', '--fortress' => 'shop'])
        ->expectsOutput('The [shop] fortress has no invitations: call ->plugin(InvitationsPlugin::make()) on it.')
        ->assertFailed();

    expect(User::firstWhere('email', 'jane@example.com'))->toBeNull();
});
