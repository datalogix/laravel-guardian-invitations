# Invitations

> Invitations for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): accounts made by the application, like an admin does, whose users choose the password from a link sent by e-mail.

## Installation

```bash
composer require datalogix/laravel-guardian-invitations
php artisan migrate
```

The migration adds the `invited_at` column to the users table.

```php
use Datalogix\GuardianInvitations\InvitationsPlugin;

Fortress::make()->product()->default()->plugin(InvitationsPlugin::make());
```

- The users table needs an `email` column, even when the fortress logs in with another identifier: the link goes there.
- Inviting on a fortress whose page is off throws an `InvitationConfigurationException`.

## Inviting

```php
InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
InvitationsPlugin::get()->invite($user); // again, while it is pending
```

```bash
php artisan guardian:invite jane@example.com --name=Jane --set=is_admin=1 --fortress=admin
php artisan guardian:invite jane@example.com --fortress=admin # again, while it is pending
```

- `--set=key=value` sets other attributes.
- `--identifier=` is required when the fortress doesn't log in by e-mail.
- The command fills the `name` column, when the table has one, with the e-mail without `--name`; `--name` without the column fails.
- Inviting again ignores `--name`, `--identifier` and `--set`, with a warning.

What `invite()` checks:

- **`invite([...])` fills any column**, like `is_admin`, whatever the `$fillable` of the model. Never pass it unvalidated input.
- The e-mail and the identifier are validated and normalized as on registering (`Jane@Example.com` is saved as `jane@example.com`).
- An `InvitationException` (a `ValidationException`) refuses an invalid value, an account that already exists (soft-deleted ones included) and inviting again an account that has a password: send it a password reset instead.
- It also refuses a user `canAccessFortress()` keeps out. This is checked **before the account is saved**, with the attributes given: include those it reads. A role attached afterwards or a default of the database isn't seen yet.

## The link

The link opens the [page](#pages) where the user chooses the password and is logged in.

- It works for `linkExpireHours` (72), until the account is invited again or a password is chosen. It is used once.
- The password rules, like a lookup of breached passwords, run before the account is locked to save it.
- Choosing the password verifies the e-mail and logs out the other sessions of the account. The authentication steps, like a second factor, still run.
- An expired link offers to send a new one to the same e-mail, `acceptInvitationResendMaxAttempts` (3) times an hour. A used one points to the login page.

## Pending invitations

An account is pending until its password is chosen or reset, or the user logs in with Guardian another way, in any fortress. Logging in as the user without Guardian, like to impersonate it, keeps it pending.

```php
InvitationsPlugin::get()->pendingInvitations()->get();
InvitationsPlugin::get()->isInvitationPending($user);
InvitationsPlugin::get()->revokeInvitation($user);
```

```bash
php artisan guardian:invitations # the pending ones, and whether their link expired
php artisan guardian:invitations --revoke=jane@example.com --fortress=admin
```

- **Revoking deletes the account**, for good even with soft deletes. `--revoke` can be repeated, and `--id` finds the users by key.
- With fortresses sharing a users model, `pendingInvitations()` also gives those of the others: filter them with `isInvitationPending()`.
- With `pruneAfterDays`, `guardian:prune` deletes the accounts still pending after that many days. `guardian:prune --days=invitations=N` overrides the days once.
- If your application logs users in without Guardian, an account in use may still be pending, and be pruned.

## Options

| Option                              | Default |                                                                           |
| ----------------------------------- | ------- | ------------------------------------------------------------------------- |
| `acceptInvitation`                  | `true`  | `false` turns the page off, and the plugin with it                        |
| `acceptInvitationMaxAttempts`       | `10`    | Openings of the page a minute, or `false`                                 |
| `acceptInvitationResendMaxAttempts` | `3`     | New links an expired one may ask for in an hour, or `false` for no limit  |
| `linkExpireHours`                   | `72`    | How long the link works (at least 1)                                      |
| `pruneAfterDays`                    | `false` | Days after which `guardian:prune` deletes the accounts that didn't accept |

The page also takes the other options starting with `acceptInvitation`: see [the options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page). `getLinkExpireHours()`, `getAcceptInvitationResendMaxAttempts()` and `getPruneAfterDays()` read them.

## Pages

| Key                 | Path          | Route name        | Menu | URL                    |
| ------------------- | ------------- | ----------------- | ---- | ---------------------- |
| `accept-invitation` | `/invitation` | `auth.invitation` | none | the link of the e-mail |

The page is for guests: the user chooses the password there. Its Livewire component is `AcceptInvitation`, and its Inertia page `Guardian/AcceptInvitation`, which posts to `endpoints.submit` and `endpoints.resend`, keeping the signature of the link.

## Events

| Event                | Properties                   | When                                                    |
| -------------------- | ---------------------------- | ------------------------------------------------------- |
| `InvitationAccepted` | `fortress`, `user`           | The password was chosen                                 |
| `InvitationRevoked`  | `fortress`, `user`, `pruned` | The account was deleted (`pruned`: by `guardian:prune`) |

## Account events

| Value                 | Case                                         | Security event | Details                                                                                                         |
| --------------------- | -------------------------------------------- | -------------- | --------------------------------------------------------------------------------------------------------------- |
| `invitation_sent`     | `InvitationAccountEvent::InvitationSent`     | No             | `again` for a new link, `invited_by` (`type` and `id` of who is logged in to the guard of the current fortress) |
| `invitation_accepted` | `InvitationAccountEvent::InvitationAccepted` | No             |                                                                                                                 |

Both are [kept by default](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#account-events). The login right after choosing the password has the `invitation` method. With the [devices plugin](https://github.com/datalogix/laravel-guardian-devices/blob/main/docs/devices.md), it isn't a login from a new device.

## Notifications

| Notification             | Sent when                                        | Constructor      | Queue                  |
| ------------------------ | ------------------------------------------------ | ---------------- | ---------------------- |
| `InvitationNotification` | A user is invited, or an expired link asks again | `$url`, `$hours` | `guardian.queues.mail` |

The queues are in [the configuration of Guardian](https://github.com/datalogix/laravel-guardian/blob/main/docs/fortresses.md#configuration). See [changing a notification](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#changing-a-notification).

## Configuration

| Key                  | Default      |                                                                     |
| -------------------- | ------------ | ------------------------------------------------------------------- |
| `columns.invited_at` | `invited_at` | The column of when the account was invited, read with `getColumn()` |

Don't rename the column after migrating: the rollback reads this name.

## Publishing

It publishes with [the tags of Guardian](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing), plus `guardian-invitations-config` and `guardian-invitations-lang`.
