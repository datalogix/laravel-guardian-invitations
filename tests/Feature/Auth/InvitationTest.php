<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Auth;

use Datalogix\Guardian\Enums\Identifier;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Events\RevokingAccess;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlow;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\Guardian\Testing\Fixtures\BareGuard;
use Datalogix\Guardian\Testing\Fixtures\SoftDeletingUser;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianInvitations\Actions\AcceptInvitation;
use Datalogix\GuardianInvitations\Actions\RequestNewInvitation;
use Datalogix\GuardianInvitations\Enums\InvitationAccountEvent;
use Datalogix\GuardianInvitations\Events\InvitationAccepted;
use Datalogix\GuardianInvitations\Events\InvitationRevoked;
use Datalogix\GuardianInvitations\Exceptions\InvitationConfigurationException;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Notifications\InvitationNotification;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Datalogix\GuardianInvitations\Tests\Concerns\ReadsInvitationLinks;
use Exception;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(ReadsInvitationLinks::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make())]);
});

beforeEach(function () {
    Notification::fake();
});

function scheduledCommands(): string
{
    return collect(app(Schedule::class)->events())->map(fn ($event) => $event->command ?? '')->implode('|');
}

test('the invited_at migration is loaded', function () {
    expect(implode('|', $this->loadedMigrations()))->toContain('add_invited_at_column_to_users_table');
});

test('inviting makes the account and e-mails the link', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'Jane@Example.com']);

    expect($user->email)->toBe('jane@example.com');
    expect($this->linkSentTo($user))->not->toBeNull();
    expect($user->email_verified_at)->toBeNull();
});

test('the link opens the page for that account', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

    $this->get($this->linkSentTo($user))->assertOk()->assertSee('accept-invitation valid jane@example.com');
})->group('livewire');

test('choosing the password logs in and verifies the email', function () {
    Event::fake([InvitationAccepted::class]);
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    [$id, $token] = $this->userAndToken($this->linkSentTo($user));

    $result = app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);

    expect($result)->toEqual(PostAuthenticationFlowResult::authenticated());
    $this->assertAuthenticatedAs($user);
    expect(Hash::check('Chosen-password-1', $user->fresh()->password))->toBeTrue();
    expect($user->fresh()->email_verified_at)->not->toBeNull();
    Event::assertDispatched(InvitationAccepted::class);
});

test('the link stops working once a password is chosen', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    [$id, $token] = $this->userAndToken($this->linkSentTo($user));
    app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);
    $this->app['auth']->guard()->logout();

    $this->expectException(InvitationException::class);

    app(AcceptInvitation::class)($id, $token, ['password' => 'Another-password-2', 'password_confirmation' => 'Another-password-2']);
});

/**
 * The action of a request that checked the link before another one used it: it holds the user as it was then.
 */
function acceptingWith(Model $checked): AcceptInvitation
{
    return new class($checked) extends AcceptInvitation
    {
        public function __construct(protected Model $checked)
        {
            parent::__construct(app(Invitations::class), app(PostAuthenticationFlow::class));
        }

        public function invitedUser(string|int $userId, string $token, bool $evenExpired = false): Model
        {
            return $this->checked;
        }
    };
}

test('a link used by two requests at once chooses the password once', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    [$id, $token] = $this->userAndToken($this->linkSentTo($user));
    $checked = app(AcceptInvitation::class)->invitedUser($id, $token);

    app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);
    $this->app['auth']->guard()->logout();

    expect(fn () => acceptingWith($checked)($id, $token, ['password' => 'Another-password-2', 'password_confirmation' => 'Another-password-2']))
        ->toThrow(InvitationException::class);
    expect(Hash::check('Chosen-password-1', $user->fresh()->password))->toBeTrue();
    $this->assertGuest();
});

test('a link of a user deleted after the check chooses no password', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    [$id, $token] = $this->userAndToken($this->linkSentTo($user));
    $checked = app(AcceptInvitation::class)->invitedUser($id, $token);
    $user->delete();

    expect(fn () => acceptingWith($checked)($id, $token, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']))
        ->toThrow(InvitationException::class);
    $this->assertGuest();
});

test('the link survives a key rotation', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $link = $this->linkSentTo($user);
    config(['app.previous_keys' => [config('app.key')], 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);

    $this->get($link)->assertOk()->assertSee('accept-invitation valid jane@example.com');
    [$id, $token] = $this->userAndToken($link);
    app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);
    $this->assertAuthenticatedAs($user);
})->group('livewire');

test('a tampered link is not valid', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

    $this->get($this->linkSentTo($user).'x')->assertOk()->assertSee('accept-invitation invalid');
})->group('livewire');

test('an expired link offers a new one', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $link = $this->linkSentTo($user);

    $this->travel(73)->hours();

    $this->get($link)->assertOk()->assertSee('accept-invitation expired jane@example.com');
})->group('livewire');

test('a link whose password was chosen says so', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $link = $this->linkSentTo($user);
    [$id, $token] = $this->userAndToken($link);
    app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);
    $this->app['auth']->guard()->logout();

    $this->get($link)->assertOk()->assertSee('accept-invitation used');
})->group('livewire');

