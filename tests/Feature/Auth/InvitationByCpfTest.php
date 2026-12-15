<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\Enums\CpfIdentifier;
use Datalogix\Guardian\Testing\Fixtures\User;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->admin()->default()->identifierType(CpfIdentifier::Cpf)->plugin(InvitationsPlugin::make())]);
});

beforeEach(function () {
    Notification::fake();
});

test('an identifier the identifier type refuses is refused', function () {
    try {
        InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com', 'cpf' => '123']);
        $this->fail('An account that could never log in was made.');
    } catch (InvitationException $exception) {
        expect($exception->errors()['cpf'][0])->toContain('CPF');
    }

    expect(User::query()->count())->toBe(0);
});

test('the login is normalized by the identifier', function () {
    $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com', 'cpf' => '529.982.247-25']);

    expect($user->cpf)->toBe('52998224725');
});

test('a login already taken is refused', function () {
    $this->createUser(['email' => 'john@example.com', 'cpf' => '52998224725']);

    try {
        InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com', 'cpf' => '529.982.247-25']);
        $this->fail('A second account was made.');
    } catch (InvitationException $exception) {
        expect($exception->errors())->toBe(InvitationException::taken(CpfIdentifier::Cpf)->errors());
    }
});
