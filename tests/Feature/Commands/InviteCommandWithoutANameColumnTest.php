<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Commands;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make())]);
});

beforeEach(function () {
    Notification::fake();
    Schema::table('users', fn (Blueprint $table) => $table->dropColumn('name'));
});

test('the command invites without a name', function () {
    $this->artisan('guardian:invite', ['email' => 'jane@example.com'])
        ->expectsOutput('Invited jane@example.com.')
        ->assertSuccessful();

    expect(User::query()->where('email', 'jane@example.com')->exists())->toBeTrue();
});

test('the command refuses a name it cannot keep', function () {
    $this->artisan('guardian:invite', ['email' => 'jane@example.com', '--name' => 'Jane'])
        ->expectsOutput('The users table has no `name` column: leave --name out.')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});
