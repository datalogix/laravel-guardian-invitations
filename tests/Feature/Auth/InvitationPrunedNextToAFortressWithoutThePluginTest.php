<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make(pruneAfterDays: 7)),
        Fortress::make()->basic('customers'),
    ]);
});

beforeEach(function () {
    Notification::fake();
});

test('prune works next to a fortress without the plugin', function () {
    $old = InvitationsPlugin::get()->invite(['name' => 'Old', 'email' => 'old@example.com']);
    $this->travel(8)->days();

    $this->artisan('guardian:prune')->assertSuccessful();

    expect($old->fresh())->toBeNull();
});