test('an expired link sends a new one a few times', function () {
    // The token depends on the second of the invitation, which each new link sets again.
    $this->freezeTime();
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    [$id, $token] = $this->userAndToken($this->linkSentTo($user));

    for ($i = 0; $i < 3; $i++) {
        app(RequestNewInvitation::class)($id, $token);
    }

    Notification::assertSentToTimes($user, InvitationNotification::class, 4);

    $this->expectRateLimited(InvitationException::class);

    app(RequestNewInvitation::class)($id, $token);
});

test('inviting without the feature makes no account', function () {
    InvitationsPlugin::get()->configure(acceptInvitation: false);

    try {
        InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $this->fail('No exception was thrown.');
    } catch (InvitationConfigurationException) {
    }

    expect(User::where('email', 'jane@example.com')->count())->toBe(0);
});

test('an email already taken is refused', function () {
    $this->createUser(['email' => 'jane@example.com']);

    $this->expectException(InvitationException::class);

    InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'Jane@example.com']);
});

test('an invalid email is refused', function () {
    try {
        InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'not-an-email']);
        $this->fail('The address was not refused.');
    } catch (InvitationException $exception) {
        expect($exception->errors())->toHaveKey('email');
    }

    expect(User::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('an email of a soft deleted account is refused', function () {
    Schema::table('users', fn (Blueprint $table) => $table->softDeletes());
    config(['auth.providers.users.model' => SoftDeletingUser::class]);
    SoftDeletingUser::create(['name' => 'Old', 'email' => 'jane@example.com', 'password' => 'x'])->delete();

    try {
        InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'Jane@example.com']);
        $this->fail('The address of the deleted account was not refused.');
    } catch (InvitationException $exception) {
        expect($exception->errors())->toBe(InvitationException::taken(Identifier::Email)->errors());
    }

    Notification::assertNothingSent();
});

test('an email taken while inviting is refused the same way', function () {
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
        expect($exception->errors())->toHaveKey('email');
    }

    Notification::assertNothingSent();
});

test('an expired invitation is refused by the action whatever the url', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    [$id, $token] = $this->userAndToken($this->linkSentTo($user));

    $this->travel(73)->hours();

    $this->expectException(InvitationException::class);

    app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);
});

test('an expired invitation still asks for a new one', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    [$id, $token] = $this->userAndToken($this->linkSentTo($user));

    $this->travel(73)->hours();
    app(RequestNewInvitation::class)($id, $token);

    Notification::assertSentToTimes($user, InvitationNotification::class, 2);
});

test('a pending account can be invited again and its previous link stops working', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $first = $this->linkSentTo($user);
    $this->travel(1)->minutes();

    InvitationsPlugin::get()->invite($user->fresh());

    $this->get($first)->assertSee('accept-invitation invalid');
    Notification::assertSentToTimes($user, InvitationNotification::class, 2);
})->group('livewire');

test('an account whose password was chosen cannot be invited again', function () {
    try {
        InvitationsPlugin::get()->invite($this->createUser());
        $this->fail('An account with a password was invited again.');
    } catch (InvitationException $exception) {
        expect($exception->errors()['email'])->toBe(['This account already has a password: send it a password reset instead.']);
    }
});

test('an invited user who logs in with guardian another way is no longer pending', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

    app(PostAuthenticationFlow::class)->handle(new LoginAttempt($user, false, 'passkey'));

    expect(InvitationsPlugin::get()->isInvitationPending($user->fresh()))->toBeFalse();
});

test('the application logging in as an invited user keeps it pending', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

    Guardian::auth()->login($user);

    expect(InvitationsPlugin::get()->isInvitationPending($user->fresh()))->toBeTrue();
});

test('the invitation is recorded with who invited', function () {
    Event::fake([AccountEventRecorded::class]);
    $admin = $this->createUser();
    $this->actingAs($admin);

    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);

    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user)
        && $event->type === InvitationAccountEvent::InvitationSent
        && $event->details === ['invited_by' => ['type' => $admin->getMorphClass(), 'id' => (string) $admin->id]]
        && $event->type->describe($event->details) === 'Invited');
});

test('prune is scheduled for the invitations alone', function () {
    expect(scheduledCommands())->not->toContain('guardian:prune');
});

test('the invitations of another fortress are not listed revoked or pruned', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $user->forceFill(['can_access' => false, 'invited_at' => now()->subYear()])->save();

    expect(InvitationsPlugin::get()->isInvitationPending($user->fresh()))->toBeFalse();
    expect(app(Invitations::class)->linkState(Request::create($this->linkSentTo($user)))[0])->toBe('invalid');
    $this->artisan('guardian:invitations')->expectsOutputToContain('No pending invitations.')->assertSuccessful();

    try {
        InvitationsPlugin::get()->invite($user->fresh());
        $this->fail('The invitation of another fortress was sent again.');
    } catch (InvitationException $exception) {
        expect($exception->getMessage())->toBe(InvitationException::notPending()->getMessage());
    }

    expect(app(Invitations::class)->prune(Guardian::getCurrentOrDefaultFortress()))->toBe(0);
    expect(User::find($user->getKey()))->not->toBeNull();
});

