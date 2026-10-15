<?php

namespace Datalogix\GuardianInvitations\Tests\Feature;

use Datalogix\Guardian\Actions\Login;
use Datalogix\Guardian\Actions\ResetPassword;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Tests\TestCase;
use Datalogix\GuardianPluginKit\Events\CollectingUserData;
use Datalogix\GuardianPluginKit\Testing\Fixtures\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;

/**
 * Applications often run with `Model::shouldBeStrict()`: the plugin must not read its column on a table that lacks it,
 * like one of a fortress without invitations.
 */
class StrictModeTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->basic()->default()->plugin(InvitationsPlugin::make())];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        User::query()->insert(['name' => 'Jane', 'email' => 'jane@example.com', 'password' => Hash::make('secret123'), 'can_access' => true]);

        foreach (['invited_at', 'name'] as $column) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn($column));
        }

        Model::preventAccessingMissingAttributes();
    }

    protected function tearDown(): void
    {
        Model::preventAccessingMissingAttributes(false);

        parent::tearDown();
    }

    public function test_signing_in(): void
    {
        app(Login::class)(['login' => 'jane@example.com', 'password' => 'secret123']);

        $this->assertAuthenticated();
    }

    public function test_resetting_the_password(): void
    {
        app(ResetPassword::class)([
            'token' => Password::broker()->createToken(User::firstWhere('email', 'jane@example.com')),
            'email' => 'jane@example.com',
            'password' => 'Chosen-password-1',
            'password_confirmation' => 'Chosen-password-1',
        ]);

        $this->assertTrue(Hash::check('Chosen-password-1', User::firstWhere('email', 'jane@example.com')->password));
    }

    public function test_collecting_the_data_of_the_user(): void
    {
        event($collecting = new CollectingUserData(Guardian::getCurrentOrDefaultFortress(), User::firstWhere('email', 'jane@example.com')));

        $this->assertSame([], $collecting->sections);
    }
}
