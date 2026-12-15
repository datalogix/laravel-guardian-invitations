<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Auth;

use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\GuardianInvitations\Enums\InvitationAccountEvent;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function ($app) {
    $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);

    $this->withFortresses(fn (): array => [Fortress::make()->admin()->guard('admin')->default()->plugin(InvitationsPlugin::make())]);
});

beforeEach(function () {
    Notification::fake();
    Event::fake([AccountEventRecorded::class]);
});

function invitedBy(): mixed
{
    $sent = Event::dispatched(AccountEventRecorded::class)
        ->map(fn (array $args) => $args[0])
        ->first(fn (AccountEventRecorded $event) => $event->type === InvitationAccountEvent::InvitationSent);

    return $sent->details['invited_by'] ?? null;
}

test('the inviter is who is logged in to the guard of the fortress', function () {
    $admin = $this->createUser(['email' => 'admin@example.com']);
    $this->actingAs($this->createUser(['email' => 'web@example.com']), 'web');
    $this->actingAs($admin, 'admin');
    $this->app['auth']->shouldUse('web');

    InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

    expect(invitedBy())->toBe(['type' => $admin->getMorphClass(), 'id' => (string) $admin->id]);
});

test('someone logged in to the default guard alone is not the inviter', function () {
    $this->actingAs($this->createUser(['email' => 'web@example.com']), 'web');
    $this->app['auth']->shouldUse('web');

    InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

    expect(invitedBy())->toBeNull();
});
