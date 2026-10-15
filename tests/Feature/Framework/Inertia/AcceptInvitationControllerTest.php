<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Notifications\InvitationNotification;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Group;

#[Group('inertia')]
class AcceptInvitationControllerTest extends InertiaTestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->inertia()->basic()->plugin(InvitationsPlugin::make())->default()];
    }

    public function test_the_link_opens_the_page_and_choosing_the_password_signs_in(): void
    {
        Notification::fake();
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $link = null;
        Notification::assertSentTo($user, InvitationNotification::class, function ($notification) use (&$link) {
            $link = $notification->url;

            return true;
        });

        $response = $this->inertiaGet($link);
        $this->assertPage($response, 'Guardian/AcceptInvitation', ['state' => 'valid', 'email' => 'jane@example.com']);

        $this->inertiaPost($response->json('props.endpoints.submit'), [
            'password' => 'Chosen-password-1',
            'password_confirmation' => 'Chosen-password-1',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_failed_submits_do_not_lock_the_page_they_return_to(): void
    {
        Notification::fake();
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $link = null;
        Notification::assertSentTo($user, InvitationNotification::class, function ($notification) use (&$link) {
            $link = $notification->url;

            return true;
        });
        $submitUrl = $this->inertiaGet($link)->json('props.endpoints.submit');

        for ($attempt = 0; $attempt < 12; $attempt++) {
            $this->from($link)->inertiaPost($submitUrl, ['password' => 'a', 'password_confirmation' => 'b'])->assertRedirect($link);
            $this->inertiaGet($link)->assertOk();
        }
    }

    public function test_a_submit_without_the_signature_is_refused(): void
    {
        $this->inertiaPost('/invitation?user=1&token=x', ['password' => 'a', 'password_confirmation' => 'a'])->assertForbidden();
    }

    public function test_an_expired_link_sends_a_new_one(): void
    {
        Notification::fake();
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $link = null;
        Notification::assertSentTo($user, InvitationNotification::class, function ($notification) use (&$link) {
            $link = $notification->url;

            return true;
        });

        $this->travel(73)->hours();
        $response = $this->inertiaGet($link);
        $this->assertPage($response, 'Guardian/AcceptInvitation', ['state' => 'expired']);

        $this->inertiaPost($response->json('props.endpoints.resend'))->assertRedirect()->assertSessionHas('status');

        Notification::assertSentToTimes($user, InvitationNotification::class, 2);
    }

    public function test_a_page_opened_before_the_link_expired_is_sent_back_to_ask_for_a_new_one(): void
    {
        Notification::fake();
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $link = null;
        Notification::assertSentTo($user, InvitationNotification::class, function ($notification) use (&$link) {
            $link = $notification->url;

            return true;
        });
        $submitUrl = $this->inertiaGet($link)->json('props.endpoints.submit');

        $this->travel(73)->hours();
        $response = $this->inertiaPost($submitUrl, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);

        $response->assertRedirect();
        $this->assertPage($this->inertiaGet($response->headers->get('Location')), 'Guardian/AcceptInvitation', ['state' => 'expired']);
        $this->assertGuest();
    }

    public function test_a_link_that_still_works_is_not_replaced(): void
    {
        Notification::fake();
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $link = null;
        Notification::assertSentTo($user, InvitationNotification::class, function ($notification) use (&$link) {
            $link = $notification->url;

            return true;
        });

        $this->inertiaPost($this->inertiaGet($link)->json('props.endpoints.resend'))->assertRedirect();

        Notification::assertSentToTimes($user, InvitationNotification::class, 1);
    }

    public function test_a_new_link_needs_the_signature_of_the_old_one(): void
    {
        $this->inertiaPost('/invitation/resend?user=1&token=x')->assertForbidden();
    }
}
