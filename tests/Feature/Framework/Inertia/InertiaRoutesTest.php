<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;

class InertiaRoutesTest extends InertiaTestCase
{
    protected function withInvitations(): array
    {
        return [Fortress::make()->inertia()->basic()->plugin(InvitationsPlugin::make())];
    }

    #[WithFortresses('withInvitations')]
    public function test_neither_the_page_nor_its_endpoints_keep_the_throttle_of_the_page(): void
    {
        $page = Route::getRoutes()->getByName('auth.invitation');
        $submit = Route::getRoutes()->getByName('auth.invitation.submit');
        $throttled = fn ($route) => array_filter(
            Route::gatherRouteMiddleware($route),
            fn ($name) => is_string($name) && str_starts_with($name, ThrottleRequests::class),
        );

        $this->assertNotEmpty(array_filter($page->gatherMiddleware(), fn ($name) => str_starts_with((string) $name, 'throttle:')));
        $this->assertEmpty($throttled($page));
        $this->assertEmpty($throttled($submit));
    }
}
