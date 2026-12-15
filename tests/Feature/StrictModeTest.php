<?php

namespace Datalogix\GuardianInvitations\Tests\Feature;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Actions\ResetPassword;
use Datalogix\Guardian\Events\CollectingUserData;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;

use function Orchestra\Testbench\Pest\defineEnvironment;

// Applications often run with `Model::shouldBeStrict()`: the plugin must not read its column on a table that lacks it,
// like one of a fortress without invitations.

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->default()->plugin(InvitationsPlugin::make())]);
});

beforeEach(function () {
    Notification::fake();
    User::query()->insert(['name' => 'Jane', 'email' => 'jane@example.com', 'password' => Hash::make('secret123'), 'can_access' => true]);

    foreach (['invited_at', 'name'] as $column) {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn($column));
    }

    Model::preventAccessingMissingAttributes();
});

afterEach(function () {
    Model::preventAccessingMissingAttributes(false);
});

test('logging in', function () {
    app(Login::class)(['identifier' => 'jane@example.com', 'password' => 'secret123']);

    $this->assertAuthenticated();
});

test('resetting the password', function () {
    app(ResetPassword::class)([
        'token' => Password::broker()->createToken(User::firstWhere('email', 'jane@example.com')),
        'email' => 'jane@example.com',
        'password' => 'Chosen-password-1',
        'password_confirmation' => 'Chosen-password-1',
    ]);

    expect(Hash::check('Chosen-password-1', User::firstWhere('email', 'jane@example.com')->password))->toBeTrue();
});

test('collecting the data of the user', function () {
    event($collecting = new CollectingUserData(Guardian::getCurrentOrDefaultFortress(), User::firstWhere('email', 'jane@example.com')));

    expect($collecting->sections())->toBe([]);
});