test('a user the fortress keeps out is not invited', function () {
    try {
        InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com', 'can_access' => false]);
        $this->fail('A user the fortress keeps out was invited.');
    } catch (InvitationException $exception) {
        expect($exception->errors())->toBe(InvitationException::cannotAccess()->errors());
    }

    expect(User::firstWhere('email', 'jane@example.com'))->toBeNull();
    Notification::assertNothingSent();
});

test('an account taken names the field in the language of the user', function () {
    $this->createUser(['email' => 'jane@example.com']);
    app()->setLocale('pt_BR');

    try {
        InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        $this->fail('A second account was made.');
    } catch (InvitationException $exception) {
        expect($exception->errors()['email'][0])->toContain('E-mail');
    }
});

test('accepting logs out whoever had the account', function () {
    $revoked = [];
    Event::listen(RevokingAccess::class, function (RevokingAccess $event) use (&$revoked) {
        $revoked[] = [$event->user->getKey(), $event->everywhere];
    });
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com', 'remember_token' => 'old']);
    [$id, $token] = $this->userAndToken($this->linkSentTo($user));

    app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1']);

    $user->refresh();
    expect($user->invited_at)->toBeNull();
    expect($user->remember_token)->not->toBe('old');
    // This browser keeps the session accepting it logged in.
    expect($revoked)->toBe([[$user->getKey(), false]]);
});

test('accepting lets the plugins save columns with the password', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    Guardian::getCurrentOrDefaultFortress()->savingPassword('reason', fn ($user, string $password, string $reason) => ['name' => "{$reason}: {$password}"]);
    [$id, $token] = $this->userAndToken($this->linkSentTo($user));

    app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1']);

    expect($user->fresh()->name)->toBe('invitation: Chosen-password-1');
});

test('the invitations and their acceptance are recorded', function () {
    Event::fake([AccountEventRecorded::class]);
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    InvitationsPlugin::get()->invite($user->fresh());
    [$id, $token] = $this->userAndToken($this->linkSentTo($user));
    app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1']);

    expect(Event::dispatched(AccountEventRecorded::class)->map(fn (array $args) => $args[0]->type->describe($args[0]->details))->values()->all())->toBe(['Invited', 'A new invitation link was sent', 'Joined by invitation', 'Logged in with the invitation link']);
});

test('the invitation events are kept by default and are no failures', function () {
    foreach (InvitationAccountEvent::cases() as $event) {
        expect($event->isKeptByDefault())->toBeTrue();
        expect($event->isFailure())->toBeFalse();
    }
});

test('an invitation accepted after it was read is not revoked', function () {
    Event::fake([InvitationRevoked::class]);
    $read = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    [$id, $token] = $this->userAndToken($this->linkSentTo($read));
    app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);

    expect(fn () => InvitationsPlugin::get()->revokeInvitation($read))
        ->toThrow(InvitationException::class, InvitationException::notPending()->getMessage());

    expect($read->fresh())->not->toBeNull();
    Event::assertNotDispatched(InvitationRevoked::class);
});

test('pending invitations can be listed and revoked', function () {
    Event::fake([InvitationRevoked::class]);
    $jane = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $this->createUser(['email' => 'john@example.com']);
    $link = $this->linkSentTo($jane);

    expect(InvitationsPlugin::get()->pendingInvitations()->pluck('email')->all())->toBe(['jane@example.com']);
    expect(InvitationsPlugin::get()->isInvitationPending($jane))->toBeTrue();

    InvitationsPlugin::get()->revokeInvitation($jane);

    expect(User::firstWhere('email', 'jane@example.com'))->toBeNull();
    $this->get($link)->assertSee('accept-invitation invalid');
    Event::assertDispatched(InvitationRevoked::class, fn ($event) => $event->user->is($jane) && ! $event->pruned);

    $this->expectException(InvitationException::class);
    InvitationsPlugin::get()->revokeInvitation(User::firstWhere('email', 'john@example.com'));
})->group('livewire');

test('the plugin tells its fortress and column', function () {
    expect(InvitationsPlugin::get()->getFortress())->toBe(Guardian::getDefaultFortress());
    expect(InvitationsPlugin::get()->getColumn())->toBe('invited_at');
});

test('a guard without a user provider finds no invited user', function () {
    Auth::extend('bare', fn () => new BareGuard);
    config(['auth.guards.bare' => ['driver' => 'bare']]);
    Guardian::setCurrentFortress(Fortress::make()->id('bare')->guard('bare'));

    expect(app(AcceptInvitation::class)->findUser(1))->toBeNull();
});

test('a conflict while inviting again is not hidden', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    User::saving(fn () => throw new UniqueConstraintViolationException('sqlite', 'update users', [], new Exception('UNIQUE constraint failed')));

    $this->expectException(UniqueConstraintViolationException::class);

    InvitationsPlugin::get()->invite($user->fresh());
});
