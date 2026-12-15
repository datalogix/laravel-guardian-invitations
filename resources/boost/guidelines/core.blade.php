## Laravel Guardian Invitations

`datalogix/laravel-guardian-invitations` lets the application create accounts (like an admin does) whose users choose the password from a link sent by e-mail, at `/invitation`.

- Add it per fortress with `->plugin(InvitationsPlugin::make(...))` and run `php artisan migrate` (the `invited_at` column).
- Invite with `InvitationsPlugin::get()->invite(['name' => ..., 'email' => ...])` (again with the user while pending), or `php artisan guardian:invite jane@example.com --name=Jane --fortress=admin`. An invalid or existing account, or one `canAccessFortress()` refuses with the attributes given, throws an `InvitationException` (a `ValidationException`).
- `linkExpireHours` (72), `acceptInvitationResendMaxAttempts` (3 an hour), `pruneAfterDays` (`guardian:prune` deletes invitations not accepted).
- `pendingInvitations()`, `isInvitationPending($user)` and `revokeInvitation($user)` manage them; `php artisan guardian:invitations` lists them. Accepting dispatches `InvitationAccepted`.

@verbatim
```php
use Datalogix\GuardianInvitations\InvitationsPlugin;

Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make(linkExpireHours: 24));

InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
```
@endverbatim
