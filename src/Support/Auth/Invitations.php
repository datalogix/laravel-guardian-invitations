<?php

namespace Datalogix\GuardianInvitations\Support\Auth;

use Datalogix\Guardian\Contracts\IdentifierType;
use Datalogix\Guardian\Enums\Identifier;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\AuthenticatableType;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\Guardian\Support\Security\KeyedHash;
use Datalogix\GuardianInvitations\Actions\AcceptInvitation;
use Datalogix\GuardianInvitations\Enums\InvitationAccountEvent;
use Datalogix\GuardianInvitations\Events\InvitationRevoked;
use Datalogix\GuardianInvitations\Exceptions\InvitationConfigurationException;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Notifications\InvitationNotification;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Accounts made for someone, who chooses the password from a link sent by e-mail. They stay pending,
 * with `invited_at`, until it is chosen. The link is bound to that date and to the password the account
 * has, so inviting again or choosing a password makes the previous links stop working.
 */
class Invitations
{
    /**
     * @param  array<string, mixed>|(Model&Authenticatable)  $user  The attributes of a new account, or a pending one to invite again.
     * @return Model&Authenticatable
     */
    public function invite(Fortress $fortress, array|Model $user): Model
    {
        // Checked before making the account: otherwise it would be left without a link to choose its password.
        if (! InvitationsPlugin::enabledFor($fortress)) {
            throw InvitationConfigurationException::disabled($fortress->getId());
        }

        $again = $user instanceof Model;

        if ($again && ! $this->isPending($fortress, $user)) {
            // One still to accept elsewhere is not this fortress's to send again.
            throw $this->awaitsPassword($fortress, $user) ? InvitationException::notPending() : InvitationException::hasPassword();
        }

        try {
            $user = $fortress->wrapInDatabaseTransaction(function () use ($fortress, $user, $again): Model {
                if (! $again) {
                    $user = $this->makeAccount($fortress, $user);

                    // Its link would open as invalid, and this fortress could neither invite it again nor revoke it.
                    if ($fortress->cannotAccess($user)) {
                        throw InvitationException::cannotAccess();
                    }
                }

                // Before saving: the link is the only way in, so an account it can't be sent to would be left unusable.
                if (! UserAttributes::canReceiveMail($user)) {
                    throw InvitationException::noEmail();
                }

                $user->forceFill([static::column() => now()])->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Taken between the check and the save: told like the check would have.
            if (! $again) {
                $this->ensureNotTaken($fortress, $this->normalize($fortress, $user));
            }

            throw $exception;
        }

        $user->notify(app(InvitationNotification::class, [ // @phpstan-ignore method.notFound (canReceiveMail() checked it)
            'url' => $this->url($fortress, $user),
            'hours' => InvitationsPlugin::for($fortress)->getLinkExpireHours(),
        ]));

        $fortress->recordAccountEvent($user, InvitationAccountEvent::InvitationSent, array_filter([
            'again' => $again,
            'invited_by' => $this->inviter($user),
        ]));

        return $user;
    }

    /**
     * Whoever is logged in to the current fortress, for the activity: not shown to the invited user. Not the default
     * guard, where someone else may be logged in.
     *
     * @return array{type: string, id: string}|null
     */
    protected function inviter(Model $invited): ?array
    {
        $inviter = Guardian::getCurrentOrDefaultFortress()->user();

        if (! $inviter instanceof Model || $inviter->is($invited)) {
            return null;
        }

        return ['type' => AuthenticatableType::of($inviter), 'id' => (string) $inviter->getAuthIdentifier()];
    }

    /**
     * Not saved yet.
     *
     * @param  array<string, mixed>  $attributes
     * @return Model&Authenticatable
     */
    protected function makeAccount(Fortress $fortress, array $attributes): Model
    {
        $modelClass = $fortress->getUserModelClass();

        $this->validate($fortress, $attributes);

        $attributes = $this->normalize($fortress, $attributes);

        $this->ensureNotTaken($fortress, $attributes);

        return (new $modelClass)->forceFill([
            ...$attributes,
            // Nobody knows it: the invited user chooses one.
            UserAttributes::passwordColumn($modelClass) => Hash::make(Str::random(64)),
        ]);
    }

    /**
     * With the rules of the identifier, as registering checks it: an account whose identifier it refuses could never log in.
     *
     * @param  array<string, mixed>  $attributes  As given: the rules accept what normalize() takes out, like the dots of a CPF.
     */
    protected function validate(Fortress $fortress, array $attributes): void
    {
        $identifiers = $this->identifiers($fortress);

        // Left out when it is not the login, it is refused below as an account the link can't be sent to.
        if ($fortress->getIdentifierType() !== Identifier::Email && ! array_key_exists('email', $attributes)) {
            unset($identifiers[Identifier::Email->value]);
        }

        $validator = Validator::make(
            $attributes,
            array_map(fn (IdentifierType $identifier): array => $identifier->rules(), $identifiers),
            attributes: array_map(fn (IdentifierType $identifier): string => $identifier->label(), $identifiers),
        );

        if ($validator->fails()) {
            throw new InvitationException($validator);
        }
    }

    /**
     * Also by the deleted accounts a model with soft deletes keeps: the unique index of the column still has them.
     *
     * @param  array<string, mixed>  $attributes  Normalized.
     */
    protected function ensureNotTaken(Fortress $fortress, array $attributes): void
    {
        $modelClass = $fortress->getUserModelClass();

        foreach ($this->identifiers($fortress) as $field => $identifier) {
            if (filled($attributes[$field] ?? null) && UserAttributes::isTaken($modelClass, $field, $attributes[$field])) {
                throw InvitationException::taken($identifier);
            }
        }
    }

    /**
     * The e-mail, where the link goes, and the login, by the column of each.
     *
     * @return array<string, IdentifierType>
     */
    protected function identifiers(Fortress $fortress): array
    {
        $identifierKey = $fortress->getIdentifierType();

        return [Identifier::Email->value => Identifier::Email, $identifierKey->value => $identifierKey];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function normalize(Fortress $fortress, array $attributes): array
    {
        $identifierKey = $fortress->getIdentifierType();

        if (isset($attributes['email'])) {
            $attributes['email'] = Identifier::Email->normalize($attributes['email']);
        }

        if (isset($attributes[$identifierKey->value])) {
            $attributes[$identifierKey->value] = $identifierKey->normalize($attributes[$identifierKey->value]);
        }

        return $attributes;
    }

    public static function column(): string
    {
        return config('guardian-invitations.columns.invited_at') ?? 'invited_at';
    }

    /**
     * Of a user of this fortress: one sharing the model with another fortress is that fortress's invitation.
     *
     * @param  Model&Authenticatable  $user
     */
    public function isPending(Fortress $fortress, Model $user): bool
    {
        return $this->awaitsPassword($fortress, $user) && $fortress->canAccess($user);
    }

    /**
     * @param  Model&Authenticatable  $user
     */
    protected function awaitsPassword(Fortress $fortress, Model $user): bool
    {
        return filled(UserAttributes::get($user, static::column()));
    }

    /**
     * No longer pending, once the user has a password of their own.
     */
    public function markAccepted(mixed $user): void
    {
        if ($user instanceof Model && filled(UserAttributes::get($user, static::column()))) {
            $user->forceFill([static::column() => null])->save();
        }
    }

    /**
     * The accounts whose password was not chosen yet. With a model shared by fortresses, also those of the
     * others: `canAccessFortress()` is not a query, so filter them with isPending().
     *
     * @return Builder<Model&Authenticatable>
     */
    public function pending(Fortress $fortress): Builder
    {
        $column = static::column();

        return $fortress->getUserModelClass()::query()->whereNotNull($column)->orderBy($column);
    }

    /**
     * Deletes the account, made only for the invitation: its link stops working.
     *
     * @param  Model&Authenticatable  $user
     */
    public function revoke(Fortress $fortress, Model $user): void
    {
        $deleted = $this->deletePending($fortress, $user) ?? throw InvitationException::notPending();

        event(new InvitationRevoked($fortress, $deleted));
    }

    /**
     * Read again under a lock, like accepting does: an account accepted since `$user` was read is in use. With
     * `$invitedBefore`, one invited again since then is kept too. Null when nothing was deleted.
     *
     * @param  Model&Authenticatable  $user
     * @return (Model&Authenticatable)|null
     */
    protected function deletePending(Fortress $fortress, Model $user, ?Carbon $invitedBefore = null): ?Model
    {
        return $fortress->wrapInDatabaseTransaction(function () use ($fortress, $user, $invitedBefore): ?Model {
            // Without scopes: a soft-deleted account may still be revoked.
            $locked = $user->newQueryWithoutScopes()->lockForUpdate()->whereKey($user->getKey())->first();

            if (! $locked instanceof Model || ! $this->isPending($fortress, $locked)) {
                return null;
            }

            if ($invitedBefore instanceof Carbon && ! $this->invitedAt($fortress, $locked)->lt($invitedBefore)) {
                return null;
            }

            $locked->forceDelete();

            return $locked;
        });
    }

    /**
     * The invitations not accepted within the days the fortress keeps them, or `$days` (from `guardian:prune
     * --days`) in a fortress that prunes them. Every fortress is given: those without the plugin keep nothing.
     */
    public function prune(Fortress $fortress, ?int $days = null): int
    {
        if (! InvitationsPlugin::enabledFor($fortress)) {
            return 0;
        }

        $pruneAfterDays = InvitationsPlugin::for($fortress)->getPruneAfterDays();

        if ($pruneAfterDays === false) {
            return 0;
        }

        $days ??= $pruneAfterDays;

        $invitedBefore = now()->subDays($days);
        $count = 0;

        // One by one, so the model events clean up what Guardian keeps about them.
        // Without the order of pending(): lazyById() pages by the key alone.
        $query = $this->pending($fortress)->reorder()->where(static::column(), '<', $invitedBefore);

        foreach ($query->lazyById() as $user) {
            if (($deleted = $this->deletePending($fortress, $user, $invitedBefore)) instanceof Model) {
                event(new InvitationRevoked($fortress, $deleted, pruned: true));
                $count++;
            }
        }

        return $count;
    }

    /**
     * What the opened link allows: `valid` to choose the password, `expired` to ask for a new link,
     * `used` once a password was chosen, `invalid` when it was not signed by the application,
     * was revoked or replaced by a newer one.
     *
     * @return array{0: string, 1: (Model&Authenticatable)|null}
     */
    public function linkState(Request $request): array
    {
        if (! URL::hasCorrectSignature($request)) {
            return ['invalid', null];
        }

        $accept = app(AcceptInvitation::class);
        $user = $accept->findUser((string) $request->query('user'));

        // Used: a password was chosen. A user the fortress refuses gets the answer of a link it never sent.
        if ($user !== null && ! $this->awaitsPassword($accept->fortress(), $user)) {
            return ['used', null];
        }

        $user = $accept->invitedUser((string) $request->query('user'), (string) $request->query('token'), evenExpired: true);

        if ($user === null) {
            return ['invalid', null];
        }

        $expired = ! URL::signatureHasNotExpired($request) || $this->hasExpired($accept->fortress(), $user);

        return [$expired ? 'expired' : 'valid', $user];
    }

    /**
     * Bound to the date of the invitation, which tells when it expires.
     *
     * @param  Model&Authenticatable  $user
     */
    public function tokenFor(Fortress $fortress, Model $user): string
    {
        return KeyedHash::make($this->tokenSubject($fortress, $user));
    }

    /**
     * `evenExpired` for asking for a new link: an expired one still says who it was sent to.
     *
     * @param  Model&Authenticatable  $user
     */
    public function isValid(Fortress $fortress, Model $user, string $token, bool $evenExpired = false): bool
    {
        return $token !== ''
            && $this->isPending($fortress, $user)
            && KeyedHash::check($this->tokenSubject($fortress, $user), $token)
            && ($evenExpired || ! $this->hasExpired($fortress, $user));
    }

    /**
     * Checked apart from the signature of the URL, which only the routes check.
     *
     * @param  Model&Authenticatable  $user
     */
    public function hasExpired(Fortress $fortress, Model $user): bool
    {
        return $this->invitedAt($fortress, $user)->addHours(InvitationsPlugin::for($fortress)->getLinkExpireHours())->isPast();
    }

    /**
     * @param  Model&Authenticatable  $user
     */
    protected function tokenSubject(Fortress $fortress, Model $user): string
    {
        return $user->getAuthPassword().'|'.$this->invitedAt($fortress, $user)->getTimestamp();
    }

    /**
     * @param  Model&Authenticatable  $user
     */
    protected function invitedAt(Fortress $fortress, Model $user): Carbon
    {
        return Carbon::parse(UserAttributes::get($user, static::column()));
    }

    /**
     * @param  Model&Authenticatable  $user
     */
    protected function url(Fortress $fortress, Model $user): string
    {
        return URL::temporarySignedRoute(
            $fortress->generateRouteName(InvitationsPlugin::for($fortress)->getAcceptInvitationFeature()->getRouteName()),
            now()->addHours(InvitationsPlugin::for($fortress)->getLinkExpireHours()),
            ['user' => $user->getAuthIdentifier(), 'token' => $this->tokenFor($fortress, $user)],
        );
    }
}
