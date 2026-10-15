<?php

namespace Datalogix\GuardianInvitations;

use Datalogix\Guardian\Events\SignedIn;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Inertia\InertiaAdapter;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\EventTypes;
use Datalogix\GuardianInvitations\Commands\InvitationsCommand;
use Datalogix\GuardianInvitations\Commands\InviteCommand;
use Datalogix\GuardianInvitations\Enums\InvitationAccountEvent;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class InvitationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/guardian-invitations.php', 'guardian-invitations');

        $this->callAfterResolving(EventTypes::class, fn (EventTypes $types) => $types
            ->addAccountEvents(InvitationAccountEvent::class)
            ->addSignInMethod('invitation', fn () => __('Signed in with the invitation link')));
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/guardian-invitations.php' => config_path('guardian-invitations.php'),
        ], 'guardian-invitations-config');

        // The tags of Guardian: publishing its migrations, views or pages publishes those of the plugin too.
        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'guardian-migrations');

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'guardian');
        $this->publishes([
            __DIR__.'/../resources/views' => $this->app->resourcePath('views/vendor/guardian'),
        ], 'guardian-views');

        $pages = $this->app->resourcePath('js/pages/'.InertiaAdapter::DEFAULT_PREFIX);
        $this->publishes([__DIR__.'/../resources/js/vue' => $pages], 'guardian-inertia-vue');
        $this->publishes([__DIR__.'/../resources/js/react' => $pages], 'guardian-inertia-react');

        // Like Guardian's: its own folder, as the files of both would have the same names.
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');
        $this->loadJsonTranslationsFrom($this->app->langPath('vendor/guardian-invitations'));
        $this->publishes([
            __DIR__.'/../resources/lang' => $this->app->langPath('vendor/guardian-invitations'),
        ], 'guardian-invitations-lang');
        Guardian::registerPageLines(__DIR__.'/../resources/lines.json');

        // Rolling back finds it even once no fortress uses the plugin; the fortresses that do load it otherwise.
        if ((config('guardian.migrations') ?? true) && $this->app->runningConsoleCommand('migrate:rollback', 'migrate:reset', 'migrate:status')) {
            $this->loadMigrationsFrom([__DIR__.'/../database/migrations/2026_01_01_000007_add_invited_at_column_to_users_table.php']);
        }

        // An invited user who resets the password, or signs in with Guardian another way, like a link sent by
        // e-mail, proves the account is theirs: otherwise `guardian:prune` would delete the account in use.
        // Any reset, Guardian's or the application's, and in any fortress.
        $this->app->booted(function () {
            if (collect(Guardian::getFortresses())->some(fn (Fortress $fortress) => InvitationsPlugin::enabledFor($fortress))) {
                Event::listen(PasswordReset::class, fn (PasswordReset $event) => app(Invitations::class)->markAccepted($event->user));
                Event::listen(SignedIn::class, fn (SignedIn $event) => app(Invitations::class)->markAccepted($event->signIn->user));
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([InviteCommand::class, InvitationsCommand::class]);
        }
    }
}
