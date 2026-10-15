<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Notifications;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianInvitations\Actions\AcceptInvitation;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Datalogix\GuardianInvitations\Tests\TestCase;
use Datalogix\GuardianPluginKit\Enums\DeviceAccountEvent;
use Datalogix\GuardianPluginKit\Support\KnownDevices;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

class NewDeviceAlertTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Event::fake([AccountEventRecorded::class]);
    }

    protected function withInvitations(): array
    {
        $fortress = Fortress::make()->basic()->emailVerification()->plugin(InvitationsPlugin::make());

        KnownDevices::trackWhen($fortress, 'test', fn () => true);

        return [$fortress];
    }

    #[WithFortresses('withInvitations')]
    public function test_accepting_an_invitation_is_not_a_sign_in_from_a_new_device(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $token = app(Invitations::class)->tokenFor(Guardian::getCurrentOrDefaultFortress(), $user);

        app(AcceptInvitation::class)($user->getKey(), $token, ['password' => 'Chosen-password-1']);
        $this->app['auth']->guard()->logout();
        app(Login::class)(['login' => 'jane@example.com', 'password' => 'Chosen-password-1']);

        Event::assertNotDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->event === DeviceAccountEvent::NewDevice);
    }
}
