<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Framework\Livewire\Pages;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianInvitations\Actions\RequestNewInvitation;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\Framework\Livewire\Pages\AcceptInvitation as AcceptInvitationPage;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Notifications\InvitationNotification;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Datalogix\GuardianInvitations\Tests\Concerns\ReadsInvitationLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

uses(ReadsInvitationLinks::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make())]);
});

beforeEach(function () {
    Notification::fake();
});

/**
 * The page the link opens. Livewire tests do not go through its route, which the HTTP tests cover.
 */
function opening(string $state, $user, string $link, ?int $expires = null)
{
    [$id, $token] = test()->userAndToken($link);
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

    app()->instance(Invitations::class, new class($state, $user) extends Invitations
    {
        public function __construct(protected string $state, protected $user) {}

        public function linkState(Request $request): array
        {
            return [$this->state, $this->user];
        }
    });

    return Livewire::withQueryParams(['user' => $id, 'token' => $token, 'expires' => $expires ?? $query['expires']])->test(AcceptInvitationPage::class);
}

test('the livewire page chooses the password', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

    opening('valid', $user, $this->linkSentTo($user))
        ->assertSet('email', 'jane@example.com')
        ->set('password', 'Chosen-password-1')
        ->set('password_confirmation', 'Chosen-password-1')
        ->call('submit')
        ->assertRedirect();

    $this->assertAuthenticatedAs($user);
});

test('the livewire page opened before the link expired refuses after', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $page = opening('valid', $user, $this->linkSentTo($user));

    $this->travel(73)->hours();

    $page->set('password', 'Chosen-password-1')
        ->set('password_confirmation', 'Chosen-password-1')
        ->call('submit')
        ->assertSet('state', 'expired');

    $this->assertGuest();
});

test('the livewire page refuses an invitation that expired before its link', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $page = opening('valid', $user, $this->linkSentTo($user), expires: now()->addDays(30)->getTimestamp());

    $this->travel(73)->hours();

    $page->set('password', 'Chosen-password-1')
        ->set('password_confirmation', 'Chosen-password-1')
        ->call('submit')
        ->assertSet('state', 'expired')
        ->assertHasNoErrors();

    $this->assertGuest();
});

test('the livewire page of an expired link sends a new one', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

    opening('expired', $user, $this->linkSentTo($user))->call('resend')->assertHasNoErrors();

    Notification::assertSentToTimes($user, InvitationNotification::class, 2);
});

test('the livewire page of a link that still works sends no new one', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

    opening('valid', $user, $this->linkSentTo($user))->call('resend');

    Notification::assertSentToTimes($user, InvitationNotification::class, 1);
});

test('the livewire page tells why a new link is refused', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $link = $this->linkSentTo($user);
    $this->app->instance(RequestNewInvitation::class, new class extends RequestNewInvitation
    {
        public function __invoke(string|int $userId, string $token): void
        {
            throw InvitationException::rateLimited(60);
        }
    });

    opening('expired', $user, $link)->call('resend')->assertHasNoErrors();

    Notification::assertSentToTimes($user, InvitationNotification::class, 1);
});
