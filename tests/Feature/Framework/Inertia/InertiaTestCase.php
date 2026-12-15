<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Concerns\MakesInertiaRequests;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Tests\TestCase;

abstract class InertiaTestCase extends TestCase
{
    use MakesInertiaRequests;

    protected function fortresses(): array
    {
        return [Fortress::make()->inertia()->product()->default()->plugin(InvitationsPlugin::make())];
    }
}
