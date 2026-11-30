<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use LazilyRefreshDatabase;

    public function createApplication(): Application
    {
        $application = parent::createApplication();

        $this->ensureIsolatedDatabase($application);

        $config = $application->make('config');
        $config->set('database.connections', [
            'sqlite' => $config->get('database.connections.sqlite'),
        ]);

        return $application;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    protected function beforeRefreshingDatabase(): void
    {
        $this->ensureIsolatedDatabase($this->app);
    }

    private function ensureIsolatedDatabase(Application $application): void
    {
        $config = $application->make('config');
        $connection = $config->get('database.connections.sqlite');

        if (! $application->environment('testing')
            || $application->configurationIsCached()
            || $config->get('database.default') !== 'sqlite'
            || ! is_array($connection)
            || ($connection['driver'] ?? null) !== 'sqlite'
            || ($connection['database'] ?? null) !== ':memory:'
            || ($connection['url'] ?? '') !== ''
            || isset($connection['read'])
            || isset($connection['write'])) {
            throw new RuntimeException('Feature tests require the testing environment, uncached configuration, and a SQLite :memory: database without connection overrides.');
        }
    }
}
