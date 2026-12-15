<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Http\Middleware\ThrottleRequests as GuardianThrottleRequests;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->basic()->plugin(InvitationsPlugin::make())]);
});

test('neither the page nor its endpoints keep the throttle of the page', function () {
    $page = Route::getRoutes()->getByName('auth.invitation');
    $submit = Route::getRoutes()->getByName('auth.invitation.submit');
    $throttled = fn ($route) => array_filter(
        Route::gatherRouteMiddleware($route),
        fn ($name) => is_string($name) && (str_starts_with($name, ThrottleRequests::class) || str_starts_with($name, GuardianThrottleRequests::class)),
    );

    expect(array_filter($page->gatherMiddleware(), fn ($name) => str_starts_with((string) $name, 'throttle:') || str_starts_with((string) $name, GuardianThrottleRequests::class.':')))->not->toBeEmpty();
    expect($throttled($page))->toBeEmpty();
    expect($throttled($submit))->toBeEmpty();
});
