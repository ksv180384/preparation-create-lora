<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        // Compose передаёт реквизиты рабочей БД даже команде artisan test.
        $database = getenv('PCL_TEST_POSTGRES_DB');
        if (is_string($database) && $database !== '') {
            $app['config']->set('database.default', 'pgsql');
            $app['config']->set('database.connections.pgsql.database', $database);
            $app['config']->set('database.connections.pgsql.url', null);
        } else {
            $app['config']->set('database.default', 'sqlite');
            $app['config']->set('database.connections.sqlite.database', ':memory:');
            $app['config']->set('database.connections.sqlite.url', null);
        }

        return $app;
    }
}
