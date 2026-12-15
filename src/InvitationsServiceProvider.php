<?php

namespace Datalogix\GuardianInvitations;

use Datalogix\Guardian\Events\LoggedIn;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Plugins\RegistersPluginFiles;
use Datalogix\GuardianInvitations\Commands\InvitationsCommand;
use Datalogix\GuardianInvitations\Commands\InviteCommand;
use Datalogix\GuardianInvitations\Enums\InvitationAccountEvent;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class InvitationsServiceProvider extends ServiceProvider
{
    use RegistersPluginFiles;

    public function register(): void
    {
        $this->registerPluginFiles('guardian-invitations', dirname(__DIR__));

        Guardian::registerAccountEvents(InvitationAccountEvent::class);
        Guardian::registerLoginMethod('invitation', fn (): string|array => __('Logged in with the invitation link'));
    }

    public function boot(): void
    {
        // An invited user who resets the password, or logs in with Guardian another way, like a link sent by
        // e-mail, proves the account is theirs: otherwise `guardian:prune` would delete the account in use.
        // Any reset, Guardian's or the application's, and in any fortress.
        $this->app->booted(function (): void {
            if (InvitationsPlugin::enabledAnywhere()) {
                Event::listen(PasswordReset::class, fn (PasswordReset $event) => app(Invitations::class)->markAccepted($event->user));
                Event::listen(LoggedIn::class, fn (LoggedIn $event) => app(Invitations::class)->markAccepted($event->user));
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([InviteCommand::class, InvitationsCommand::class]);
        }
    }
}
