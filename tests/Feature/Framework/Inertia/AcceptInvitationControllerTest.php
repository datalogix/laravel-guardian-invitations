<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianInvitations\Actions\RequestNewInvitation;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Notifications\InvitationNotification;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->basic()->plugin(InvitationsPlugin::make())->default()]);
});

test('the link opens the page and choosing the password logs in', function () {
    Notification::fake();
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $link = null;
    Notification::assertSentTo($user, InvitationNotification::class, function ($notification) use (&$link): true {
        $link = $notification->url;

        return true;
    });

    $response = $this->inertiaGet($link);
    $this->assertInertiaPage($response, 'Guardian/AcceptInvitation', ['state' => 'valid', 'email' => 'jane@example.com']);

    $this->inertiaPost($response->json('props.endpoints.submit'), [
        'password' => 'Chosen-password-1',
        'password_confirmation' => 'Chosen-password-1',
    ])->assertRedirect();

    $this->assertAuthenticatedAs($user);
});

test('failed submits do not lock the page they return to', function () {
    Notification::fake();
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $link = null;
    Notification::assertSentTo($user, InvitationNotification::class, function ($notification) use (&$link): true {
        $link = $notification->url;

        return true;
    });
    $submitUrl = $this->inertiaGet($link)->json('props.endpoints.submit');

    for ($attempt = 0; $attempt < 12; $attempt++) {
        $this->from($link)->inertiaPost($submitUrl, ['password' => 'a', 'password_confirmation' => 'b'])->assertRedirect($link);
        $this->inertiaGet($link)->assertOk();
    }
});

test('a submit without the signature is refused', function () {
    $this->inertiaPost('/invitation?user=1&token=x', ['password' => 'a', 'password_confirmation' => 'a'])->assertForbidden();
});

test('an expired link sends a new one', function () {
    Notification::fake();
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $link = null;
    Notification::assertSentTo($user, InvitationNotification::class, function ($notification) use (&$link): true {
        $link = $notification->url;

        return true;
    });

    $this->travel(73)->hours();
    $response = $this->inertiaGet($link);
    $this->assertInertiaPage($response, 'Guardian/AcceptInvitation', ['state' => 'expired']);

    $this->inertiaPost($response->json('props.endpoints.resend'))->assertRedirect()->assertSessionHas('status');

    Notification::assertSentToTimes($user, InvitationNotification::class, 2);
});

test('a page opened before the link expired is sent back to ask for a new one', function () {
    Notification::fake();
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $link = null;
    Notification::assertSentTo($user, InvitationNotification::class, function ($notification) use (&$link): true {
        $link = $notification->url;

        return true;
    });
    $submitUrl = $this->inertiaGet($link)->json('props.endpoints.submit');

    $this->travel(73)->hours();
    $response = $this->inertiaPost($submitUrl, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);

    $response->assertRedirect();
    $this->assertInertiaPage($this->inertiaGet($response->headers->get('Location')), 'Guardian/AcceptInvitation', ['state' => 'expired']);
    $this->assertGuest();
});

test('a link that still works is not replaced', function () {
    Notification::fake();
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $link = null;
    Notification::assertSentTo($user, InvitationNotification::class, function ($notification) use (&$link): true {
        $link = $notification->url;

        return true;
    });

    $this->inertiaPost($this->inertiaGet($link)->json('props.endpoints.resend'))->assertRedirect();

    Notification::assertSentToTimes($user, InvitationNotification::class, 1);
});

test('a new link needs the signature of the old one', function () {
    $this->inertiaPost('/invitation/resend?user=1&token=x')->assertForbidden();
});

test('a new link that is refused says why', function () {
    Notification::fake();
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $link = null;
    Notification::assertSentTo($user, InvitationNotification::class, function ($notification) use (&$link): true {
        $link = $notification->url;

        return true;
    });
    $this->app->instance(RequestNewInvitation::class, new class extends RequestNewInvitation
    {
        public function __invoke(string|int $userId, string $token): void
        {
            throw InvitationException::rateLimited(60);
        }
    });

    $this->travel(73)->hours();
    $resend = $this->inertiaGet($link)->json('props.endpoints.resend');

    $this->inertiaPost($resend)->assertRedirect()->assertSessionHasErrors();

    Notification::assertSentToTimes($user, InvitationNotification::class, 1);
});
