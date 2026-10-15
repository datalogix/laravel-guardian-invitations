<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Concerns\MakesInertiaRequests;
use PHPUnit\Framework\Attributes\Group;

#[Group('inertia')]
abstract class InertiaTestCase extends TestCase
{
    use MakesInertiaRequests;

    protected function fortresses(): array
    {
        return [Fortress::make()->inertia()->product()->default()->plugin(InvitationsPlugin::make())];
    }
}
