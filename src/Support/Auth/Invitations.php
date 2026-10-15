<?php

namespace Datalogix\GuardianInvitations\Support\Auth;

use Datalogix\Guardian\Enums\IdentifierKey;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Support\UserAttributes;
use Datalogix\GuardianInvitations\Actions\AcceptInvitation;
use Datalogix\GuardianInvitations\Enums\InvitationAccountEvent;
use Datalogix\GuardianInvitations\Events\InvitationRevoked;
use Datalogix\GuardianInvitations\Exceptions\InvitationConfigurationException;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Notifications\InvitationNotification;
use Datalogix\GuardianPluginKit\Support\AuthenticatableType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Accounts made for someone, who chooses the password from a link sent by e-mail. They stay pending,
 * with `invited_at`, until it is chosen. The link is bound to that date and to the password the account
 * has, so inviting again or choosing a password makes the previous links stop working.
 */
class Invitations
{
    /**
     * @param  array<string, mixed>|Model  $user  The attributes of a new account, or a pending one to invite again.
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
            $user = $fortress->wrapInDatabaseTransaction(function () use ($fortress, $user, $again) {
                if (! $again) {
                    $user = $this->makeAccount($fortress, $user);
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

        $user->notify(app(InvitationNotification::class, [
            'url' => $this->url($fortress, $user),
            'hours' => InvitationsPlugin::for($fortress)->getInvitationExpireHours(),
        ]));

        $fortress->recordAccountEvent($user, InvitationAccountEvent::InvitationSent, array_filter([
            'again' => $again,
            'invited_by' => $this->inviter($user),
        ]));

        return $user;
    }

    /**
     * Whoever is signed in, on the guard the route uses, for the activity: not shown to the invited user.
     *
     * @return array{type: string, id: string}|null
     */
    protected function inviter(Model $invited): ?array
    {
        $inviter = auth()->user();

        if (! $inviter instanceof Model || $inviter->is($invited)) {
            return null;
        }

        return ['type' => AuthenticatableType::of($inviter), 'id' => (string) $inviter->getAuthIdentifier()];
    }

    /**
     * Not saved yet.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function makeAccount(Fortress $fortress, array $attributes): Model
    {
        $modelClass = $fortress->authModelClass();
        $attributes = $this->normalize($fortress, $attributes);

        $this->ensureNotTaken($fortress, $attributes);

        return (new $modelClass)->forceFill([
            ...$attributes,
            // Nobody knows it: the invited user chooses one.
            UserAttributes::passwordColumn($modelClass) => Hash::make(Str::random(64)),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes  Normalized.
     */
    protected function ensureNotTaken(Fortress $fortress, array $attributes): void
    {
        $modelClass = $fortress->authModelClass();

        foreach (array_unique(['email', $fortress->getIdentifierKey()->value]) as $field) {
            if (filled($attributes[$field] ?? null) && $modelClass::query()->where($field, $attributes[$field])->exists()) {
                throw InvitationException::taken($field);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function normalize(Fortress $fortress, array $attributes): array
    {
        $identifierKey = $fortress->getIdentifierKey();

        if (isset($attributes['email'])) {
            $attributes['email'] = IdentifierKey::Email->normalize($attributes['email']);
        }

        if (isset($attributes[$identifierKey->value])) {
            $attributes[$identifierKey->value] = $identifierKey->normalize($attributes[$identifierKey->value]);
        }

        return $attributes;
    }

    public static function column(): string
    {
        return config('guardian-invitations.column') ?? 'invited_at';
    }

    /**
     * Of a user of this fortress: one sharing the model with another fortress is that fortress's invitation.
     */
    public function isPending(Fortress $fortress, Model $user): bool
    {
        return $this->awaitsPassword($fortress, $user) && $fortress->canAccess($user);
    }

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
     */
    public function pending(Fortress $fortress): Builder
    {
        $column = static::column();

        return $fortress->authModelClass()::query()->whereNotNull($column)->orderBy($column);
    }

    /**
     * Deletes the account, made only for the invitation: its link stops working.
     */
    public function revoke(Fortress $fortress, Model $user, bool $pruned = false): void
    {
        if (! $this->isPending($fortress, $user)) {
            throw InvitationException::notPending();
        }

        method_exists($user, 'forceDelete') ? $user->forceDelete() : $user->delete();

        event(new InvitationRevoked($fortress, $user, $pruned));
    }

    /**
     * The invitations not accepted within the days the fortress keeps them.
     */
    public function prune(Fortress $fortress): int
    {
        $days = InvitationsPlugin::for($fortress)->getInvitationPruneDays();

        if ($days === false || ! InvitationsPlugin::enabledFor($fortress)) {
            return 0;
        }

        $count = 0;

        // One by one, so the model events clean up what Guardian keeps about them.
        // Without the order of pending(): lazyById() pages by the key alone.
        $query = $this->pending($fortress)->reorder()->where(static::column(), '<', now()->subDays($days));

        foreach ($query->lazyById() as $user) {
            if (! $fortress->canAccess($user)) {
                continue;
            }

            $this->revoke($fortress, $user, pruned: true);
            $count++;
        }

        return $count;
    }

    /**
     * What the opened link allows: `valid` to choose the password, `expired` to ask for a new link,
     * `used` once a password was chosen, `invalid` when it was not signed by the application,
     * was revoked or replaced by a newer one.
     *
     * @return array{0: string, 1: ?Model}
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
     */
    public function tokenFor(Fortress $fortress, Model $user): string
    {
        return hash_hmac('sha256', $user->getAuthPassword().'|'.$this->invitedAt($fortress, $user)->getTimestamp(), (string) config('app.key'));
    }

    /**
     * `evenExpired` for asking for a new link: an expired one still says who it was sent to.
     */
    public function isValid(Fortress $fortress, Model $user, string $token, bool $evenExpired = false): bool
    {
        return $token !== ''
            && $this->isPending($fortress, $user)
            && hash_equals($this->tokenFor($fortress, $user), $token)
            && ($evenExpired || ! $this->hasExpired($fortress, $user));
    }

    /**
     * Checked apart from the signature of the URL, which only the routes check.
     */
    public function hasExpired(Fortress $fortress, Model $user): bool
    {
        return $this->invitedAt($fortress, $user)->addHours(InvitationsPlugin::for($fortress)->getInvitationExpireHours())->isPast();
    }

    protected function invitedAt(Fortress $fortress, Model $user): Carbon
    {
        return Carbon::parse(UserAttributes::get($user, static::column()));
    }

    protected function url(Fortress $fortress, Model $user): string
    {
        return URL::temporarySignedRoute(
            $fortress->generateRouteName(InvitationsPlugin::for($fortress)->getInvitationFeature()->getRouteName()),
            now()->addHours(InvitationsPlugin::for($fortress)->getInvitationExpireHours()),
            ['user' => $user->getAuthIdentifier(), 'token' => $this->tokenFor($fortress, $user)],
        );
    }
}
