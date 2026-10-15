<?php

namespace Datalogix\GuardianInvitations\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\Guardian\Http\Middleware\RedirectIfAuthenticated;
use Datalogix\Guardian\Http\Responses\LoginResponse;

class InvitationFeature extends Feature
{
    protected function defaultRouteAction()
    {
        return $this->resolveComponent('accept-invitation');
    }

    protected function defaultRouteSlug(): string
    {
        return 'invitation';
    }

    protected function defaultRouteName(): string
    {
        return 'auth.invitation';
    }

    protected function defaultResponse(): string
    {
        return LoginResponse::class;
    }

    protected function defaultMaxAttempts(): int|false
    {
        return 10;
    }

    protected function pageName(): string
    {
        return 'accept-invitation';
    }

    public function registerRoutes(): void
    {
        // Not behind the signed middleware: the page itself tells an expired link, to send a new one.
        $this->registerPageRoute($this->getRouteSlug(), [RedirectIfAuthenticated::class, $this->throttleMiddleware()]);
    }
}
