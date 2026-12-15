<?php

use Datalogix\Guardian\Testing\Concerns\RendersBladeViews;
use Datalogix\Guardian\Testing\Concerns\RendersTallkitViews;
use Datalogix\GuardianInvitations\Tests\Feature\Framework\Inertia\InertiaTestCase;
use Datalogix\GuardianInvitations\Tests\TestCase;

// Every folder of Feature but Framework/Inertia: Pest binds a file to one base class only.
pest()->extend(TestCase::class)->in(
    'Feature/*.php',
    'Feature/Auth',
    'Feature/Commands',
    'Feature/Framework/Livewire',
    'Feature/Notifications',
);
pest()->extend(InertiaTestCase::class)->group('inertia')->in('Feature/Framework/Inertia');
pest()->extend(TestCase::class)->use(RendersTallkitViews::class)->group('tallkit')->in('Tallkit');
pest()->extend(TestCase::class)->use(RendersBladeViews::class)->in('Blade');
