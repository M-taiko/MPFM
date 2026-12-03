<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';
        $app->booting(function () use ($app) {
            if ($app['config']->get('app.env') !== 'testing' || $app['config']->get('database.default') !== 'sqlite' || $app['config']->get('database.connections.sqlite.database') !== ':memory:') {
                throw new \RuntimeException('Tests require the isolated SQLite in-memory database.');
            }
            // No test may accidentally select a named operational database connection.
            $app['config']->set('database.connections', ['sqlite' => array_merge($app['config']->get('database.connections.sqlite'), ['url' => null])]);
        });
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        return $app;
    }
}
