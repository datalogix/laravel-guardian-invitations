# Laravel Guardian Invitations

> Invitations for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): accounts made by the application, like an admin does, whose users choose the password from a link sent by e-mail.

## Installation

```bash
composer require datalogix/laravel-guardian-invitations
```

Add the plugin to each fortress that invites, and run the migrations:

```php
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianInvitations\InvitationsPlugin;

Guardian::registerFortress(Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make()));
```

```bash
php artisan migrate
```

Its options are the named arguments of `make()`. `InvitationsPlugin::get()` is the plugin of the current fortress, and `InvitationsPlugin::for($fortress)` the one of a given fortress. `configure()` changes its options later, with the same arguments: only those passed change.

## Inviting

```php
InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
InvitationsPlugin::get()->invite($user); // again, while it is pending
```

```bash
php artisan guardian:invite jane@example.com --name=Jane --fortress=admin
php artisan guardian:invite jane@example.com --fortress=admin              # again, while it is pending
php artisan guardian:invite jane@example.com --login=jane --set=is_admin=1 # a fortress signing in by username
```

`guardian:invite` takes `--name=`, `--login=` for a fortress that doesn't sign in by e-mail, `--set=key=value` for other attributes, and `--fortress=` for the users of another fortress.

The account stays pending, with the `invited_at` column (`guardian-invitations.column`), until the password is chosen, or until the user signs in with Guardian another way, in any fortress, or resets the password. The application signing in as the user, to impersonate it, keeps it pending. Inviting an e-mail or login that already has an account throws an `InvitationException`, and so does inviting again an account with a password: send it a password reset instead.

## The link

The link opens `/invitation`, where they choose the password and are signed in. It works for 72 hours from the invitation (`expireHours: 24` to change it), until the account is invited again, or until a password is chosen. Choosing it verifies the e-mail, signs out any other session of the account and dispatches `InvitationAccepted`. The authentication steps, like a second factor, still run, as the fortress requires.

An expired link lets them ask for a new one, sent to the same e-mail, 3 times an hour (`resendMaxAttempts: 5`, or `false` for no limit). A link already used points to the login page. `maxAttempts` (10 a minute) only limits opening the page: choosing the password and asking for a new link don't count against it.

```php
InvitationsPlugin::make(expireHours: 24, resendMaxAttempts: 5)
```

The e-mail is an `InvitationNotification`, made from the container with the `$url` and the `$hours` it works: bind a subclass of your own to change it. It goes to the `guardian.queues.mail` queue. A fortress signing in with another login than the e-mail needs an `email` column, as the link goes there.

## Pending invitations

List or revoke the pending invitations (revoking deletes the account, made only for it), or let `guardian:prune` delete the ones not accepted within some days. Each one revoked dispatches `InvitationRevoked`, with `pruned` when `guardian:prune` deleted it:

```php
InvitationsPlugin::get()->pendingInvitations()->get();
InvitationsPlugin::get()->isInvitationPending($user);
InvitationsPlugin::get()->revokeInvitation($user);

InvitationsPlugin::make(pruneAfterDays: 30)
```

```bash
php artisan guardian:invitations                               # the pending ones, and whether their link expired
php artisan guardian:invitations --revoke=jane@example.com --fortress=admin
```

`guardian:invitations` takes `--revoke=` (several times) to revoke, and `--id`. `guardian:prune --days=invitations=N` overrides `pruneAfterDays` once.

The plugin records when a user was invited, sent a new link and joined (`InvitationAccountEvent`, told with `AccountEventRecorded`), kept in the account activity when the activity plugin is installed. Who invited it (the signed-in user) goes in the event's `details.invited_by`, not shown to the user.

## Pages

| Key | Livewire component | Inertia page |
| --- | --- | --- |
| `accept-invitation` | `AcceptInvitation` | `Guardian/AcceptInvitation` |

Its route, response, limit and layout are `routeAction`, `routeSlug`, `routeName`, `response`, `maxAttempts` and `layout`. The Inertia page gets its URLs signed, as `endpoints.submit` and `endpoints.resend`. Inviting with a fortress whose page is off throws an `InvitationConfigurationException`.

The plugin publishes with the tags of Guardian, so publishing those of Guardian brings its files too: `guardian-views` (Livewire views), `guardian-inertia-vue` and `guardian-inertia-react` (Inertia pages) and `guardian-migrations`. Its config and translations have tags of their own:

```bash
php artisan vendor:publish --tag=guardian-invitations-config
php artisan vendor:publish --tag=guardian-invitations-lang
```

Don't rename the column after migrating: the rollback reads this name. The translations go to `lang/vendor/guardian-invitations`. It ships a Brazilian Portuguese one.

## Testing

```bash
composer test
```

During development, the core is installed from `../laravel-guardian` through a path repository.
