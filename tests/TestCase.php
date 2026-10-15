<?php

namespace Datalogix\GuardianInvitations\Tests;

use Datalogix\GuardianInvitations\InvitationsServiceProvider;
use Datalogix\GuardianPluginKit\Testing\TestCase as GuardianTestCase;

/**
 * Guardian's own test case, with the plugin installed.
 */
abstract class TestCase extends GuardianTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), InvitationsServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        if ($this->usesFixtureViews()) {
            $app['view']->prependNamespace('guardian', __DIR__.'/Fixtures/views/guardian');
        }

        parent::getEnvironmentSetUp($app);
    }

    protected function packageMigrationPaths(): array
    {
        return [
            ...parent::packageMigrationPaths(),
            dirname(__DIR__).'/database/migrations/2026_01_01_000007_add_invited_at_column_to_users_table.php',
        ];
    }
}
