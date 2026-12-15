<?php

namespace Datalogix\GuardianInvitations\Exceptions;

use Datalogix\Guardian\Contracts\IdentifierType;
use Datalogix\Guardian\Exceptions\Concerns\HasRateLimitedMessage;
use Illuminate\Validation\ValidationException;

class InvitationException extends ValidationException
{
    use HasRateLimitedMessage;

    public static function rateLimited(int $seconds): static
    {
        return static::withRateLimitedMessage('password', $seconds);
    }

    public static function taken(IdentifierType $identifier): static
    {
        return static::withMessages([
            $identifier->value => [__('An account already exists with this :field.', ['field' => $identifier->label()])],
        ]);
    }

    public static function hasPassword(): static
    {
        return static::withMessages([
            'email' => [__('This account already has a password: send it a password reset instead.')],
        ]);
    }

    public static function noEmail(): static
    {
        return static::withMessages([
            'email' => [__('This account has no e-mail to send the invitation to.')],
        ]);
    }

    public static function cannotAccess(): static
    {
        return static::withMessages([
            'email' => [__('This account would not be allowed to log in here, so it was not invited.')],
        ]);
    }

    public static function notPending(): static
    {
        return static::withMessages([
            'email' => [__('This account has no pending invitation.')],
        ]);
    }

    public static function invalid(): static
    {
        return static::withMessages([
            'password' => [__('This invitation is no longer valid. Ask for another one.')],
        ]);
    }
}
