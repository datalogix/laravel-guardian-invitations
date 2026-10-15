<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\ResetPassword;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Events\RevokingAccess;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\AuthenticationFlowResult;
use Datalogix\Guardian\Support\PostAuthenticationFlow;
use Datalogix\GuardianInvitations\Actions\AcceptInvitation;
use Datalogix\GuardianInvitations\Actions\RequestNewInvitation;
use Datalogix\GuardianInvitations\Enums\InvitationAccountEvent;
use Datalogix\GuardianInvitations\Events\InvitationAccepted;
use Datalogix\GuardianInvitations\Events\InvitationRevoked;
use Datalogix\GuardianInvitations\Exceptions\InvitationConfigurationException;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\Framework\Livewire\Pages\AcceptInvitation as AcceptInvitationPage;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Notifications\InvitationNotification;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Datalogix\GuardianInvitations\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Datalogix\GuardianPluginKit\Testing\Fixtures\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

class InvitationTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make())];
    }

    protected function byUsername(): array
    {
        return [Fortress::make()->admin()->default()->identifierKey('username')->plugin(InvitationsPlugin::make())];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    protected function linkSentTo($user): string
    {
        $url = null;

        Notification::assertSentTo($user, InvitationNotification::class, function (InvitationNotification $notification) use (&$url) {
            $url = $notification->url;

            return true;
        });

        return $url;
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function userAndToken(string $link): array
    {
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        return [$query['user'], $query['token']];
    }

    public function test_the_invited_at_migration_is_loaded(): void
    {
        $this->assertStringContainsString('add_invited_at_column_to_users_table', implode('|', $this->app->make('migrator')->paths()));
    }

    public function test_inviting_makes_the_account_and_e_mails_the_link(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'Jane@Example.com']);

        $this->assertSame('jane@example.com', $user->email);
        $this->assertNotNull($this->linkSentTo($user));
        $this->assertNull($user->email_verified_at);
    }

    public function test_the_link_opens_the_page_for_that_account(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

        $this->get($this->linkSentTo($user))->assertOk()->assertSee('accept-invitation valid jane@example.com');
    }

    public function test_choosing_the_password_signs_in_and_verifies_the_email(): void
    {
        Event::fake([InvitationAccepted::class]);
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        [$id, $token] = $this->userAndToken($this->linkSentTo($user));

        $result = app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);

        $this->assertEquals(AuthenticationFlowResult::authenticated(), $result);
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('Chosen-password-1', $user->fresh()->password));
        $this->assertNotNull($user->fresh()->email_verified_at);
        Event::assertDispatched(InvitationAccepted::class);
    }

    public function test_the_link_stops_working_once_a_password_is_chosen(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        [$id, $token] = $this->userAndToken($this->linkSentTo($user));
        app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);
        $this->app['auth']->guard()->logout();

        $this->expectException(InvitationException::class);

        app(AcceptInvitation::class)($id, $token, ['password' => 'Another-password-2', 'password_confirmation' => 'Another-password-2']);
    }

    public function test_a_tampered_link_is_not_valid(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

        $this->get($this->linkSentTo($user).'x')->assertOk()->assertSee('accept-invitation invalid');
    }

    public function test_an_expired_link_offers_a_new_one(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $link = $this->linkSentTo($user);

        $this->travel(73)->hours();

        $this->get($link)->assertOk()->assertSee('accept-invitation expired jane@example.com');
    }

    public function test_a_link_whose_password_was_chosen_says_so(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $link = $this->linkSentTo($user);
        [$id, $token] = $this->userAndToken($link);
        app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);
        $this->app['auth']->guard()->logout();

        $this->get($link)->assertOk()->assertSee('accept-invitation used');
    }

    public function test_an_expired_link_sends_a_new_one_a_few_times(): void
    {
        // The token depends on the second of the invitation, which each new link sets again.
        $this->freezeTime();
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        [$id, $token] = $this->userAndToken($this->linkSentTo($user));

        for ($i = 0; $i < 3; $i++) {
            app(RequestNewInvitation::class)($id, $token);
        }

        Notification::assertSentToTimes($user, InvitationNotification::class, 4);

        $this->expectRateLimitedBy(InvitationException::class);

        app(RequestNewInvitation::class)($id, $token);
    }

    public function test_inviting_without_the_feature_makes_no_account(): void
    {
        InvitationsPlugin::get()->configure(routeAction: false);

        try {
            InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
            $this->fail('No exception was thrown.');
        } catch (InvitationConfigurationException) {
        }

        $this->assertSame(0, User::where('email', 'jane@example.com')->count());
    }

    public function test_an_email_already_taken_is_refused(): void
    {
        $this->createUser(['email' => 'jane@example.com']);

        $this->expectException(InvitationException::class);

        InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'Jane@example.com']);
    }

    public function test_an_email_taken_while_inviting_is_refused_the_same_way(): void
    {
        // Another request saves the address between the check and the save: committed, unlike a write inside the transaction.
        Guardian::getCurrentOrDefaultFortress()->databaseTransactions(false);
        User::creating(function (User $user) {
            if ($user->email === 'jane@example.com' && User::query()->where('email', 'jane@example.com')->doesntExist()) {
                DB::table('users')->insert(['name' => 'Other', 'email' => 'jane@example.com', 'password' => 'x']);
            }
        });

        try {
            InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
            $this->fail('The taken address was not refused.');
        } catch (InvitationException $exception) {
            $this->assertArrayHasKey('email', $exception->errors());
        }

        Notification::assertNothingSent();
    }

    public function test_an_expired_invitation_is_refused_by_the_action_whatever_the_url(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        [$id, $token] = $this->userAndToken($this->linkSentTo($user));

        $this->travel(73)->hours();

        $this->expectException(InvitationException::class);

        app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);
    }

    public function test_an_expired_invitation_still_asks_for_a_new_one(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        [$id, $token] = $this->userAndToken($this->linkSentTo($user));

        $this->travel(73)->hours();
        app(RequestNewInvitation::class)($id, $token);

        Notification::assertSentToTimes($user, InvitationNotification::class, 2);
    }

    public function test_a_pending_account_can_be_invited_again_and_its_previous_link_stops_working(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $first = $this->linkSentTo($user);
        $this->travel(1)->minutes();

        InvitationsPlugin::get()->invite($user->fresh());

        $this->get($first)->assertSee('accept-invitation invalid');
        Notification::assertSentToTimes($user, InvitationNotification::class, 2);
    }

    public function test_an_account_whose_password_was_chosen_cannot_be_invited_again(): void
    {
        try {
            InvitationsPlugin::get()->invite($this->createUser());
            $this->fail('An account with a password was invited again.');
        } catch (InvitationException $exception) {
            $this->assertSame(['This account already has a password: send it a password reset instead.'], $exception->errors()['email']);
        }
    }

    #[WithFortresses('pruned')]
    public function test_an_invited_user_who_resets_the_password_is_no_longer_pending(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $link = $this->linkSentTo($user);

        app(ResetPassword::class)([
            'token' => Password::broker()->createToken($user),
            'email' => 'jane@example.com',
            'password' => 'Chosen-password-1',
            'password_confirmation' => 'Chosen-password-1',
        ]);

        $this->assertFalse(InvitationsPlugin::get()->isInvitationPending($user->fresh()));
        $this->get($link)->assertSee('accept-invitation used');

        $this->travel(8)->days();
        $this->artisan('guardian:prune')->assertSuccessful();
        $this->assertNotNull($user->fresh());
    }

    public function test_an_invited_user_who_signs_in_with_guardian_another_way_is_no_longer_pending(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

        app(PostAuthenticationFlow::class)->handle($user, false, 'passkey');

        $this->assertFalse(InvitationsPlugin::get()->isInvitationPending($user->fresh()));
    }

    public function test_the_application_signing_in_as_an_invited_user_keeps_it_pending(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

        Guardian::auth()->login($user);

        $this->assertTrue(InvitationsPlugin::get()->isInvitationPending($user->fresh()));
    }

    public function test_the_invitation_is_recorded_with_who_invited(): void
    {
        Event::fake([AccountEventRecorded::class]);
        $admin = $this->createUser();
        $this->actingAs($admin);

        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

        Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user)
            && $event->event === InvitationAccountEvent::InvitationSent
            && $event->details === ['invited_by' => ['type' => $admin->getMorphClass(), 'id' => (string) $admin->id]]
            && $event->event->describe($event->details) === 'Invited');
    }

    public function test_prune_is_scheduled_for_the_invitations_alone(): void
    {
        $this->assertStringNotContainsString('guardian:prune', $this->scheduledCommands());
    }

    #[WithFortresses('pruned')]
    public function test_prune_is_scheduled_when_invitations_are_pruned(): void
    {
        $this->assertStringContainsString('guardian:prune', $this->scheduledCommands());
    }

    protected function scheduledCommands(): string
    {
        return collect($this->app->make(Schedule::class)->events())->map(fn ($event) => $event->command ?? '')->implode('|');
    }

    public function test_the_invitations_of_another_fortress_are_not_listed_revoked_or_pruned(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com', 'can_access' => false]);
        $user->forceFill(['invited_at' => now()->subYear()])->save();

        $this->assertFalse(InvitationsPlugin::get()->isInvitationPending($user->fresh()));
        $this->assertSame('invalid', app(Invitations::class)->linkState(Request::create($this->linkSentTo($user)))[0]);
        $this->artisan('guardian:invitations')->expectsOutputToContain('No pending invitations.')->assertSuccessful();

        try {
            InvitationsPlugin::get()->invite($user->fresh());
            $this->fail('The invitation of another fortress was sent again.');
        } catch (InvitationException $exception) {
            $this->assertSame(InvitationException::notPending()->getMessage(), $exception->getMessage());
        }

        $this->assertSame(0, app(Invitations::class)->prune(Guardian::getCurrentOrDefaultFortress()));
        $this->assertNotNull(User::find($user->getKey()));
    }

    #[WithFortresses('byUsername')]
    public function test_an_account_without_an_e_mail_cannot_be_invited(): void
    {
        try {
            InvitationsPlugin::get()->invite(['name' => 'Jane', 'username' => 'jane1']);
            $this->fail('An account nobody can open was made.');
        } catch (InvitationException $exception) {
            $this->assertSame(InvitationException::noEmail()->getMessage(), $exception->getMessage());
        }

        $this->assertNull(User::firstWhere('username', 'jane1'));
    }

    protected function oneNewLink(): array
    {
        return [Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make(resendMaxAttempts: 1))];
    }

    #[WithFortresses('oneNewLink')]
    public function test_how_many_new_links_an_expired_one_asks_for_is_up_to_the_fortress(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        [$id, $token] = $this->userAndToken($this->linkSentTo($user));
        app(RequestNewInvitation::class)($id, $token);
        $token = app(Invitations::class)->tokenFor(Guardian::getCurrentOrDefaultFortress(), $user->fresh());

        $this->expectRateLimitedBy(InvitationException::class);

        app(RequestNewInvitation::class)($id, $token);
    }

    public function test_an_account_taken_names_the_field_in_the_language_of_the_user(): void
    {
        $this->createUser(['email' => 'jane@example.com']);
        app()->setLocale('pt_BR');

        try {
            InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
            $this->fail('A second account was made.');
        } catch (InvitationException $exception) {
            $this->assertStringContainsString('E-mail', $exception->errors()['email'][0]);
        }
    }

    public function test_accepting_signs_out_whoever_had_the_account(): void
    {
        $revoked = [];
        Event::listen(RevokingAccess::class, function (RevokingAccess $event) use (&$revoked) {
            $revoked[] = [$event->user->getKey(), $event->everywhere];
        });
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com', 'remember_token' => 'old']);
        [$id, $token] = $this->userAndToken($this->linkSentTo($user));

        app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1']);

        $user->refresh();
        $this->assertNull($user->invited_at);
        $this->assertNotSame('old', $user->remember_token);
        // This browser keeps the session accepting it signed in.
        $this->assertSame([[$user->getKey(), false]], $revoked);
    }

    public function test_accepting_lets_the_plugins_save_columns_with_the_password(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        Guardian::getCurrentOrDefaultFortress()->savingPassword(fn ($user, string $password, string $reason) => ['name' => "{$reason}: {$password}"]);
        [$id, $token] = $this->userAndToken($this->linkSentTo($user));

        app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1']);

        $this->assertSame('invitation: Chosen-password-1', $user->fresh()->name);
    }

    public function test_the_invitations_and_their_acceptance_are_recorded(): void
    {
        Event::fake([AccountEventRecorded::class]);
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        InvitationsPlugin::get()->invite($user->fresh());
        [$id, $token] = $this->userAndToken($this->linkSentTo($user));
        app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1']);

        $this->assertSame(
            ['Invited', 'A new invitation link was sent', 'Joined by invitation', 'Signed in with the invitation link'],
            Event::dispatched(AccountEventRecorded::class)->map(fn (array $args) => $args[0]->event->describe($args[0]->details))->values()->all(),
        );
    }

    public function test_the_invitation_events_are_kept_by_default_and_are_no_failures(): void
    {
        foreach (InvitationAccountEvent::cases() as $event) {
            $this->assertTrue($event->isKeptByDefault());
            $this->assertFalse($event->isFailure());
        }
    }

    public function test_pending_invitations_can_be_listed_and_revoked(): void
    {
        Event::fake([InvitationRevoked::class]);
        $jane = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $this->createUser(['email' => 'john@example.com']);
        $link = $this->linkSentTo($jane);

        $this->assertSame(['jane@example.com'], InvitationsPlugin::get()->pendingInvitations()->pluck('email')->all());
        $this->assertTrue(InvitationsPlugin::get()->isInvitationPending($jane));

        InvitationsPlugin::get()->revokeInvitation($jane);

        $this->assertNull(User::firstWhere('email', 'jane@example.com'));
        $this->get($link)->assertSee('accept-invitation invalid');
        Event::assertDispatched(InvitationRevoked::class, fn ($event) => $event->user->is($jane) && ! $event->pruned);

        $this->expectException(InvitationException::class);
        InvitationsPlugin::get()->revokeInvitation(User::firstWhere('email', 'john@example.com'));
    }

    #[WithFortresses('pruned')]
    public function test_prune_goes_through_every_invitation_not_accepted_in_time(): void
    {
        Event::fake([InvitationRevoked::class]);
        $now = now();
        $rows = [];

        // The first one invited last: ordered by the date, it would come after the first page.
        for ($i = 1; $i <= 1001; $i++) {
            $rows[] = [
                'name' => "User {$i}", 'email' => "user{$i}@example.com", 'password' => 'x', 'can_access' => true,
                'invited_at' => $now->copy()->subDays(10)->addSeconds($i === 1 ? 5000 : $i),
            ];
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            User::query()->insert($chunk);
        }

        $this->artisan('guardian:prune')->assertSuccessful();

        $this->assertSame(0, User::query()->count());
        Event::assertDispatched(InvitationRevoked::class, fn ($event) => $event->pruned);
    }

    #[WithFortresses('pruned')]
    public function test_prune_deletes_the_invitations_not_accepted_in_time(): void
    {
        $old = InvitationsPlugin::get()->invite(['name' => 'Old', 'email' => 'old@example.com']);
        $this->travel(8)->days();
        InvitationsPlugin::get()->invite(['name' => 'New', 'email' => 'new@example.com']);
        $this->createUser(['email' => 'active@example.com', 'created_at' => now()->subYear()]);

        $this->artisan('guardian:prune')->assertSuccessful();

        $this->assertNull($old->fresh());
        $this->assertSame(['active@example.com', 'new@example.com'], User::query()->orderBy('email')->pluck('email')->all());
    }

    protected function pruned(): array
    {
        return [Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make(pruneAfterDays: 7))];
    }

    /**
     * The page the link opens. Livewire tests do not go through its route, which the HTTP tests cover.
     */
    protected function opening(string $state, $user, string $link, ?int $expires = null)
    {
        [$id, $token] = $this->userAndToken($link);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        $this->app->instance(Invitations::class, new class($state, $user) extends Invitations
        {
            public function __construct(protected string $state, protected $user) {}

            public function linkState(Request $request): array
            {
                return [$this->state, $this->user];
            }
        });

        return Livewire::withQueryParams(['user' => $id, 'token' => $token, 'expires' => $expires ?? $query['expires']])->test(AcceptInvitationPage::class);
    }

    public function test_the_livewire_page_chooses_the_password(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

        $this->opening('valid', $user, $this->linkSentTo($user))
            ->assertSet('email', 'jane@example.com')
            ->set('password', 'Chosen-password-1')
            ->set('password_confirmation', 'Chosen-password-1')
            ->call('submit')
            ->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_the_livewire_page_opened_before_the_link_expired_refuses_after(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $page = $this->opening('valid', $user, $this->linkSentTo($user));

        $this->travel(73)->hours();

        $page->set('password', 'Chosen-password-1')
            ->set('password_confirmation', 'Chosen-password-1')
            ->call('submit')
            ->assertSet('state', 'expired');

        $this->assertGuest();
    }

    public function test_the_livewire_page_refuses_an_invitation_that_expired_before_its_link(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $page = $this->opening('valid', $user, $this->linkSentTo($user), expires: now()->addDays(30)->getTimestamp());

        $this->travel(73)->hours();

        $page->set('password', 'Chosen-password-1')
            ->set('password_confirmation', 'Chosen-password-1')
            ->call('submit')
            ->assertSet('state', 'expired')
            ->assertHasNoErrors();

        $this->assertGuest();
    }

    public function test_the_livewire_page_of_an_expired_link_sends_a_new_one(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

        $this->opening('expired', $user, $this->linkSentTo($user))->call('resend')->assertHasNoErrors();

        Notification::assertSentToTimes($user, InvitationNotification::class, 2);
    }

    public function test_the_command_invites_a_pending_account_again(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

        $this->artisan('guardian:invite', ['email' => 'Jane@example.com'])
            ->expectsOutput('Sent a new invitation to jane@example.com.')
            ->assertSuccessful();

        Notification::assertSentToTimes($user, InvitationNotification::class, 2);
    }

    public function test_the_command_does_not_invite_again_the_account_of_another_fortress(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com', 'can_access' => false]);

        $this->artisan('guardian:invite', ['email' => 'jane@example.com'])->assertFailed();

        Notification::assertSentToTimes($user, InvitationNotification::class, 1);
    }

    public function test_the_command_refuses_a_taken_email(): void
    {
        $this->createUser(['email' => 'jane@example.com']);

        $this->artisan('guardian:invite', ['email' => 'jane@example.com'])->assertFailed();
    }

    public function test_the_command_invites(): void
    {
        $this->artisan('guardian:invite', ['email' => 'jane@example.com', '--name' => 'Jane'])
            ->expectsOutput('Invited jane@example.com.')
            ->assertSuccessful();

        Notification::assertSentTo(User::firstWhere('email', 'jane@example.com'), InvitationNotification::class);
    }

    #[WithFortresses('byUsername')]
    public function test_the_command_needs_the_login_when_it_is_not_the_email(): void
    {
        $this->artisan('guardian:invite', ['email' => 'jane@example.com'])->assertFailed();

        $this->artisan('guardian:invite', ['email' => 'jane@example.com', '--login' => 'jane', '--set' => ['can_access=1']])->assertSuccessful();

        $this->assertSame('jane', User::firstWhere('email', 'jane@example.com')->username);
    }

    public function test_the_command_lists_the_pending_invitations(): void
    {
        InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $this->createUser(['email' => 'john@example.com']);

        $this->artisan('guardian:invitations')
            ->expectsOutputToContain('jane@example.com')
            ->doesntExpectOutputToContain('john@example.com')
            ->assertSuccessful();

        $this->travel(73)->hours();

        $this->artisan('guardian:invitations')->expectsOutputToContain('expired')->assertSuccessful();
    }

    public function test_the_command_revokes_invitations(): void
    {
        InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $this->createUser(['email' => 'john@example.com']);

        $this->artisan('guardian:invitations', ['--revoke' => ['Jane@example.com']])
            ->expectsOutput('Revoked the invitation of jane@example.com.')
            ->assertSuccessful();

        $this->assertNull(User::firstWhere('email', 'jane@example.com'));

        $this->artisan('guardian:invitations', ['--revoke' => ['john@example.com', 'nobody@example.com']])
            ->expectsOutput('john@example.com has no pending invitation.')
            ->expectsOutput('Users not found: nobody@example.com')
            ->assertFailed();

        $this->artisan('guardian:invitations')->expectsOutput('No pending invitations.')->assertSuccessful();
    }
}
