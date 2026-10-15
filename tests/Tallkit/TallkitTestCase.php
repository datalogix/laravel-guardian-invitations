<?php

namespace Datalogix\GuardianInvitations\Tests\Tallkit;

use Datalogix\GuardianInvitations\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Concerns\AssertsTranslatedPages;
use Illuminate\Support\ServiceProvider;
use TALLKit\TALLKitServiceProvider;

/**
 * The bundled Livewire views, rendered with tallkit. Skipped without it.
 * Each test class carries `#[Group('tallkit')]`: PHPUnit does not inherit it.
 */
abstract class TallkitTestCase extends TestCase
{
    use AssertsTranslatedPages;

    protected function setUp(): void
    {
        if (! is_subclass_of(TALLKitServiceProvider::class, ServiceProvider::class)) {
            $this->markTestSkipped('datalogix/tallkit is not installed.');
        }

        parent::setUp();
    }

    protected function tearDown(): void
    {
        // Skipped before the application was made: there is nothing to tear down.
        if ($this->app !== null) {
            parent::tearDown();
        }
    }

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), TALLKitServiceProvider::class];
    }

    protected function usesFixtureViews(): bool
    {
        return false;
    }
}
