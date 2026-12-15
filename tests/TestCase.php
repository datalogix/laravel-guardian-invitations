<?php

namespace Datalogix\GuardianInvitations\Tests;

use Datalogix\Guardian\Testing\TestCase as GuardianTestCase;
use Datalogix\GuardianInvitations\InvitationsServiceProvider;

/**
 * Guardian's own test case, with the plugin installed.
 */
abstract class TestCase extends GuardianTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), InvitationsServiceProvider::class];
    }

    protected function fixtureViewPaths(): array
    {
        return [__DIR__.'/Fixtures/views/guardian'];
    }

    protected function packageMigrationPaths(): array
    {
        return [...parent::packageMigrationPaths(), ...$this->migrationsIn(dirname(__DIR__).'/database/migrations')];
    }
}
