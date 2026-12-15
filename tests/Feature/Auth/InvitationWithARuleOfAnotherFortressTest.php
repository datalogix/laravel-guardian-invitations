<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianInvitations\Actions\AcceptInvitation;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Tests\Concerns\ReadsInvitationLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(ReadsInvitationLinks::class);

defineEnvironment(function () {
    // The transaction levels the rule of the other fortress ran in.
    $this->levels = [];

    $this->withFortresses(fn (): array => [
        Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make()),
        Fortress::make()->basic()->default(false)->newPasswordRules('level', function (): array {
            $this->levels[] = DB::transactionLevel();

            return ['min:8'];
        }),
    ]);
});

test('the rules of the other fortresses run before the transaction opens', function () {
    Notification::fake();
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
    [$id, $token] = $this->userAndToken($this->linkSentTo($user));
    $level = DB::transactionLevel();

    app(AcceptInvitation::class)($id, $token, ['password' => 'Chosen-password-1', 'password_confirmation' => 'Chosen-password-1']);

    expect($this->levels)->toBe([$level])
        ->and(Hash::check('Chosen-password-1', $user->fresh()->password))->toBeTrue();
});
