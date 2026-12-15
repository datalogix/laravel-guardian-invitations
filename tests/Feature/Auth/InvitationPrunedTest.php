<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Auth;

use Datalogix\Guardian\Actions\ResetPassword;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianInvitations\Events\InvitationRevoked;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Datalogix\GuardianInvitations\Tests\Concerns\ReadsInvitationLinks;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(ReadsInvitationLinks::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make(pruneAfterDays: 7))]);
});

beforeEach(function () {
    Notification::fake();
});

function scheduledCommandsOfThePrunedFortress(): string
{
    return collect(app(Schedule::class)->events())->map(fn ($event) => $event->command ?? '')->implode('|');
}

test('an invited user who resets the password is no longer pending', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $link = $this->linkSentTo($user);

    app(ResetPassword::class)([
        'token' => Password::broker()->createToken($user),
        'email' => 'jane@example.com',
        'password' => 'Chosen-password-1',
        'password_confirmation' => 'Chosen-password-1',
    ]);

    expect(InvitationsPlugin::get()->isInvitationPending($user->fresh()))->toBeFalse();
    $this->get($link)->assertSee('accept-invitation used');

    $this->travel(8)->days();
    $this->artisan('guardian:prune')->assertSuccessful();
    expect($user->fresh())->not->toBeNull();
})->group('livewire');

test('prune is scheduled when invitations are pruned', function () {
    expect(scheduledCommandsOfThePrunedFortress())->toContain('guardian:prune');
});

test('prune goes through every invitation not accepted in time', function () {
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

    expect(User::query()->count())->toBe(0);
    Event::assertDispatched(InvitationRevoked::class, fn ($event) => $event->pruned);
});

test('prune deletes the invitations not accepted in time', function () {
    $old = InvitationsPlugin::get()->invite(['name' => 'Old', 'email' => 'old@example.com']);
    $this->travel(8)->days();
    InvitationsPlugin::get()->invite(['name' => 'New', 'email' => 'new@example.com']);
    $this->createUser(['email' => 'active@example.com', 'created_at' => now()->subYear()]);

    $this->artisan('guardian:prune')->assertSuccessful();

    expect($old->fresh())->toBeNull();
    expect(User::query()->orderBy('email')->pluck('email')->all())->toBe(['active@example.com', 'new@example.com']);
});

test('prune keeps an account accepted or invited again after it was read', function () {
    Event::fake([InvitationRevoked::class]);

    foreach (['accepted', 'again', 'old'] as $name) {
        InvitationsPlugin::get()->invite(['name' => $name, 'email' => "{$name}@example.com"]);
    }

    $this->travel(8)->days();

    // Another request, right after prune() read them: the models it holds still tell the old date.
    User::retrieved(function (User $user): void {
        match ($user->name) {
            'accepted' => DB::table('users')->where('id', $user->id)->update(['invited_at' => null]),
            'again' => DB::table('users')->where('id', $user->id)->update(['invited_at' => now()]),
            default => null,
        };
    });

    expect(app(Invitations::class)->prune(Guardian::getCurrentOrDefaultFortress()))->toBe(1);
    expect(DB::table('users')->orderBy('email')->pluck('name')->all())->toBe(['accepted', 'again']);
    Event::assertDispatchedTimes(InvitationRevoked::class, 1);
});

test('prune takes the days given to the command', function () {
    $old = InvitationsPlugin::get()->invite(['name' => 'Old', 'email' => 'old@example.com']);
    $this->travel(4)->days();

    $this->artisan('guardian:prune', ['--days' => ['invitations=3']])->assertSuccessful();

    expect($old->fresh())->toBeNull();
});

test('prune leaves the invitations of another fortress', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    $user->forceFill(['can_access' => false, 'invited_at' => now()->subYear()])->save();

    expect(app(Invitations::class)->prune(Guardian::getCurrentOrDefaultFortress()))->toBe(0);
    expect(User::find($user->getKey()))->not->toBeNull();
});
