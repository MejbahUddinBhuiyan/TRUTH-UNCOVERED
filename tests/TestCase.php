<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        // Fail before RefreshDatabase can run migrations against any connection.
        $database = $app['config']->get('database.connections.sqlite');
        if (! $app->environment('testing') || $app['config']->get('database.default') !== 'sqlite'
            || ! is_array($database) || ($database['driver'] ?? null) !== 'sqlite'
            || ($database['database'] ?? null) !== ':memory:'
            || ! in_array($database['url'] ?? null, [null, ''], true)) {
            throw new RuntimeException('Application tests require an isolated SQLite :memory: database without a database URL.');
        }

        // Application tests must explicitly fake every outbound HTTP request.
        Http::preventStrayRequests();

        return $app;
    }
}
